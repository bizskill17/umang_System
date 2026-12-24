"""Operational validation against an isolated SQLite store; never accesses production."""
import json, os, shutil, socket, subprocess, tempfile, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-operations-') as tmp:
        root=Path(tmp); web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log)
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
                def put(path,id,data,status=200):return c.call('set',{'path':path,'id':id,'data':data},expected=status)
                def update(path,id,data,status=200):return c.call('update',{'path':path,'id':id,'data':data},expected=status)
                def delete(path,id,status=200):return c.call('delete',{'path':path,'id':id},expected=status)
                put('masters/state/rows','s1',{'name':'Assam'})
                put('masters/city/rows','city1',{'name':'Guwahati','state_id':'s1'})
                put('masters/customer-category/rows','cc1',{'name':'Retail'})
                put('masters/customer-subcategory/rows','cs1',{'name':'Shop'})
                customer={'name':'Acme','state_id':'s1','city_id':'city1','category_id':'cc1','subcategory_ids':['cs1'],'mobile':'9876543210'}
                for k in ['name','category_id','subcategory_ids','city_id','mobile']:
                    bad=dict(customer);bad.pop(k);put('masters/customers/rows','bad',bad,400)
                put('masters/customers/rows','c1',customer)
                delete('masters/city/rows','city1',400)
                put('masters/items/rows','unused',{'name':'Unused'});delete('masters/items/rows','unused')
                put('masters/uom/rows','fixed',{'name':'Foot','protected':True});delete('masters/uom/rows','fixed',400)
                put('leads','l1',{'customer_id':'c1','firm_id':'f1','owner_id':'u1'})
                put('leads/l1/followups','bad',{'status':'Follow Up Again','remarks':''},400)
                put('leads/l1/followups','ok',{'status':'Follow Up Again','remarks':'Call tomorrow'})
                put('quote_followups','bad',{'status':'Quotation Rejected','remarks':''},400)
                put('quotations','q1',{'status':'Pending Sending','lead_id':'l1','customer_id':'c1'})
                update('quotations','q1',{'status':'Pending Approval'},400)
                update('quotations','q1',{'sent':{'proof':{'id':'fake'}}},400)
                import base64
                photo=c.upload(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j4o0AAAAASUVORK5CYII='),'screen.png','image/png')
                proof={'id':photo['id'],'type':photo['contentType'],'name':'screen.png'}
                update('quotations','q1',{'status':'Pending Approval','sent':{'proof':proof}})
                put('quote_followups','sent',{'status':'Quotation Sent','doc':proof})
                put('designs','d1',{'source_locked':True,'lead_id':'l1','customer_id':'wrong'})
                assert c.call('get&path=designs&id=d1')['data']['customer_id']=='c1'
                update('designs','d1',{'lead_id':'other'},400)
                update('designs','d1',{'source_locked':False,'customer_id':'other'},400)
                update('quotations','q1',{'status':'Approved'})
                put('projects','p1',{'quotation_id':'q1','status':'In Progress'})
                put('projects','p2',{'quotation_id':'q1','status':'In Progress'},400)
                # The project number is written on the locked quotation in the same save; client and lead stay locked.
                put('quotations','qk',{'status':'Approved','lead_id':'l1','customer_id':'c1','source_locked':True})
                update('quotations','qk',{'project_id':'zz'},400)
                put('projects','pk',{'quotation_id':'qk','status':'In Progress'})
                qk=c.call('get&path=quotations&id=qk')['data'];assert qk['project_id']=='pk' and qk['source_locked'] and qk['customer_id']=='c1'
                update('quotations','qk',{'project_id':'pk','remarks':'ok'});update('quotations','qk',{'project_id':'p1'},400);update('quotations','qk',{'lead_id':'other'},400)
                put('projects','pk2',{'quotation_id':'qk','status':'In Progress'},400)
                # A project saved before this fix gets its number on the quotation once, by itself.
                import sqlite3
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);old=json.loads(db.execute("SELECT body FROM umang_documents WHERE collection_path='quotations' AND id='qk'").fetchone()[0]);old['project_id']=''
                db.execute("UPDATE umang_documents SET body=? WHERE collection_path='quotations' AND id='qk'",[json.dumps(old)]);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='quotation-link-v1'");db.commit();db.close()
                qk=c.call('get&path=quotations&id=qk')['data'];assert qk['project_id']=='pk' and qk['remarks']=='ok'
                # An approved quotation changes only by going back to checking; lines in jobs are protected; new jobs wait.
                line=lambda i,q,**k:dict({'item_id':i,'qty':q,'uom':'Nos','width':'','height':''},**k)
                put('quotations','qr',{'status':'Approved','customer_id':'c1','total':100,'items':[line('a','5'),line('b','10')]})
                put('jobs','jr',{'quotation_id':'qr','status':'Pending','items':[{'lid':'L1','src':'qr:1','qty':6}]})
                update('quotations','qr',{'total':200},400)
                update('quotations','qr',{'items':[line('b','12',lk='1')]},400)
                back={'status':'Pending Checking','approved_once':True,'sent':None,'versions':[{'rev':0,'status':'Approved','sent':{'date':'2026-10-01'}}]}
                update('quotations','qr',dict(back,items=[line('a','5',lk='0')]),400)
                update('quotations','qr',dict(back,items=[line('b','5',lk='1')]),400)
                update('quotations','qr',dict(back,items=[line('c','10',lk='1')]),400)
                update('quotations','qr',dict(back,items=[line('b','12',lk='1')]))
                put('jobs','jr2',{'quotation_id':'qr','status':'Pending','items':[{'lid':'L1','src':'qr:1','qty':1}]},400)
                update('quotations','qr',{'sent':{'date':'2026-12-01'}},400)
                update('quotations','qr',{'status':'Approved','sent':{'date':'2026-10-01'}})
                put('jobs','jr2',{'quotation_id':'qr','status':'Pending','items':[{'lid':'L1','src':'qr:1','qty':1}]})
                # A charge may be added to an approved quotation at once, waiting to be checked; goods and other changes may not.
                items=[line('b','12',lk='1')];chg={'kind':'charge','item_id':'h','qty':'1','rate':'2000','lk':'2','chk':'pending'}
                update('quotations','qr',{'total':300,'items':items+[line('z','1',lk='2')]},400)
                update('quotations','qr',{'total':300,'items':items+[dict(chg,chk='ok')]},400)
                update('quotations','qr',{'total':300,'items':[line('b','13',lk='1'),chg]},400)
                update('quotations','qr',{'total':300,'items':items+[chg]})
                update('quotations','qr',{'items':items+[dict(chg,rate='1',chk='ok')]},400)
                update('quotations','qr',{'items':items+[dict(chg,chk='ok',chk_by='u1')]})
                update('quotations','qr',{'total':100,'items':items},400)
                # The steps nobody asked for go away once: unused ones are removed, a used one stays inactive.
                steps=lambda:{r['id']:r['data'].get('status') for r in c.call('list&path=masters/job-steps/rows')['docs']}
                assert set(steps())=={'step-printing','step-laser','step-fabrication','step-cutting'}
                for n in ['Lamination','Painting','LED Wiring']:put('masters/job-steps/rows','step-'+n.lower().replace(' ','-'),{'name':n,'status':'Active'})
                put('job_assign','ap',{'job_id':'jr','stage':'Painting'})
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='job-steps-v2'");db.commit();db.close()
                left=steps();assert len(left)==5 and left['step-painting']=='Inactive' and left['step-printing']=='Active',left
                # The quotations team creates projects without Projects department access.
                import hashlib
                salt='0123456789abcdef0123456789abcdef';password='EmployeePassword123'
                user={'name':'Quotation Team','email':'q@example.invalid','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',password.encode(),salt.encode(),120000).hex(),'allowed_views':['quotations.pending-create']}
                put('masters/users/rows','quser',user)
                put('quotations','q2',{'status':'Approved','customer_id':'c1'})
                employee=Client(c.base);employee.login('Quotation Team',password)
                employee.call('set',{'path':'projects','id':'p3','data':{'quotation_id':'q2','status':'In Progress'}})
                # Recce and design: an employee sees only those linked to them; "See all" and the Admin role see all.
                rd=dict(user,name='Field Staff',email='f@example.invalid',allowed_views=['recce.in-progress','design.in-progress'])
                put('masters/users/rows','fs',rd)
                for i,b in {'la':{'owner_id':'fs'},'lb':{'assigned_to':'fs'},'lc':{}}.items():put('leads',i,dict({'customer_id':'c1','firm_id':'f1'},**b))
                put('projects','pc',{'status':'Canceled','controller':'fs'});put('projects','po',{'status':'Canceled','owner':'zz'})
                for i,b in {'ra':{'lead_id':'la'},'rb':{'lead_id':'lb'},'rc':{'lead_id':'lc'},'rd':{'lead_id':'lc','assigned_to':'fs'},'re':{'project_id':'pc'},'rf':{'project_id':'po'}}.items():put('recce',i,dict({'units':1},**b))
                for i,b in {'da':{'lead_id':'la'},'dc':{'lead_id':'lc'},'dd':{'lead_id':'lc','designer':'fs'}}.items():put('designs',i,dict({'count':1},**b))
                put('recce_updates','ua',{'recce_id':'ra'});put('recce_updates','uc',{'recce_id':'rc'});put('design_updates','va',{'design_id':'da'});put('design_updates','vc',{'design_id':'dc'})
                staff=Client(c.base);staff.login('Field Staff',password)
                def seen(cl):
                    b=cl.call('batch&paths=recce,designs,recce_updates,design_updates&vers=');return {k:sorted(r['id'] for r in v) for k,v in b['lists'].items()}
                v=seen(staff);assert v=={'recce':['ra','rb','rd','re'],'designs':['da','dd'],'recce_updates':['ua'],'design_updates':['va']},v
                assert staff.call('get&path=recce&id=rc')['data'] is None and staff.call('get&path=recce&id=ra')['data']
                assert sorted(r['id'] for r in staff.call('list&path=recce')['docs'])==['ra','rb','rd','re']
                tok=staff.call('batch&paths=recce&vers=')['vers']['recce']
                update('leads','lc',{'owner_id':'fs'})
                b=staff.call('batch&paths=recce&vers='+tok);assert 'rc' in [r['id'] for r in b['lists']['recce']],b
                update('masters/users/rows','fs',{'see_all_rd':'Yes'});staff=Client(c.base);staff.login('Field Staff',password);assert len(seen(staff)['recce'])>=6
                assert len(seen(c)['recce'])>=6
                print('Operational backend checks passed: required fields, references, protected masters, follow-up remarks, real screenshot proof, inherited locks, duplicate prevention and quotation-team access.')
            finally:proc.terminate();proc.wait(timeout=10)
if __name__=='__main__':main()
