"""Change Assignee in Bulk (owner, 28/12/2026), the server: the ticked rows of a Pending list go to one machine, team or vendor in one save. Who may, what is saved for each row,
what stays (work on a Work Order, work that the chosen one has already, work finished meanwhile), the Installation Person & PPT of many items, and all or nothing.
Works on an isolated SQLite store; never accesses production."""
import hashlib, json, os, shutil, socket, subprocess, tempfile, time, uuid
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-bulk-') as tmp:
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
                put=lambda path,id,data,status=200,by=None:(by or c).call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200,by=None:(by or c).call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data'];rows=lambda path:[dict(x['data'],id=x['id']) for x in c.call('list&path='+path)['docs']]
                says=lambda r,t:t in json.dumps(r,ensure_ascii=False).replace('\\/','/')
                bulk=lambda by,ids,stage='Printing',status=200,**k:by.call('jobtasks',dict({'change_many':ids,'stage':stage},**k),expected=status)
                order=lambda cmd,**k:c.call('workorder',dict({'command':cmd,'vendor_id':'v1','firm_id':'f1','date':D,'advance_ok':True,'request_id':uuid.uuid4().hex},**k))
                # ---- people: Esha edits everything in Projects; Omar too, but only his own part; Kiran is the controller of p1 and may only view; Tara has the tick for Fabrication; Vera may only view; Arun is an Admin
                salt='ab'*16;pw='Pass-Word-1';put('masters/user-roles/rows','emp',{'name':'Employee'});put('masters/user-roles/rows','adm',{'name':'Admin','status':'Active'})
                P=['projects.pending-printing','projects.pending-laser','projects.pending-fabrication','projects.pending-cutting']
                for u,n,k in [('e1','Esha',{'perm_edit':P}),('o1','Omar',{'perm_edit':P,'data_own':['projects']}),('k1','Kiran',{}),('t1','Tara',{'change_fabrication':True}),('w1','Vera',{}),('a1','Arun',{'role_id':'adm','perm_edit':P}),('i1','Inder',{}),('g1','Gone',{'status':'Inactive'})]:
                    put('masters/users/rows',u,dict({'name':n,'email':u+'@example.invalid','role_id':'x','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':P,'perm_add':[],'perm_edit':[],'data_own':[]},**k))
                E,O,K,T,V,A=[Client(c.base) for _ in range(6)];[x.login(n,pw) for x,n in ((E,'Esha'),(O,'Omar'),(K,'Kiran'),(T,'Tara'),(V,'Vera'),(A,'Arun'))]
                put('masters/part-names/rows','i1',{'name':'Front Sign Board','status':'Active'});put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC','status':'Active'})
                for i,n,s,k in [('m1','Printer A','Printing',{}),('m2','Printer B','Printing',{}),('m9','Old Printer','Printing',{'status':'Inactive'}),('l1','Laser 1','Laser',{}),('l2','Laser 2','Laser',{}),('h1','Team 1','Fabrication',{}),('h2','Team 2','Fabrication',{})]:put('masters/machines/rows',i,dict({'name':n,'job_step':s,'status':'Active'},**k))
                for i,n,s in [('v1','Metal Works','Active'),('v2','Bright Signs','Active'),('v9','Closed Shop','Inactive')]:put('masters/vendors/rows',i,{'name':n,'mobile':'9876543210','status':s})
                for p,o,k in (('p1','z8','k1'),('p2','z8','z9'),('p3','o1','z9')):put('projects',p,{'no':'26-27/'+p,'date':D,'due':'2027-01-31','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':o,'controller':k})
                S=['Printing','Laser','Fabrication'];it=lambda n,qty,parts=1,**k:dict({'lid':'L%d'%n,'type':'Production','src':'','item_id':'i1','qty':qty,'uom':'Nos','width':'','height':'','description':'','location':'','steps':S,'part_seq':parts,'parts':[{'lid':'L%d.%d'%(n,i+1),'name':'Part %d'%(i+1) if parts>1 else '','per':1,'qty':qty,'steps':S} for i in range(parts)]},**k)
                for j,p in (('j1','p1'),('j2','p2'),('j3','p3')):put('jobs',j,{'date':D,'project_id':p,'customer_id':'c1','status':'In Progress','items':[it(1,10,2),it(2,4),it(3,6)]})
                asg=lambda id,j='j1',lid='L1.1',stage='Printing',qty=10,**k:put('job_assign',id,dict({'job_id':j,'lid':lid,'stage':stage,'qty':qty,'date':D,'target':'2027-01-08','remarks':'first','completed':0,'closed':False,'log':[],'machine_id':'m1','vendor_id':'','assignee':''},**k))
                who=lambda id:tuple(get('job_assign',id).get(x) or '' for x in ('machine_id','vendor_id','assignee'));answer=lambda r:(r['moved'],r['inst'],r['same'],r['gone'],[(h['id'],h['wo'][:2]) for h in r['held']])
                asg('a1');asg('a2','j2');asg('a3',lid='L2.1',qty=4,completed=1,log=[{'date':D,'qty':1,'by':'e1'}]);asg('a4','j3','L3.1',qty=6,machine_id='m2');asg('a5','j2','L2.1',qty=4,machine_id='',vendor_id='v1');asg('b1',stage='Laser',machine_id='l1')

                # ---- Printing: one save for rows of different projects. Nothing made: the row moves. One of four made: it stays, three go on. One has the machine already, one was finished meanwhile, one is gone
                asg('a6','j2','L3.1',qty=6,completed=6,closed=True);r=bulk(E,['a1','a2','a3','a4','a5','a6','nobody','a1'],machine_id='m2',remarks='Printer A is down');assert answer(r)==(4,0,1,2,[]),r
                assert [who(x) for x in ('a1','a2','a4','a5','a6')]==[('m2','','')]*4+[('m1','','')],[who(x) for x in ('a1','a2','a4','a5','a6')]
                x=get('job_assign','a1');assert x['remarks']=='first\nReassigned: Printer A is down' and [(h['from'],h['to'],h['remarks']) for h in x['reassigned']]==[('Printer A','Printer B','Printer A is down')] and (x['qty'],x['target'],x['upd_by'],x['closed'])==(10,'2027-01-08','e1',False),x
                assert get('job_assign','a5')['reassigned'][0]['from']=='Metal Works' and 'reassigned' not in get('job_assign','a4') and 'reassigned' not in get('job_assign','a6')
                x=get('job_assign','a3');n=[a for a in rows('job_assign') if a.get('from')=='a3'];assert (x['qty'],x['completed'],x['closed'],x['machine_id'],len(n))==(1,1,True,'m1',1),(x,n);n=n[0]
                assert (n['job_id'],n['lid'],n['stage'],n['qty'],n['machine_id'],n['vendor_id'],n['completed'],n['closed'],n['target'],n['remarks'],n['rec_by'])==('j1','L2.1','Printing',3,'m2','',0,False,'2027-01-08','Printer A is down','e1'),n
                assert who('b1')==('l1','',''),'the other steps stay';assert answer(bulk(E,['b1'],'Laser',machine_id='l2'))==(1,0,0,0,[]) and who('b1')==('l2','','')
                assert get('jobs','j1')['status']=='In Progress'

                # ---- who may. Esha: only a machine; Omar: only his own part; view only: nothing; Kiran: Fabrication of p1; Tara: every Fabrication. One row that is not allowed: nothing at all is saved
                assert says(bulk(E,['a1','a2'],status=400,vendor_id='v2'),'in house only') and who('a1')==('m2','','');assert says(bulk(V,['a1'],status=403,machine_id='m1'),'only view') and says(bulk(K,['a1'],status=403,machine_id='m1'),'only view') and says(bulk(T,['a1'],status=403,machine_id='m1'),'only view')
                assert says(bulk(O,['a4','a1'],status=403,machine_id='m1'),'not in your part') and who('a4')==('m2','','');assert answer(bulk(O,['a4'],vendor_id='v2'))==(1,0,0,0,[]) and who('a4')==('','v2','')   # his own project: a vendor too
                asg('a7','j1','L3.1',qty=6);update('projects','p3',{'controller':'e1'});assert says(bulk(E,['a4','a7'],status=400,vendor_id='v1'),'in house only') and who('a4')==('','v2','') and who('a7')==('m1','','');assert answer(bulk(E,['a4'],vendor_id='v1'))==(1,0,0,0,[])
                F=lambda id,j='j1',lid='L1.1',**k:asg(id,j,lid,'Fabrication',**dict({'machine_id':'h1'},**k));F('f1');F('f2',lid='L1.2');F('f3','j2');F('f4',lid='L2.1',qty=4,completed=1);NO='can change this'
                assert says(bulk(E,['f1'],'Fabrication',403,machine_id='h2'),NO) and says(bulk(K,['f1','f3'],'Fabrication',403,machine_id='h2'),NO) and who('f1')==('h1','','') and says(bulk(E,['f1'],'Fabrication',403,inst='u:i1'),NO)
                assert answer(bulk(K,['f1','f2'],'Fabrication',vendor_id='v2'))==(2,0,0,0,[]) and who('f2')==('','v2','');assert answer(bulk(T,['f1','f3','f4'],'Fabrication',machine_id='h2'))==(3,0,0,0,[]) and [who(x) for x in ('f1','f3','f4')]==[('h2','','')]*2+[('h1','','')];assert answer(bulk(A,['f1','a1'][:1],'Fabrication',machine_id='h1'))==(1,0,0,0,[])
                # ---- what is not a proper choice is refused
                for r,t in [(bulk(c,[],status=400,machine_id='m1'),'Tick between 1 and 1000'),(bulk(c,['x%d'%i for i in range(1001)],status=400,machine_id='m1'),'Tick between 1 and 1000'),(bulk(c,['a1'],status=400),'Choose a machine or a vendor'),(bulk(c,['a1'],status=400,inst='u:i1'),'Choose a machine or a vendor'),(bulk(c,['f1'],'Fabrication',400),'Choose In House, a vendor or the Installation Person'),
                    (bulk(c,['a1'],status=400,machine_id='l1'),'machine of this step'),(bulk(c,['a1'],status=400,machine_id='m9'),'machine of this step'),(bulk(c,['a1'],status=400,vendor_id='v9'),'vendor from the list'),(bulk(c,['a1'],status=400,vendor_id='zz'),'vendor from the list'),(bulk(c,['f1'],'Fabrication',400,machine_id='m1'),'In House from the list'),
                    (bulk(c,['a1'],'Assembly',400,machine_id='m1'),'Choose a step'),(bulk(c,['a1','b1'],status=400,machine_id='m1'),'This list has changed'),(bulk(c,['a6','nobody'],status=400,machine_id='m2'),'finished or not there any more'),(bulk(c,['a1'],status=400,machine_id='m2'),'already with the one you chose')]:assert says(r,t),(t,r)
                assert who('a1')==('m2','','') and who('f1')==('h1','','')

                # ---- the Installation Person & PPT of many items at once: one for each item, whatever parts are ticked; with a change or alone; blank keeps what is there
                inst=lambda j='j1':{k:(v['assignee'],v['vendor_id'],v['by']) for k,v in (get('jobs',j).get('installer') or {}).items()}
                rest=[a['id'] for a in rows('job_assign') if a.get('from')=='f4'][0];assert answer(bulk(K,['f1','f2',rest],'Fabrication',inst='u:i1'))==(0,2,0,0,[]) and inst()=={'L1':('i1','','k1'),'L2':('i1','','k1')} and (who('f1'),who('f2'),who(rest))==(('h1','',''),('','v2',''),('h2','',''))
                assert says(bulk(K,['f1',rest],'Fabrication',400,inst='u:i1'),'already with the one you chose');assert answer(bulk(c,['f1','f2','f3'],'Fabrication',inst='v:v1',machine_id='h2'))==(2,2,1,0,[]) and inst()=={'L1':('','v1',inst()['L1'][2]),'L2':('i1','','k1')} and inst('j2')['L1'][:2]==('','v1')
                assert answer(bulk(c,['f1'],'Fabrication',machine_id='h1'))==(1,0,0,0,[]) and inst()['L1'][:2]==('','v1');assert says(bulk(c,['f1'],'Fabrication',400,inst='u:g1',machine_id='h2'),'user or vendor') and who('f1')==('h1','','')

                # ---- a vendor's work on a Work Order stays with that vendor and is named; the rest goes. A part that is cancelled there can go; so can all of it when the Work Order is cancelled
                F('g1','j1','L3.1',qty=6,machine_id='',vendor_id='v1');F('g2','j2','L2.1',qty=4,machine_id='',vendor_id='v1');F('g3','j2','L3.1',qty=6);F('g4','j1','L2.1',qty=4,machine_id='',vendor_id='v1')
                w=order('save_order',lines=[dict(kind='job_assign',source_id=i,rate='100',gst_pct='0') for i in ('g1','g4')],status='Issued',tax_mode='None',round_off='0')['id']
                r=bulk(c,['g1','g2','g3'],'Fabrication',vendor_id='v2',inst='u:i1');assert answer(r)==(2,3,0,0,[('g1','WO')]) and [who(x) for x in ('g1','g2','g3')]==[('','v1','')]+[('','v2','')]*2 and inst()['L3'][:2]==('i1',''),r
                assert says(bulk(c,['g1'],'Fabrication',400,machine_id='h1'),'on a Work Order, so it stays with its vendor') and who('g1')==('','v1','')
                assert says(bulk(c,['g1','g4'],'Fabrication',400,machine_id='h1'),'on a Work Order')
                order('cancel_qty',id=w,reason='Too slow',lines=[{'key':'job_assign:g1:v1','qty':'2'},{'key':'job_assign:g4:v1','qty':'4'}]);cut=[a for a in rows('job_assign') if a.get('from')=='g1'];assert [(a['qty'],a['vendor_id']) for a in cut]==[(2,'v1')],cut
                r=bulk(c,['g1','g4',cut[0]['id']],'Fabrication',machine_id='h1');assert answer(r)==(2,0,0,0,[('g1','WO')]) and who(cut[0]['id'])==who('g4')==('h1','','') and get('job_assign','g1')['qty']==4,r
                order('cancel_order',id=w,reason='Not needed');assert answer(bulk(c,['g1'],'Fabrication',machine_id='h1'))==(1,0,0,0,[]) and who('g1')==('h1','','')
                # a canceled job or item has nothing pending
                put('jobs','j4',{'date':D,'project_id':'p1','customer_id':'c1','status':'In Progress','items':[it(1,5,cancel=True),it(2,5)]});asg('c1','j4','L1.1',qty=5);asg('c2','j4','L2.1',qty=5);assert answer(bulk(c,['c1','c2'],machine_id='m2'))==(1,0,0,1,[]);update('jobs','j4',{'status':'Canceled'});assert says(bulk(c,['c2'],status=400,machine_id='m1'),'finished or not there')

                # ---- no quantity is lost or made, however often the work moves
                tot=lambda:{k:round(sum((a['completed'] if a['closed'] else a['qty']) for a in rows('job_assign') if (a['job_id'],a['lid'],a['stage'])==k),3) for k in {(a['job_id'],a['lid'],a['stage']) for a in rows('job_assign')}}
                was=tot();ids=[a['id'] for a in rows('job_assign') if a['stage']=='Printing' and not a['closed']];update('job_assign','a1',{'completed':2.5});bulk(c,ids,machine_id='m1');bulk(c,[a['id'] for a in rows('job_assign') if a['stage']=='Printing'],vendor_id='v2');assert tot()==was,(was,tot())
                # ---- many rows in one save
                many=['z%d'%i for i in range(300)];put('jobs','j9',{'date':D,'project_id':'p1','customer_id':'c1','status':'In Progress','items':[it(i+1,5) for i in range(300)]})
                for i,x in enumerate(many):asg(x,'j9','L%d.1'%(i+1),qty=5,completed=i%2)
                t=time.time();r=bulk(c,many,machine_id='m2');t=time.time()-t;assert answer(r)==(300,0,0,0,[]) and t<15,(r,t);assert len([a for a in rows('job_assign') if a['job_id']=='j9' and a['machine_id']=='m2' and not a['closed']])==300
                print('Change Assignee in Bulk passed: who may, each row as with its own button, what stays on a Work Order, the Installation Person & PPT of many items, all or nothing; 300 rows in %.1f s.'%t)
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
