"""The work of one project starts again, once (owner, 28/12/2026: dispatch, quality check and assignments of Project 26-27/6 go, to assign again). Works on an isolated SQLite store."""
import json, os, shutil, socket, sqlite3, subprocess, tempfile, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]
NO='26-27/6';MARK='project-reset-6-v1';STEPS=['Printing','Laser','Fabrication','Cutting']

def main():
    with tempfile.TemporaryDirectory(prefix='umang-reset-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-28';count=[0]
                def new(k):count[0]+=1;return k+str(count[0])
                put=lambda path,id,data,status=200:c.call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200:c.call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data']
                def sql(q,*a):db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);r=db.execute(q,a).fetchall();db.commit();db.close();return r
                older=lambda path,id,data:sql('INSERT OR REPLACE INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',path,id,json.dumps(data))   # as another save, or an older version, would have left it
                everything=lambda:{(p,i):json.loads(b) for p,i,b in sql("SELECT collection_path,id,body FROM umang_documents WHERE collection_path NOT IN ('_migrations','masters/uom/rows')")}
                result=lambda:json.loads(sql("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id=?",MARK)[0][0])
                touch=lambda:put('masters/uom/rows',new('u'),{'name':new('U'),'status':'Active'})
                def run():sql("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id=?",MARK);touch();return result()
                touch();assert result()['result']=='0 projects have this number'   # it has run at the first signed-in request, and never runs again by itself
                for i,n in [('i1','Front Sign Board'),('i3','Standee')]:put('masters/part-names/rows',i,{'name':n,'status':'Active'})
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'});put('masters/vendors/rows','v1',{'name':'V','mobile':'9876543210','status':'Active'})
                for s in STEPS:put('masters/machines/rows',s[0]+'1',{'name':s+' 1','job_step':s,'status':'Active'})
                put('masters/users/rows','x1',{'name':'Worker','email':'w@example.invalid','role_id':'r','status':'Active','pw_salt':'ab'*16,'pw_hash':'ab'*32})
                def project(no=None,**k):p=new('p');put('projects',p,dict({'no':no or '26-27/9'+p[1:],'date':D,'due':'2027-01-31','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'','owner':'x1','controller':'x1'},**k));return p
                it=lambda n,qty,steps=STEPS,parts=1:{'lid':'L%d'%n,'type':'Production' if steps else 'Readymade','src':'','item_id':'i1','qty':qty,'uom':'Nos','width':'','height':'','description':'','location':'','steps':steps,'part_seq':parts,'parts':[{'lid':'L%d.%d'%(n,i+1),'name':'Part %d'%(i+1) if parts>1 else '','per':1,'qty':qty,'steps':steps} for i in range(parts)] if steps else []}
                def job(p,*items):j=new('j');put('jobs',j,{'date':D,'project_id':p,'customer_id':'c1','status':'Pending','items':list(items)});return j,[x['src'] for x in get('jobs',j)['items']]
                def give(j,lid,stage,qty,done=0,**k):a=new('a');put('job_assign',a,dict({'job_id':j,'lid':lid,'stage':stage,'qty':qty,'date':D,'target':'2027-01-09','completed':0,'closed':False,'log':[],'machine_id':stage[0]+'1','vendor_id':'','assignee':''},**k));done and update('job_assign',a,{'completed':done,'closed':done==qty,'log':[{'date':D,'qty':done,'by':'x1'}]});return a
                def check(j,lid,qty):q=new('q');put('qc',q,{'job_id':j,'lid':lid,'passed':qty,'hold':0,'checked':qty,'result':'OK','date':D,'by':'x1'});return q
                def send(p,*lines,**k):x=new('x');put('dispatches',x,dict({'project_id':p,'customer_id':'c1','date':D,'mode_type':'In House','items':[{'job_id':j,'lid':l,'qty':q} for j,l,q in lines]},**k));return x
                credit=lambda **k:c.call('credit',dict({'date':D,'by':'x1','reason':'r'},**k))
                tasks=lambda j,qty_of:{(a['lid'],a['stage']):sum(b['qty'] for b in A if (b['lid'],b['stage'])==(a['lid'],a['stage'])) for A in [[x for (p,_),x in everything().items() if p=='job_assign' and x['job_id']==j]] for a in A}

                # ---- Project 26-27/6: two jobs with work in every step, checked and partly delivered, installed and returned; a canceled job on the same challan. Beside it another project with the same kinds of entries.
                p=project(NO);j1,(s1,s2)=job(p,it(1,4,parts=2),it(2,6,['Printing','Fabrication']));j2,(s3,)=job(p,it(1,3,[]));j3,(s4,)=job(p,it(1,5));q=project();o,(so,)=job(q,it(1,4))
                put('project_rates',p,{'rates':{s:{'rate':'100','per':'piece','gst':'18'} for s in (s1,s2,s3,s4)}});put('project_rates',q,{'rates':{so:{'rate':'100','per':'piece','gst':'18'}}})
                for l in ('L1.1','L1.2'):
                    for s in STEPS:give(j1,l,s,4,4)
                give(j1,'L2.1','Printing',6,6,machine_id='',vendor_id='v1');fab=give(j1,'L2.1','Fabrication',4,1);c.call('jobtasks',{'change':fab,'inst':'u:x1'})
                for s in STEPS:give(j3,'L1.1',s,5,5);give(o,'L1.1',s,4,4)
                older('job_assign','asm',{'job_id':j1,'lid':'L1','stage':'Assembly','qty':4,'completed':4,'closed':True,'date':D,'assignee':'x1','log':[]})
                Q=[check(j1,'L1',4),check(j2,'L1',3),check(j3,'L1',5),check(o,'L1',4)]
                x1=send(p,(j1,'L1',2),(j3,'L1',5),installation=True);x2=send(p,(j1,'L1',1),(j2,'L1',3),installation=True);y=send(q,(o,'L1',4),installation=True);last=get('dispatches',y)['no']
                for i,d,jb,qn in (('n1',x2,j2,3),('n2',x1,j3,5),('n3',y,o,4)):put('installations',i,{'dispatch_id':d,'job_id':jb,'lid':'L1','project_id':p if d!=y else q,'customer_id':'c1','qty':qn,'done':1,'closed':False,'date':D,'target':'2027-01-20','assignee':'x1','vendor_id':'','log':[{'date':D,'qty':1,'by':'x1'}]})
                r1=credit(cmd='return',dispatch_id=x2,outcome='Credit',items=[{'job_id':j2,'lid':'L1','qty':1}])['id'];r2=credit(cmd='return',dispatch_id=x1,outcome='Credit',items=[{'job_id':j1,'lid':'L1','qty':1},{'job_id':j3,'lid':'L1','qty':1}])['id'];credit(cmd='return',dispatch_id=y,outcome='Credit',items=[{'job_id':o,'lid':'L1','qty':1}])
                sql("DELETE FROM umang_documents WHERE collection_path IN ('message_queue','message_log')")
                for i,ref,st in (('m1','dispatches/'+x2,'queued'),('m2','dispatches/'+x2,'sent'),('m3','dispatches/'+y,'queued'),('m4','jobs/'+j1,'queued')):older('message_log',i,{'ref':ref,'status':st,'text':'t','attempts':3});older('message_queue',i,{'after':int(time.time())+9999}) if st=='queued' else None
                older('jobs',j3,dict(get('jobs',j3),status='Canceled'));update('jobs',j1,{'status':'Completed'});update('projects',p,{'status':'Completed','completion':{'date':D,'by':'x1'}});was=everything();done=run();now=everything();assert done['result']=='done',done
                gone=set(was)-set(now);mine={k for k,b in was.items() if k[0] in ('job_assign','qc','installations') and b['job_id'] in (j1,j2)};waiver={k for k,b in was.items() if k[0]=='bill_waivers' and (b['ref_id']==r1 or b['ref_id']==r2 and b['src']==s1)};assert len(waiver)==2 and len([k for k in was if k[0]=='bill_waivers'])==4
                assert gone==mine|waiver|{('dispatches',x2),('sales_returns',r1),('message_log','m1'),('message_queue','m1')},gone^(mine|waiver)
                changed={k for k in now if was.get(k)!=now[k]};assert changed=={('jobs',j1),('jobs',j2),('projects',p),('dispatches',x1),('sales_returns',r2)},changed
                assert now[('dispatches',x1)]=={**was[('dispatches',x1)],'items':[{'job_id':j3,'lid':'L1','qty':5}]};assert [x['job_id'] for x in now[('sales_returns',r2)]['items']]==[j3]   # the canceled job is not touched
                free=lambda b:{k:v for k,v in b.items() if k not in ('status','updatedAt','edits','reopened')}
                for j in (j1,j2):assert free(now[('jobs',j)])==free(was[('jobs',j)]) and now[('jobs',j)]['status']=='Pending',now[('jobs',j)]
                assert now[('jobs',j1)]['installer']==was[('jobs',j1)]['installer'] and now[('projects',p)]['status']=='In Progress' and now[('projects',p)]['reopened'][-1]['completion']=={'date':D,'by':'x1'}
                assert now[('jobs',j1)]['edits'][-1]['what']==['Removed, to assign the work again: delivery %s, %s; return %s; 1 quality check; 3 Printing assignments; 2 Laser assignments; 3 Fabrication assignments; 2 Cutting assignments; 1 Assembly assignment.'%(was[('dispatches',x1)]['no'],was[('dispatches',x2)]['no'],was[('sales_returns',r2)]['no'])],now[('jobs',j1)]['edits'][-1]
                assert now[('jobs',j2)]['edits'][-1]['what'][0].startswith('Removed, to assign the work again: delivery %s; 1 installation; return '%was[('dispatches',x2)]['no'])
                # the backup holds each of these entries as it was, and put back it gives everything as before
                file=root/'config'/done['backup'];back={(b['path'],b['id']):b['body'] for b in map(json.loads,file.read_text().splitlines())};assert back=={k:was[k] for k in gone|changed} and oct(file.stat().st_mode)[-3:]=='600'
                touch();assert everything()==now   # once only
                for (a,i),b in back.items():older(a,i,b)
                assert everything()==was;assert run()['result']=='done' and set(everything())==set(now)

                # ---- the work is given again, all of it, and goes the whole way; the challan has a new number
                T=[{'job_id':j1,'lid':l} for l in ('L1.1','L1.2')]
                for s in STEPS:c.call('jobtasks',{'stage':s,'date':D,'target':'2027-01-20','machine_id':s[0]+'1','tasks':T+([{'job_id':j1,'lid':'L2.1'}] if s in ('Printing','Fabrication') else [])})
                assert tasks(j1,0)=={(l,s):4 for l in ('L1.1','L1.2') for s in STEPS}|{('L2.1','Printing'):6,('L2.1','Fabrication'):6}
                for (a,i),b in everything().items():
                    if a=='job_assign' and b['job_id']==j1:update('job_assign',i,{'completed':b['qty'],'closed':True})
                check(j1,'L2',6);n=get('dispatches',send(p,(j1,'L2',6),installation=True))['no'];assert int(n.split('- ')[1])==int(last.split('- ')[1])+1,(n,last);I=[b for (a,_),b in everything().items() if a=='installations' and b['job_id']==j1];assert [(b['lid'],b['qty'],b['assignee']) for b in I]==[('L2',6,'x1')],I

                # ---- what holds it: nothing is taken away, and the jobs say why
                def held(text):
                    was=everything();done=run();now=everything();ch={k for k in now if was.get(k)!=now[k]};assert text in done['result'],done
                    assert set(was)==set(now) and ch=={k for k,b in now.items() if k[0]=='jobs' and b['project_id']==p and b['status']!='Canceled'} and all(text in now[k]['edits'][-1]['what'][0] and dict(now[k],edits=0)==dict(was[k],edits=0) for k in ch),ch
                def start():   # the number goes to a new project with a little of everything
                    for i,b in sql("SELECT id,body FROM umang_documents WHERE collection_path='projects'"):
                        b=json.loads(b)
                        if b['no']==NO:older('projects',i,dict(b,no='26-27/7'+str(count[0])))
                    p=project(NO);j,(s,)=job(p,it(1,4));a=give(j,'L1.1','Printing',4,4,machine_id='',vendor_id='v1')
                    for k in STEPS[1:]:give(j,'L1.1',k,4,4)
                    check(j,'L1',4);return p,j,s,a,send(p,(j,'L1',4))
                p,j,s,a,x=start();order=lambda st,kind='job_assign',id=a,q=4:older('work_orders','w1',{'no':'WO-9','status':st,'vendor_id':'v1','lines':[{'kind':kind,'source_id':id,'quantity':q}]})
                order('Issued');held('Work Order WO-9');order('Issued','dispatches',x);held('Work Order WO-9');order('Issued',q=0);assert run()['result']=='done';sql("DELETE FROM umang_documents WHERE collection_path='work_orders'")
                p,j,s,a,x=start();order('Cancelled',id=a);assert run()['result']=='done';sql("DELETE FROM umang_documents WHERE collection_path='work_orders'")
                for path,word in (('proformas','Proforma PI-5'),('credit_notes','Credit note PI-5')):
                    p,j,s,a,x=start();doc={'no':'PI-5','project_id':p,'type':'Bill','status':'Not Sent','lines':[{'src':s,'base':10}]};older(path,'b1',doc);held(word);older(path,'b1',dict(doc,status='Canceled'));assert run()['result']=='done'
                p,j,s,a,x=start();r=credit(cmd='return',dispatch_id=x,outcome='Rework',items=[{'job_id':j,'lid':'L1','qty':1}])['id'];older('jobs','rw',{'no':'26/27 - 88','project_id':p,'customer_id':'c1','status':'Pending','items':[],'rework':{'return_id':r}});held('Free rework Job 26/27 - 88');older('jobs','rw',{'no':'26/27 - 88','project_id':p,'customer_id':'c1','status':'Canceled','items':[],'rework':{'return_id':r}});assert run()['result']=='done' and not any(k==('sales_returns',r) for k in everything())
                p,j,s,a,x=start();update('projects',p,{'order_canceled':{'date':D,'by':'x1','reason':'r'}});held('The order of this project is canceled.')
                # a step he did not name stays, and its job goes on; the number twice, or a project without a job: nothing happens
                p,j,s,a,x=start();older('job_assign','own',{'job_id':j,'lid':'L1.1','stage':'Welding','qty':4,'completed':0,'closed':False,'date':D,'log':[]});assert run()['result']=='done' and get('jobs',j)['status']=='In Progress' and [k for k,b in everything().items() if k[0]=='job_assign' and b['job_id']==j]==[('job_assign','own')]
                p,j,s,a,x=start();d=project();older('projects',d,dict(get('projects',d),no=NO));was=everything();assert run()['result']=='2 projects have this number' and everything()==was
                older('projects',d,dict(get('projects',d),no='26-27/70'));older('projects',p,dict(get('projects',p),no='26-27/71'));project(NO);was=everything();assert run()['result']=='the project has no job' and everything()==was
                print('Project reset passed: challans, quality checks and assignments of that one project go, with a backup; its jobs wait for their work again; billed, ordered and canceled ones stay; no other project is touched.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
