"""Two designs given before designs had item names are deleted once (owner, 29/12/2026: DSN-26-27/1 and DSN-26-27/6). Works on an isolated SQLite store."""
import json, os, shutil, socket, sqlite3, subprocess, tempfile, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]
A,B,MARK='DSN-26-27/1','DSN-26-27/6','design-delete-1-6-v1'

def main():
    with tempfile.TemporaryDirectory(prefix='umang-dd-') as tmp:
        root=Path(tmp); web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log,env=dict(os.environ,PHP_CLI_SERVER_WORKERS='2'))
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-24';count=[0]
                def new(k):count[0]+=1;return k+('%03d'%count[0])+'z'*20
                def sql(q,*a):db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);r=db.execute(q,a).fetchall();db.commit();db.close();return r
                older=lambda path,id,data:sql('INSERT OR REPLACE INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',path,id,json.dumps(data))
                everything=lambda:{(p,i):json.loads(b) for p,i,b in sql("SELECT collection_path,id,body FROM umang_documents WHERE collection_path NOT IN ('_migrations','masters/uom/rows')")}
                result=lambda:json.loads(sql("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id=?",MARK)[0][0])
                touch=lambda:c.call('set',{'path':'masters/uom/rows','id':new('u'),'data':{'name':new('U'),'status':'Active'}},expected=200)
                def run():sql("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id=?",MARK);was=everything();touch();return result(),was,everything()
                touch();assert result()=={'at':result()['at'],'designs':{A:'0 designs have this number',B:'0 designs have this number'},'result':'nothing deleted'}
                # a design of the old kind with its work, approval, messages and its number in a follow-up; beside it others of both kinds
                def design(no,**k):
                    d,w,a=new('d'),new('w'),new('a');older('designs',d,dict({'no':no,'date':D,'customer_id':'c1','designer':'x1','status':'Completed','count':6,'done':{'completed':6,'cancel':0,'approved':6}},**k))
                    older('design_updates',w,{'design_id':d,'completed':6,'by':'x1'});older('design_updates',a,{'design_id':d,'kind':'approval','update_id':w,'approved':6,'by':'x1'});return d,w,a
                older('projects','p1',{'no':'26-27/7','status':'In Progress','customer_id':'c1','sheet_status':'Submitted'});older('projects','p2',{'no':'26-27/8','status':'In Progress','customer_id':'c1','sheet_status':'Submitted'})
                older('jobs','j1',{'no':'26/27 - 5','project_id':'p2','status':'Completed','items':[{'lid':'L1','type':'Production','src':'J:0123456789abcdef','qty':16}]});older('dispatches','x1',{'no':'26/27 - 1','project_id':'p2','items':[{'job_id':'j1','lid':'L1','qty':16}]})
                d1,w1,a1=design(A,project_id='p2',lead_id='l1',doc={'id':'f'*32,'name':'Sheet.xlsx'});d6,w6,a6=design(B,project_id='p1');keep=design('DSN-26-27/10',project_id='p1');rows=design('DSN-26-27/16',project_id='p1',lines=[{'k':'1','item_id':'i1'}])
                older('leads/l1/followups','f1',{'work_nos':[A,'DSN-26-27/10'],'remarks':'r'});older('leads/l1/followups','f2',{'work_nos':[A]});older('leads/l1/followups','f3',{'remarks':'x'})
                for i,ref in (('m1','designs/'+d1),('m2','designs/'+keep[0]),('m3','designs/'+d6)):older('message_log',i,{'ref':ref,'text':'t','status':'sent'})
                done,was,now=run();assert done['result']=='deleted' and done['designs']=={A:'deleted with 3 entries',B:'deleted with 3 entries'},done
                gone=set(was)-set(now);assert gone=={('designs',d1),('design_updates',w1),('design_updates',a1),('designs',d6),('design_updates',w6),('design_updates',a6),('message_log','m1'),('message_log','m3')},gone
                chg={k for k in now if was.get(k)!=now[k]};assert chg=={('leads/l1/followups','f1'),('leads/l1/followups','f2')},chg;assert now[('leads/l1/followups','f1')]=={'work_nos':['DSN-26-27/10'],'remarks':'r'} and 'work_nos' not in now[('leads/l1/followups','f2')]
                # the backup holds everything as it was, and can be put back whole
                f=root/'config'/done['backup'];back={(b['path'],b['id']):b['body'] for b in map(json.loads,f.read_text().splitlines())};assert back=={k:was[k] for k in gone|chg} and oct(f.stat().st_mode)[-3:]=='600'
                for (p,i),b in back.items():older(p,i,b)
                assert everything()==was
                # never again by itself: the designs that were put back stay
                touch();assert everything()==was
                # what keeps a design; the other one goes all the same
                def held(text,path,id,data):
                    older(path,id,data);r,w,n=run();assert text in r['designs'][A] and r['designs'][B].startswith('deleted') and ('designs',d1) in n and ('designs',d6) not in n,r
                    for (p,i),b in w.items():older(p,i,b)
                    sql('DELETE FROM umang_documents WHERE collection_path=? AND id=?',path,id)
                held('jobs 26/27 - 9 has it','jobs','j9',{'no':'26/27 - 9','project_id':'p2','status':'In Progress','items':[],'design_lines':[a1]})
                held('work_orders WO-1 has it','work_orders','wo',{'no':'WO-1','status':'Issued','lines':[{'kind':'designs','source_id':d1}]})
                held('2 designs have this number','designs','twin',{'no':A,'count':1})
                for k in ({'item_id':'i1'},{'item':'Board'},{'lines':[{'k':'1'}]}):
                    o=was[('designs',d1)];older('designs',d1,dict(o,**k));r,w,n=run();assert r['designs'][A]=='it has an item name' and ('designs',d1) in n,r
                    for (p,i),b in w.items():older(p,i,b)
                    older('designs',d1,o)
                # the page itself gives nothing away
                assert subprocess.run(['curl','-s','-o','/dev/null','-w','%{http_code}',f'http://127.0.0.1:{port}/api/design_delete.php'],capture_output=True,text=True).stdout=='404'
            finally:proc.terminate();proc.wait()
    print('Old designs deleted once: passed (what goes, what stays, backup put back whole, once only, reasons that keep a design).')
main()
