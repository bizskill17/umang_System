"""One job is deleted once, with everything against it and a backup (owner, 26/12/2026: "Delete only job 10"). Works on an isolated SQLite store."""
import hashlib, json, os, shutil, socket, sqlite3, subprocess, tempfile, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-billing-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-26';count=[0]
                def new(k):count[0]+=1;return k+str(count[0])
                put=lambda path,id,data,status=200:c.call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200:c.call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data']
                says=lambda r,t:t in json.dumps(r).replace('\\/','/')
                def older(path,id,data):   # as it was saved before 26/12/2026; the server takes such a record no more
                    db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute('INSERT OR REPLACE INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',[path,id,json.dumps(data)]);db.commit();db.close()
                for i,n in [('i1','Front Sign Board'),('i2','Flex Banner'),('i3','Standee')]:put('masters/part-names/rows',i,{'name':n,'status':'Active'})
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'})
                ql=lambda k,qty,rate,base,item='i3',**o:dict({'lk':k,'item_id':item,'qty':str(qty),'uom':'Nos','width':'','height':'','rate':str(rate),'gst_pct':'18','base':base,'gst':round(base*.18,2),'amount':round(base*1.18,2)},**o)
                quote=lambda p,items,**k:dict({'no':'UC/'+p,'mode':'app','status':'Approved','approved_once':True,'made_for':'project','customer_id':'c1','firm_id':'f1','project_id':p,'items':items,'versions':[]},**k)
                fee={'lk':'9','kind':'charge','basis':'lump','item_id':'i2','qty':'1','uom':'','rate':'500','gst_pct':'18','base':500,'gst':90,'amount':590}
                def project(*items):
                    p=new('p');put('projects',p,{'no':'26-27/'+p,'customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'','owner':'x'})
                    put('quotations','q'+p,quote(p,list(items)));return p,'q'+p
                ty=lambda n,**k:dict({'lid':'L%d'%n,'type':'Readymade','src':'','qty':4,'uom':'Nos','item_id':'i3','width':'','height':'','description':'','location':'','parts':[],'steps':[]},**k)
                def typed(p,*items):j=new('j');put('jobs',j,{'date':D,'project_id':p,'customer_id':'c1','status':'Pending','items':[ty(i+1,**x) for i,x in enumerate(items)]});return j,[x['src'] for x in get('jobs',j)['items']]
                def from_quote(p,q,**k):j=new('o');older('jobs',j,{'no':'26/27 - '+j[1:],'seq':1,'fy':'26-27','date':D,'project_id':p,'quotation_id':q,'customer_id':'c1','status':'In Progress','lid_seq':1,'items':[ty(1,src=q+':0',**k)]});return j
                def send(p,j,*qty):x=new('x');put('dispatches',x,{'project_id':p,'customer_id':'c1','date':D,'items':[{'job_id':j,'lid':'L%d'%(i+1),'qty':q} for i,q in enumerate(qty) if q]});return x
                def body(p,lines,**k):
                    l=[{'src':s,'item_id':i,'qty':q,'base':b,'gst':round(b*.18,2),'gst_pct':'18'} for s,b,i,q in lines];s=round(sum(x['base'] for x in l),2);g=round(sum(x['gst'] for x in l),2)
                    return dict({'type':'Bill','no':new('PI-'),'project_id':p,'customer_id':'c1','firm_id':'f1','status':'Not Sent','date':D,'lines':l,'subtotal':s,'gst':g,'round_off':0,'total':round(s+g,2),'received':0},**k)
                def bill(p,s,b,status=200,item='i3',qty=1):id=new('b');r=put('proformas',id,body(p,[(s,b,item,qty)]),status);return r if status!=200 else id
                def due(p,s,amount,item='i3'):   # exactly this can be billed now, and not one rupee more
                    r=bill(p,s,amount+1,400,item);assert says(r,'only after it is on a delivery challan'),r;return bill(p,s,amount,200,item) if amount else None
                def post(*ids):
                    for i in ids:update('proformas',i,{'status':'Pending Tally'})
                    return c.call('proforma',{'cmd':'post','ids':list(ids),'no':new('T'),'date':D,'amount':str(round(sum(get('proformas',i)['total'] for i in ids),2)),'by':'u7','reason':'r'})['bill_type']
                credit=lambda **k:c.call('credit',dict({'date':D,'by':'u7','reason':'r'},**{a:b for a,b in k.items() if a!='status'}),expected=k.get('status',200))

                def sql(q,*a):db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);r=db.execute(q,a).fetchall();db.commit();db.close();return r
                def run(once='job-delete-10-v1'):sql("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id=?",once);put('masters/uom/rows',new('u'),{'name':new('U'),'status':'Active'});return json.loads(sql("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id=?",once)[0][0])
                everything=lambda:{(p,i):json.loads(b) for p,i,b in sql("SELECT collection_path,id,body FROM umang_documents WHERE collection_path NOT IN ('_migrations','masters/uom/rows')")}
                N=[100]
                def ten(p,*items,**k):   # Job 26/27 - 10; the one before it gives the number away
                    for (i,b) in sql("SELECT id,body FROM umang_documents WHERE collection_path='jobs'"):
                        b=json.loads(b)
                        if b.get('no')=='26/27 - 10':N[0]+=1;older('jobs',i,dict(b,no='26/27 - %d'%N[0]))
                    j,S=typed(p,*items);older('jobs',j,dict(get('jobs',j),no='26/27 - 10',status='In Progress',**k));return j,S
                assert run()['result']=='0 jobs have this number'
                # a job with everything, on one challan of its own and one shared with another job
                p,q=project(fee);o,(so,)=typed(p,dict(qty=5));o2=get('jobs',o)['no'];j,(s1,s2)=ten(p,dict(qty=4),dict(qty=3,item_id='i1'))
                put('project_rates',p,{'rates':{s1:{'rate':'100','per':'piece','gst':'18'},so:{'rate':'70','per':'piece','gst':'18'}}});A,B=new('a'),new('a');put('masters/vendors/rows','v1',{'name':'V','status':'Active'})
                put('job_assign',A,{'job_id':j,'lid':'L1','stage':'Printing','qty':4,'completed':4,'closed':True,'date':D,'vendor_id':'v1'});put('job_assign',B,{'job_id':o,'lid':'L1','stage':'Printing','qty':5,'completed':0,'date':D});Q=new('q');put('qc',Q,{'job_id':j,'lid':'L1','passed':4,'hold':0,'failed':0,'date':D})
                x1=send(p,j,4);x2=new('x');put('dispatches',x2,{'project_id':p,'customer_id':'c1','date':D,'installation':True,'items':[{'job_id':j,'lid':'L2','qty':3},{'job_id':o,'lid':'L1','qty':5}]});I1,I2=new('n'),new('n')
                for i,jb,l,qn in ((I1,j,'L2',3),(I2,o,'L1',5)):older('installations',i,{'dispatch_id':x2,'job_id':jb,'lid':l,'project_id':p,'qty':qn,'done':0,'date':D,'assignee':'x','log':[]})
                r=credit(cmd='return',dispatch_id=x1,outcome='Credit',items=[{'job_id':j,'lid':'L1','qty':1}]);older('message_log','m1',{'ref':'jobs/'+j,'text':'x'});older('message_log','m2',{'ref':'jobs/'+o,'text':'y'});older('work_orders','w1',{'no':'WO-1','status':'Cancelled','lines':[{'kind':'job_assign','source_id':A,'quantity':4}]})
                was=everything();done=run();now=everything();assert done['result']=='deleted' and done['deleted']['jobs']==1,done
                gone=set(was)-set(now);assert {('jobs',j),('job_assign',A),('qc',Q),('dispatches',x1),('installations',I1),('sales_returns',r['id']),('message_log','m1')}<=gone and {c for c,_ in gone}<={'jobs','job_assign','qc','dispatches','installations','sales_returns','message_log','message_queue','bill_waivers'},gone
                assert [x['job_id'] for x in now[('dispatches',x2)]['items']]==[o] and list(now[('project_rates',p)]['rates'])==[so]
                same={k for k in now if was.get(k)==now[k]};assert set(now)-same=={('dispatches',x2),('project_rates',p)},set(now)-same
                back={(b['path'],b['id']):b['body'] for b in map(json.loads,(root/'config'/done['backup']).read_text().splitlines())};assert back=={k:was[k] for k in gone|{('dispatches',x2),('project_rates',p)}} and oct((root/'config'/done['backup']).stat().st_mode)[-3:]=='600'
                n,_s=typed(p,dict(qty=1));assert get('jobs',n)['no'] not in ('26/27 - 10',o2)
                # what holds it: nothing at all is deleted, and the job says why
                def held(text):
                    was=everything();done=run();now=everything();ch=[k for k in now if was.get(k)!=now[k]];assert text in done['result'] and set(was)==set(now) and len(ch)==1 and ch[0][0]=='jobs' and text in now[ch[0]]['edits'][-1]['what'][0],(done,ch)
                p,q=project(ql('0',10,100,1000));j,(s,)=ten(p,dict(qty=10));send(p,j,10);b=due(p,s,1000);held('Proforma ');update('proformas',b,{'status':'Canceled'});assert run()['result']=='deleted'
                p,q=project(fee);j,S=ten(p,dict(qty=10));A=new('a');put('job_assign',A,{'job_id':j,'lid':'L1','stage':'Printing','qty':4,'completed':0,'date':D,'vendor_id':'v1'});older('work_orders','w2',{'no':'WO-2','status':'Issued','lines':[{'kind':'job_assign','source_id':A,'quantity':4}]});held('Work Order WO-2');older('work_orders','w2',{'no':'WO-2','status':'Cancelled','lines':[{'kind':'job_assign','source_id':A,'quantity':4}]});assert run()['result']=='deleted'
                p,q=project(fee);j,S=ten(p,dict(qty=10));older('jobs','dup',dict(get('jobs',j)));was=everything();assert run()['result']=='2 jobs have this number' and everything()==was
                # Job 26/27 - 9 (owner, 30/12/2026: "job number 9 delete"): made from the quotation, its two items made again in two other jobs, all four on one challan, nothing billed
                p,q=project(ql('0',1,1300,1300),ql('1',1,1300,1300));T=lambda **k:dict({'date':D,'project_id':p,'customer_id':'c1','status':'Completed'},**k)
                older('jobs','nine',T(no='26/27 - 9',seq=9,fy='26-27',quotation_id=q,lid_seq=2,items=[ty(1,src=q+':0',qty=1,steps=['Printing']),ty(2,src=q+':1',qty=1,steps=['Printing'])]))
                (a1,(s1,)),(a2,(s2,))=typed(p,dict(qty=1)),typed(p,dict(qty=1));put('project_rates',p,{'rates':{x:{'rate':'1300','per':'piece','gst':'18'} for x in (s1,s2)}})
                for x,l in (('nine','L1'),('nine','L2'),(a1,'L1'),(a2,'L1')):older('job_assign',new('a'),{'job_id':x,'lid':l,'stage':'Printing','qty':1,'completed':1,'closed':True,'date':D});older('qc',new('q'),{'job_id':x,'lid':l,'completed':1,'date':D})
                older('dispatches','dc4',{'no':'26/27 - 4','project_id':p,'customer_id':'c1','date':D,'items':[{'job_id':'nine','lid':'L1','qty':1},{'job_id':'nine','lid':'L2','qty':1},{'job_id':a1,'lid':'L1','qty':1},{'job_id':a2,'lid':'L1','qty':1}]})
                was=everything();done=run('job-delete-9-v1');now=everything();gone=set(was)-set(now);assert done['result']=='deleted' and done['deleted']=={'jobs':1,'job_assign':2,'qc':2} and done['changed']==1,done
                assert all(k==('jobs','nine') or was[k]['job_id']=='nine' for k in gone) and len(gone)==5;assert {k for k in now if was.get(k)!=now[k]}=={('dispatches','dc4')} and now[('dispatches','dc4')]==dict(was[('dispatches','dc4')],items=was[('dispatches','dc4')]['items'][2:])
                back={(b['path'],b['id']):b['body'] for b in map(json.loads,(root/'config'/done['backup']).read_text().splitlines())};assert back=={k:was[k] for k in gone|{('dispatches','dc4')}}
                bill(p,q+':0',1,400);bill(p,q+':1',1,400);due(p,s1,1300);due(p,s2,1300);assert sum(b['subtotal'] for (c_,_),b in everything().items() if c_=='proformas' and b['project_id']==p)==2600   # each item is billed once
                was=everything();put('masters/uom/rows',new('u'),{'name':new('U'),'status':'Active'});assert everything()==was   # once only
                print('Job delete passed: only that job and what is against it, shared challans keep the others, backup, billed and ordered ones stay.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
