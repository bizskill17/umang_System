"""One Work Order is deleted once and completely, with a backup (owner, 28/12/2026: "1 number wo delete completely"). Works on an isolated SQLite store; never accesses production."""
import json, os, shutil, socket, sqlite3, subprocess, tempfile, time, uuid
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]; NO='WO-26/27-00001'

def main():
    with tempfile.TemporaryDirectory(prefix='umang-wo-del-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-28'
                put=lambda path,id,data:c.call('set',{'path':path,'id':id,'data':data});rows=lambda path:[dict(x['data'],id=x['id']) for x in c.call('list&path='+path)['docs']]
                def cmd(command,**k):return c.call('workorder',dict({'command':command,'vendor_id':'v1','firm_id':'f1','date':D,'advance_ok':True,'request_id':uuid.uuid4().hex},**k))
                def sql(q,*a):db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);r=db.execute(q,a).fetchall();db.commit();db.close();return r
                everything=lambda:{(p,i):json.loads(b) for p,i,b in sql("SELECT collection_path,id,body FROM umang_documents WHERE collection_path NOT IN ('_migrations','masters/uom/rows')")}
                def run():   # the next request of somebody who is signed in, as after the update
                    sql("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='wo-delete-1-v1'");put('masters/uom/rows',uuid.uuid4().hex,{'name':'U','status':'Active'});return json.loads(sql("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id='wo-delete-1-v1'")[0][0])
                for v in ('v1','v2'):put('masters/vendors/rows',v,{'name':v,'status':'Active'})
                r=json.loads(sql("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id='wo-delete-1-v1'")[0][0]);assert r['result']=='0 Work Orders have this number',r   # by itself, at the first request
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC','status':'Active'});put('masters/part-names/rows','i1',{'name':'Standee','status':'Active'});put('projects','p1',{'no':'26-27/1','firm_id':'f1','customer_id':'c1','status':'In Progress','sheet_status':'Submitted'})
                put('jobs','j1',{'date':D,'project_id':'p1','customer_id':'c1','status':'In Progress','items':[{'lid':'L%d'%n,'type':'Production','src':'','item_id':'i1','qty':5,'uom':'Nos','width':'','height':'','description':'','location':'','steps':['Printing'],'part_seq':1,'parts':[{'lid':'L%d.1'%n,'name':'','per':1,'qty':5,'steps':['Printing']}]} for n in (1,2,3,4)]})
                for n,v in ((1,'v1'),(2,'v1'),(3,'v2'),(4,'v1')):put('job_assign','a%d'%n,{'job_id':'j1','lid':'L%d.1'%n,'stage':'Printing','qty':5,'date':D,'target':'2027-01-08','machine_id':'','vendor_id':v,'assignee':'','completed':0,'closed':False,'log':[]})
                line=lambda *n:[dict(kind='job_assign',source_id='a%d'%x,rate='100',gst_pct='0') for x in n];order=lambda *n,**k:cmd('save_order',**dict({'lines':line(*n),'status':'Issued','tax_mode':'None','round_off':'0'},**k))
                orders=lambda:sorted((w['no'],w['status']) for w in rows('work_orders'))

                # ---- the wrong one with everything it can have: revised, downloaded, shared, part of it cancelled, a payment that was taken back; another vendor's order after it
                w1=order(1,2);assert w1['no']==NO;one=w1['id'];assert order(3,vendor_id='v2')['no']=='WO-26/27-00002';order(1,2,id=one,release_surplus=True);cmd('download',id=one);cmd('mark_shared',id=one);cmd('cancel_qty',id=one,reason='less',lines=[{'key':'job_assign:a2:v1','qty':'2'}])
                pay=cmd('payment',amount='150',mode='UPI',account='Bank',allocations=[{'work_order_id':one,'amount':'150'}])['id']
                was=everything();done=run();assert done['result']=='not deleted: A payment is recorded on it.' and everything()==was and 'backup' not in done,done
                al=[a['id'] for a in rows('vendor_allocations')][0];cmd('unallocate',id=al,reason='wrong order');was=everything();done=run();now=everything();gone=set(was)-set(now)
                assert done['result']=='deleted' and done['number_free'] is False and {k for k in now if was.get(k)!=now[k]}==set(),done
                assert ('work_orders',one) in gone and ('vendor_allocations',al) in gone and {p for p,_ in gone}=={'work_orders','work_order_versions','finance_events','vendor_allocations'} and not any(one in json.dumps(b) or NO in json.dumps(b) for b in now.values()),gone
                assert {was[k].get('command') for k in gone if k[0]=='finance_events'}=={'save_order','download','mark_shared','cancel_qty'} and ('vendor_payments',pay) in now and orders()==[('WO-26/27-00002','Issued')]
                back={(b['path'],b['id']):b['body'] for b in map(json.loads,(root/'config'/done['backup']).read_text().splitlines())};assert back=={k:was[k] for k in gone} and oct((root/'config'/done['backup']).stat().st_mode)[-3:]=='600'
                # it happens once only; the tasks can go on a new Work Order, and number 1 is not given again, because number 2 was made after it
                put('masters/uom/rows','later',{'name':'U2','status':'Active'});assert orders()==[('WO-26/27-00002','Issued')];w3=order(1,2);assert w3['no']=='WO-26/27-00003' and [l['source_id'] for w in rows('work_orders') if w['id']==w3['id'] for l in w['lines']]==['a1','a2']
                # ---- the only one of the year, already cancelled: it goes too, and its number is free again
                sql("DELETE FROM umang_documents WHERE collection_path IN ('work_orders','work_order_versions','finance_events','counters','vendor_allocations','vendor_payments')");x=order(4);assert x['no']==NO;cmd('cancel_order',id=x['id'],reason='by mistake');done=run();assert done['result']=='deleted' and done['number_free'] is True and orders()==[],done
                assert json.loads((root/'config'/done['backup']).read_text().splitlines()[-1])=={'path':'counters','id':'work-order-2026','body':{'next':2}};x=order(4);assert x['no']==NO,x
                # ---- what holds it: the vendor's invoice, material issued on it, material given on it. Nothing at all changes
                def held(text):was=everything();done=run();assert done['result']=='not deleted: '+text and everything()==was,done
                cmd('record_bill',id=x['id'],bill_reference='INV-7',bill_date=D);held('The vendor invoice INV-7 is recorded on it.');cmd('remove_bill',id=x['id'],reason='wrong')
                m=cmd('payment',mode='Material',work_order_id=x['id'],materials=[{'name':'Vinyl','qty':1,'rate':'10','gst_pct':'0'}]);held('Material '+m['no']+' is issued on it.');cmd('reverse_payment',id=m['id'],reason='wrong')
                s=cmd('supply',work_order_id=x['id'],materials=[{'name':'Vinyl','qty':1}]);held('Material '+s['no']+' is given on it.');cmd('supply_cancel',id=s['id'],reason='wrong');done=run();assert done['result']=='deleted' and orders()==[],done
                # an old bill of Opening Balances with the same words is no Work Order
                cmd('opening',advance='',lines=[{'no':NO,'date':D,'amount':'500'}]);was=everything();assert run()['result']=='0 Work Orders have this number' and everything()==was
                print('Work Order delete passed: only that Work Order, its revisions and its ledger lines; its tasks wait again; the number is free only if it was the last; backup; payments, invoices and material hold it.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
