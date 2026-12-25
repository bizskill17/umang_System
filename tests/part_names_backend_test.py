"""Part Names as the one item list: the one-time step (api/part_names.php) and who may add a name, against an isolated SQLite store; never accesses production."""
import hashlib, json, os, shutil, socket, subprocess, tempfile, threading, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-designs-') as tmp:
        root=Path(tmp); web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log,env=dict(os.environ,PHP_CLI_SERVER_WORKERS='4'))
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
                put=lambda path,id,data,status=200,who=c:who.call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200,who=c:who.call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data']
                import sqlite3
                P='masters/part-names/rows';M='masters/items/rows'
                for i,n in [('p1','STRICKER'),('p2','Sticker'),('p3','3MM WHITE ARCYLIC WITH EYELIT'),('p4','LARYARD'),('p5','Laryard'),('p6','SMPS 400 watt RP'),('p7','Flex Banner'),('p8','Installation')]:put(P,i,{'name':n,'status':'Active'})
                for i,n,ch in [('i1','Glow Sign Board',''),('i2','Flex Banner',''),('i3','Never Quoted',''),('c1','Transport','Charge'),('c2','Installation','Charge')]:put(M,i,{'name':n,'status':'Active','category':ch,'photo':{'id':'x'}})
                line=lambda i,k:{'lk':k,'item_id':i,'qty':'1','uom':'Nos','rate':'10','gst_pct':'18'}
                put('quotations','q1',{'status':'Prepared','customer_id':'c1','items':[line('i1','0'),line('i2','1')]});before=get('quotations','q1')
                store=[p for p in root.rglob('*') if p.is_file() and p.read_bytes()[:15]==b'SQLite format 3'][0];again=lambda:[(q.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='part-names-v1'"),q.commit(),q.close()) for q in [sqlite3.connect(store,timeout=10)]]
                seq=c.call('list&path='+P);again()
                now={x['id']:x.get('data',x) for x in c.call('list&path='+P)['docs']};nm=lambda i:(now[i]['name'],now[i]['status'])
                assert nm('p1')==('STRICKER','Inactive') and nm('p2')==('Sticker','Active'),now   # the right name was there already
                assert nm('p3')==('3MM WHITE ACRYLIC WITH EYELET','Active') and nm('p4')==('LANYARD','Active') and nm('p5')==('Laryard','Inactive') and nm('p6')==('SMPS 400 watt RP','Active'),now
                assert nm('i1')==('Glow Sign Board','Active') and 'i2' not in now and 'i3' not in now,now   # used in a quotation; name there already; never used
                assert now['c1']['category']=='Charge' and now['c2']['category']=='Charge' and now['p8']['name']=='Installation' and now['i1']['photo']=={'id':'x'},now
                assert get('quotations','q1')==before and get(M,'i1')['name']=='Glow Sign Board' and len(c.call('list&path='+M)['docs'])==5
                put(P,'p9',{'name':'ARCYLIC','status':'Active'});assert {x['id']:x.get('data',x) for x in c.call('list&path='+P)['docs']}['p9']['name']=='ARCYLIC'   # only once
                put('job_templates','p2',{'item_id':'p2','parts':[{'name':'','per':1,'steps':['Printing']}]});put('job_templates','i3',{'item_id':'i3','parts':[{'name':'','per':1,'steps':['Printing']}]},400)
                # A person with the right on the Items master may add a name with the +, also a charge, but change nothing.
                salt='cd'*16;pw='Pass-Word-1';put('masters/user-roles/rows','m',{'name':'Manager'})
                put('masters/users/rows','u1',{'name':'Asha','email':'a@example.invalid','role_id':'m','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':['quotations.add','master:m-items']})
                e=Client(c.base);e.login('Asha',pw);put(P,'n1',{'name':'Packing','category':'Charge','status':'Active'},200,e);put(P,'n1',{'name':'Packing 2','status':'Active'},403,e);put(P,'n2',{'name':'sticker','status':'Active'},403,e);update(P,'p2',{'name':'z'},403,e)
                update('masters/users/rows','u1',{'allowed_views':['quotations.add']});put(P,'n3',{'name':'New One','status':'Active'},403,e)
                print('Part Names passed: spelling, charges, items of quotations, only once, templates and rights.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
