"""One-time automatic master migration: public key, sealed file, backup in the private folder, runs only once."""
import json, os, shutil, socket, subprocess, tempfile, time, gzip, base64, urllib.request, urllib.error
from pathlib import Path
from cryptography.hazmat.primitives import serialization, hashes
from cryptography.hazmat.primitives.asymmetric import padding
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from backend_test import Client
ROOT = Path(__file__).resolve().parents[1]
def free():
    with socket.socket() as s: s.bind(('127.0.0.1', 0)); return s.getsockname()[1]
def seal(pem, data):
    pub = serialization.load_pem_public_key(pem.encode()); key = os.urandom(32); iv = os.urandom(12)
    ct = AESGCM(key).encrypt(iv, gzip.compress(json.dumps(data).encode()), None)
    b = lambda x: base64.b64encode(x).decode()
    return {'v': 1, 'key': b(pub.encrypt(key, padding.OAEP(mgf=padding.MGF1(hashes.SHA1()), algorithm=hashes.SHA1(), label=None))), 'iv': b(iv), 'tag': b(ct[-16:]), 'data': b(ct[:-16])}
def main():
    with tempfile.TemporaryDirectory(prefix='umang-auto-') as tmp:
        root = Path(tmp); web = root/'public_html'; web.mkdir(); (root/'config').mkdir(); shutil.copytree(ROOT/'api', web/'api')
        for f in (web/'api/migration').glob('*.enc'): f.unlink()  # sealed files for the live server only
        cfg = {'driver': 'sqlite', 'host': 'localhost', 'database': 'umang_test', 'username': 't', 'password': 'REPLACE_UNUSED', 'admin_username': 'admin', 'admin_password': 'Integration-only-password-123!'}
        (root/'config/database.php').write_text('<?php return json_decode(' + repr(json.dumps(cfg)) + ',true);')
        port = free(); base = f'http://127.0.0.1:{port}/api/index.php'
        proc = subprocess.Popen([os.environ.get('UMANG_PHP', 'php'), '-S', f'127.0.0.1:{port}', '-t', str(web)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.2): break
                except OSError: time.sleep(.05)
            def get(a):
                try: return json.loads(urllib.request.urlopen(base + '?action=' + a).read())
                except urllib.error.HTTPError as e: raise AssertionError((a, e.code, e.read()[:400]))
            c = Client(base); c.login()
            c.call('set', {'path': 'masters/vendors/rows', 'id': 'v-old', 'data': {'name': 'Old Vendor'}})
            assert get('automigrate')['done'] is False
            pem = get('migkey')['public_key']; assert 'BEGIN PUBLIC KEY' in pem and get('migkey')['public_key'] == pem
            assert (root/'config/umang-migrate-key.pem').exists() and oct((root/'config/umang-migrate-key.pem').stat().st_mode)[-3:] == '600'
            pkg = {'kind': 'umang-master-import', 'clear': ['vendors'], 'keep_users': [], 'rows': {'vendors': [{'id': 'vx', 'name': 'Graphic India', 'legacy_ids': ['9b93ec22'], 'status': 'Active'}]}}
            (web/'api/migration').mkdir(exist_ok=True); (web/'api/migration/masters.enc').write_text(json.dumps(seal(pem, pkg)))
            r = get('automigrate'); rr = r['runs']['masters']['result']; assert rr['cleared']['vendors'] == 1 and rr['added']['vendors'] == 1, r
            assert list((root/'config').glob('umang-masters-backup-*.json'))
            assert get('automigrate')['already'] is True     # never runs twice
            # Records step: test records cleared, master links looked up from old sheet IDs and names, runs once.
            vendor_pkg = {'kind': 'umang-master-import', 'clear': [], 'keep_users': [], 'rows': {'users': [{'id': 'u9', 'name': 'Ankit Jain', 'email': '', 'legacy_ids': ['125a2868']}]}}
            c.call('migrate', {'cmd': 'import', 'pkg': vendor_pkg, 'clear': False})
            c.call('set', {'path': 'leads', 'id': 'test1', 'data': {'lead_no': 'T1'}})
            data = {'kind': 'umang-data-import', 'phase': '1-leads', 'clear': ['leads', 'leads/%/followups', 'quotations'], 'rows': {
                'leads': [{'id': 'L1', 'lead_no': '25-26/1', 'owner_id': '@ref:users:Ankit Jain', 'assigned_to': '@ref:users:125a2868', 'vendor': '@ref:vendors:9b93ec22', 'x': '@ref:users:gone'}],
                'leads/L1/followups': [{'id': 'F1', 'status': 'Pending Follow Up', 'by': '@name:users:ankit jain'}],
                'quotations': [{'id': 'Q1', 'lead_id': 'L1', 'no': '0127', 'mode': 'upload'}]}}
            (web/'api/migration/data-1-leads.enc').write_text(json.dumps(seal(pem, data)))
            r = get('automigrate')['runs']['1-leads']['result']
            assert r['cleared']['leads'] == 1 and r['added'] == {'leads': 1, 'lead followups': 1, 'quotations': 1} and r['unresolved'] == {'users:gone': 1}, r
            l = c.call('get', {'path': 'leads', 'id': 'L1'})['data']; assert l['owner_id'] == 'u9' and l['assigned_to'] == 'u9' and l['vendor'] == 'vx' and l['x'] == '', l
            assert c.call('get', {'path': 'leads/L1/followups', 'id': 'F1'})['data']['by'] == 'u9'
            assert c.call('get', {'path': 'leads', 'id': 'test1'})['exists'] is False
            assert list((root/'config').glob('umang-data-backup-1-leads-*.json'))
            assert get('automigrate')['runs']['1-leads']['already'] is True
            st = c.call('migrate', {'cmd': 'status'}); assert st['masters']['vendors'] == 1 and st['auto']['result']['added']['vendors'] == 1
            # A records step may add a new person, but never changes someone who is already there.
            c.call('migrate', {'cmd': 'import', 'pkg': {'kind': 'umang-master-import', 'clear': [], 'keep_users': [], 'rows': {'users': [{'id': 'u7', 'name': 'Old Person', 'email': 'old@x.in', 'legacy_ids': ['o7']}]}}, 'clear': False})
            up = {'kind': 'umang-data-import', 'phase': '2-sync', 'clear': [], 'rows': {'masters/users/rows': [{'id': 'u8', 'name': 'New Person', 'email': 'new@x.in', 'legacy_ids': ['n8'], 'pw_hash': 'x'}, {'id': 'u7b', 'name': 'Someone', 'email': 'old@x.in', 'legacy_ids': ['o7']}], 'masters/lead-subcategory/rows': [{'id': 'sc1', 'name': 'Glow Sign', 'legacy_ids': ['g1']}], 'leads': [{'id': 'L3', 'lead_no': '25-26/3', 'owner_id': '@ref:users:n8'}]}}
            (web/'api/migration/data-2-sync.enc').write_text(json.dumps(seal(pem, up)))
            r = get('automigrate')['runs']['2-sync']['result']; assert r['skipped'] == {'masters/users/rows': 1} and r['unresolved'] == [], r
            nu = c.call('get', {'path': 'masters/users/rows', 'id': 'u8'})['data']; assert nu['name'] == 'New Person' and 'pw_hash' not in nu and not nu.get('has_password'), nu
            assert c.call('get', {'path': 'masters/lead-subcategory/rows', 'id': 'sc1'})['data']['name'] == 'Glow Sign'
            assert c.call('get', {'path': 'leads', 'id': 'L3'})['data']['owner_id'] == 'u8' and c.call('get', {'path': 'masters/users/rows', 'id': 'u7b'})['exists'] is False
            c.call('delete', {'path': 'leads', 'id': 'L3'})
            # Changed-rows sync: a device with a token gets only the records saved since; without one, the full list.
            b1 = c.call('batch&paths=leads,quotations'); assert set(b1['lists']) == {'leads', 'quotations'} and len(b1['lists']['leads']) == 1, b1
            vv = lambda b: ','.join(b['vers'][p] for p in ['leads', 'quotations'])
            b2 = c.call('batch&paths=leads,quotations&vers=' + vv(b1)); assert not b2['lists'] and not b2['delta'], b2
            c.call('set', {'path': 'leads', 'id': 'L2', 'data': {'lead_no': '25-26/2'}})
            b3 = c.call('batch&paths=leads,quotations&vers=' + vv(b2)); assert not b3['lists'] and list(b3['delta']) == ['leads'], b3
            assert [r['id'] for r in b3['delta']['leads']['rows']] == ['L2'] and b3['delta']['leads']['del'] == [], b3
            c.call('delete', {'path': 'leads', 'id': 'L2'})
            b4 = c.call('batch&paths=leads,quotations&vers=' + vv(b3)); assert b4['delta']['leads'] == {'rows': [], 'del': ['L2']}, b4
            b5 = c.call('batch&paths=leads,quotations&vers=v:0,' + b4['vers']['quotations']); assert list(b5['lists']) == ['leads'], b5  # wrong shape: full list
            b6 = c.call('batch&paths=leads&vers=m:999999999'); assert list(b6['lists']) == ['leads'], b6  # ahead of the server: full list
            # Fresh start: transactions and counters go, masters and settings stay, and the backup holds every cleared record.
            c.call('set', {'path': 'leads', 'id': 'FL', 'data': {'lead_no': 'F1', 'note': 'हिन्दी "quote"\nline'}}); c.call('set', {'path': 'leads/FL/followups', 'id': 'ff', 'data': {'status': 'Success', 'remarks': 'x'}})
            c.call('set', {'path': 'app_settings', 'id': 's1', 'data': {'key': 'k'}}); vb = c.call('batch&paths=leads')
            masters = c.call('migrate', {'cmd': 'status'})['masters']
            bad = {'kind': 'umang-fresh-start', 'phase': 'fresh-0', 'clear': ['leads', 'masters/customers/rows']}; (web/'api/migration/data-fresh-0.enc').write_text(json.dumps(seal(pem, bad)))
            try: get('automigrate'); raise SystemExit('masters must never be cleared')
            except AssertionError: pass
            except Exception as e: assert '500' in str(e), e
            assert c.call('get', {'path': 'leads', 'id': 'FL'})['exists']; (web/'api/migration/data-fresh-0.enc').unlink()
            fresh = {'kind': 'umang-fresh-start', 'phase': 'fresh-1', 'clear': ['leads', 'leads/%/followups', 'quotations', 'work_orders', 'counters']}; (web/'api/migration/data-fresh-1.enc').write_text(json.dumps(seal(pem, fresh)))
            r = get('automigrate')['runs']['fresh-1']['result']; bk = [json.loads(x) for x in next((root/'config').glob('umang-data-backup-fresh-1-*.json')).read_text(encoding='utf-8').splitlines()]
            assert r['backed_up'] == len(bk) - 1 == sum(r['cleared'].values()) and r['cleared']['leads/%/followups'] >= 1, r
            assert any(x.get('id') == 'FL' and json.loads(x['body'])['note'] == 'हिन्दी "quote"\nline' for x in bk), bk
            assert c.call('get', {'path': 'leads', 'id': 'FL'})['exists'] is False and c.call('get', {'path': 'app_settings', 'id': 's1'})['exists'] is True
            assert c.call('migrate', {'cmd': 'status'})['masters'] == masters
            assert c.call('batch&paths=leads&vers=' + vb['vers']['leads'])['lists'] == {'leads': []}  # open devices drop the old records
            # Clearing Work Orders resets only the Work Order number counters; job numbers keep counting.
            import sqlite3; db = sqlite3.connect(root/'config'/'umang-data.sqlite'); db.executemany('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', [('counters', 'work-order-2026', '{"next":9}'), ('counters', 'job-2026', '{"next":457}'), ('work_orders', 'W1', '{"no":"WO1"}')]); db.commit(); db.close()
            fresh2 = {'kind': 'umang-fresh-start', 'phase': 'fresh-2', 'clear': ['work_orders', 'counters:work-order-%']}; (web/'api/migration/data-fresh-2.enc').write_text(json.dumps(seal(pem, fresh2)))
            r2 = get('automigrate')['runs']['fresh-2']['result']; assert r2['cleared'] == {'work_orders': 1, 'counters:work-order-%': 1}, r2
            db = sqlite3.connect(root/'config'/'umang-data.sqlite'); left = sorted(r[0] for r in db.execute("SELECT id FROM umang_documents WHERE collection_path='counters'")); db.close(); assert 'job-2026' in left and 'work-order-2026' not in left, left
            # Deleting drafts: only Work Orders that never got a number go; issued, cancelled-after-issue and opening ones stay.
            db = sqlite3.connect(root/'config'/'umang-data.sqlite'); db.executemany("INSERT INTO umang_documents(collection_path,id,body) VALUES('work_orders',?,?)", [('D1', '{"no":"","status":"Draft"}'), ('D2', '{"no":"","status":"Cancelled"}'), ('I1', '{"no":"WO-26/27-00001","status":"Issued"}'), ('C1', '{"no":"WO-26/27-00002","status":"Cancelled"}'), ('O1', '{"status":"Issued","opening":true}'), ('O2', '{"status":"Cancelled","opening":true}')]); db.commit(); db.close()
            vb = c.call('batch&paths=work_orders'); (web/'api/migration/data-fresh-3.enc').write_text(json.dumps(seal(pem, {'kind': 'umang-fresh-start', 'phase': 'fresh-3', 'clear': ['work_orders@drafts']})))
            r3 = get('automigrate')['runs']['fresh-3']['result']; assert r3['cleared'] == {'work_orders@drafts': 2} and r3['backed_up'] == 2, r3
            db = sqlite3.connect(root/'config'/'umang-data.sqlite'); left = sorted(r[0] for r in db.execute("SELECT id FROM umang_documents WHERE collection_path='work_orders'")); db.close(); assert left == ['C1', 'I1', 'O1', 'O2'], left
            nb = c.call('batch&paths=work_orders&vers=' + vb['vers']['work_orders']); assert sorted((nb.get('delta') or {}).get('work_orders', {}).get('del', [])) == ['D1', 'D2'] or sorted(x['id'] for x in (nb.get('lists') or {}).get('work_orders', [])) == left, nb  # open devices drop them
            print('Automatic migration checks passed: key kept private, sealed file, backup saved, runs once, changed-only sync.')
        finally: proc.terminate(); proc.wait(5)
main()
