"""Change Assignee – Fabrication, and Installation Person & PPT (owner, 26/12/2026): who may change it, what is saved, and the installation that is given by itself after the delivery challan.
Works on an isolated SQLite store; never accesses production."""
import hashlib, json, os, shutil, socket, subprocess, tempfile, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-fab-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-26'
                put=lambda path,id,data,status=200,by=None:(by or c).call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200,by=None:(by or c).call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data'];rows=lambda path:[dict(x['data'],id=x['id']) for x in c.call('list&path='+path)['docs']]
                says=lambda r,t:t in json.dumps(r,ensure_ascii=False).replace('\\/','/')
                change=lambda by,id,status=200,**k:by.call('jobtasks',dict({'change':id},**k),expected=status)
                # ---- masters and people: a controller who may only view, one who edits everything but has no right for this, one with the tick, an Admin by role
                salt='ab'*16;pw='Pass-Word-1';put('masters/user-roles/rows','emp',{'name':'Employee'});put('masters/user-roles/rows','adm',{'name':'Admin','status':'Active'})
                P=['projects.assign-fabrication','projects.pending-fabrication','projects.fabrication-master','projects.assign-printing','projects.pending-printing','projects.add-delivery','projects.assign-installation','projects.pending-installation']
                for u,n,k in [('k1','Kiran',{'perm_add':[],'perm_edit':[]}),('e1','Esha',{'perm_add':P,'perm_edit':P}),('t1','Tara',{'perm_add':[],'perm_edit':[],'change_fabrication':True}),('a1','Arun',{'role_id':'adm','perm_add':P,'perm_edit':P}),('i1','Inder',{'perm_add':[],'perm_edit':[]}),('g1','Gone',{'perm_add':[],'perm_edit':[]})]:
                    put('masters/users/rows',u,dict({'name':n,'email':u+'@example.invalid','role_id':'x','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':P,'data_own':[]},**k))
                K,E,T,A=[Client(c.base) for _ in range(4)];[x.login(n,pw) for x,n in ((K,'Kiran'),(E,'Esha'),(T,'Tara'),(A,'Arun'))]
                for i,n in [('i1','Front Sign Board'),('i2','Standee')]:put('masters/part-names/rows',i,{'name':n,'status':'Active'})
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'})
                for i,n,s in [('h1','Team 1','Fabrication'),('h2','Team 2','Fabrication'),('m1','Printer','Printing'),('m2','Printer 2','Printing')]:put('masters/machines/rows',i,{'name':n,'job_step':s,'status':'Active'})
                for i,n in [('v1','Metal Works'),('v2','Bright Signs')]:put('masters/vendors/rows',i,{'name':n,'mobile':'9876543210','status':'Active'})
                for p,k in (('p1','k1'),('p2','z9')):put('projects',p,{'no':'26-27/'+p,'date':D,'due':'2027-01-31','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':'z8','controller':k})
                it=lambda n,qty,parts=1:{'lid':'L%d'%n,'type':'Production','src':'','item_id':'i1','qty':qty,'uom':'Nos','width':'','height':'','description':'','location':'','steps':['Printing','Fabrication'],'part_seq':parts,'parts':[{'lid':'L%d.%d'%(n,i+1),'name':'Part %d'%(i+1) if parts>1 else '','per':1,'qty':qty,'steps':['Printing','Fabrication']} for i in range(parts)]}
                for j,p in (('j1','p1'),('j2','p2')):put('jobs',j,{'date':D,'project_id':p,'customer_id':'c1','status':'In Progress','items':[it(1,10,2),it(2,4),it(3,6)]})
                asg=lambda id,j='j1',lid='L1.1',stage='Fabrication',qty=10,**k:put('job_assign',id,dict({'job_id':j,'lid':lid,'stage':stage,'qty':qty,'date':D,'target':'2027-01-08','remarks':'first','completed':0,'closed':False,'log':[],'machine_id':'h1','vendor_id':'','assignee':''},**k))
                asg('w1');asg('w2',lid='L1.2');asg('w3','j2');asg('w4',lid='L2.1',qty=4);asg('w5',lid='L3.1',qty=6);asg('q1',stage='Printing',machine_id='m1')
                who=lambda id:[get('job_assign',id).get(x) or '' for x in ('machine_id','vendor_id','assignee')];NO='can change this'

                # ---- who may change it: the Admin, the controller of this project (also with View only) and a person with the tick; nobody else, by no way
                assert says(change(E,'w1',403,machine_id='h2'),NO) and says(update('job_assign','w1',{'machine_id':'h2'},400,E),NO) and update('job_assign','w1',{'vendor_id':'v1','machine_id':''},400,E) and who('w1')==['h1','','']
                assert says(put('job_assign','x1',{'job_id':'j1','lid':'L1.1','stage':'Fabrication','qty':4,'machine_id':'h2','vendor_id':'','assignee':'','from':'w1'},400,E),NO)
                assert says(E.call('delete',{'path':'job_assign','id':'w1'},expected=400),NO);put('job_assign','w0',{'job_id':'j2','lid':'L3.1','stage':'Fabrication','qty':1,'completed':0,'closed':False,'machine_id':'h1','vendor_id':'','assignee':''});c.call('delete',{'path':'job_assign','id':'w0'})
                update('job_assign','w1',{'completed':2,'log':[{'date':D,'qty':2,'by':'e1'}]},by=E);update('job_assign','q1',{'machine_id':'m2'},by=E)   # her own work, and the other steps, as before
                asg('w6',lid='L3.1',qty=1);assert who('w6')==['h1','',''];put('job_assign','w7',{'job_id':'j2','lid':'L2.1','stage':'Fabrication','qty':4,'date':D,'completed':0,'closed':False,'machine_id':'h2','vendor_id':'','assignee':''},by=E)   # the first assignment too
                assert says(change(K,'w3',403,machine_id='h2'),NO),'the controller of another project';change(K,'w2',machine_id='h2',remarks='Team 1 is full');assert who('w2')==['h2','','']
                x=get('job_assign','w2');assert x['remarks']=='first\nReassigned: Team 1 is full' and [(r['from'],r['to'],r['remarks']) for r in x['reassigned']]==[('Team 1','Team 2','Team 1 is full')] and x['upd_by']=='k1',x
                change(T,'w3',vendor_id='v1');assert who('w3')==['','v1',''];update('job_assign','w3',{'vendor_id':'v2'},400,E);change(A,'w3',machine_id='h1');assert who('w3')==['h1','','']
                update('masters/users/rows','t1',{'change_fabrication':False});T2=Client(c.base);T2.login('Tara',pw);change(T2,'w3',403,machine_id='h2');update('masters/users/rows','t1',{'allowed_views':None,'perm_add':None,'perm_edit':None});change(T2,'w3',403,machine_id='h2')   # all screens ticked does not give it
                assert says(change(c,'q1',400,machine_id='m1'),'not there any more') and says(change(c,'w3',400,machine_id='m1'),'In House') and says(change(c,'w3',400,vendor_id='zz'),'vendor') and says(change(c,'w3',400),'Choose In House, a vendor or the Installation Person')

                # ---- part of it is made: that stays with the one who made it, the rest goes on with the other
                change(K,'w1',vendor_id='v1',remarks='Faster');x=get('job_assign','w1');n=[a for a in rows('job_assign') if a.get('from')=='w1'];assert (x['qty'],x['closed'],x['machine_id'],len(n))==(2,True,'h1',1),(x,n);n=n[0]
                assert (n['qty'],n['vendor_id'],n['machine_id'],n['completed'],n['closed'],n['target'],n['remarks'],n['stage'],n['lid'])==(8,'v1','',0,False,'2027-01-08','Faster','Fabrication','L1.1'),n;assert says(change(K,'w1',400,machine_id='h2'),'No pending quantity')

                # ---- the Installation Person & PPT alone: the work stays where it is. One for the whole item, whatever part it was chosen at
                inst=lambda j='j1':{k:(v['assignee'],v['vendor_id']) for k,v in (get('jobs',j).get('installer') or {}).items()}
                change(K,'w2',inst='u:i1');assert inst()=={'L1':('i1','')} and who('w2')==['h2','',''] and get('jobs','j1')['installer']['L1']['by']=='k1'
                assert says(change(K,'w2',400,inst='u:i1'),'Choose In House');change(K,'w2',inst='v:v2',machine_id='h1');assert inst()=={'L1':('','v2')} and who('w2')==['h1','','']
                assert says(change(E,'w2',403,inst='u:e1'),NO) and says(change(K,'w2',400,inst='u:none'),'user or vendor') and says(change(K,'w2',400,inst='x'),'user or vendor')
                change(K,'w2',inst='');assert inst()=={} and 'installer' not in get('jobs','j1');change(K,'w2',inst='u:i1');change(K,'w4',inst='v:v1')
                # nobody writes it in the job by hand, and an edited job keeps it
                update('jobs','j1',{'installer':{'L3':{'assignee':'e1','vendor_id':''}},'remarks':'x'});J=get('jobs','j1');put('jobs','j1',{k:v for k,v in J.items() if k!='installer'});assert inst()=={'L1':('i1',''),'L2':('','v1')}

                # ---- the challan gives the installation to them by itself; what has nobody, needs none, or whose person has left waits in Assign Installation
                change(K,'w5',inst='u:g1');update('masters/users/rows','g1',{'status':'Inactive'});assert says(change(K,'w4',400,inst='u:g1'),'user or vendor')
                line=lambda l,q,**k:dict({'job_id':'j1','lid':l,'qty':q},**k);ch=lambda id,items,by=None,**k:put('dispatches',id,dict({'project_id':'p1','customer_id':'c1','date':D,'installation':True,'mode_type':'In House','items':items},**k),by=by)
                ch('x1',[line('L1',3),line('L1',2),line('L2',1),line('L3',2)],by=E);I=[a for a in rows('installations') if a['dispatch_id']=='x1'];assert sorted((a['lid'],a['qty'],a['assignee'],a['vendor_id']) for a in I)==[('L1',5,'i1',''),('L2',1,'','v1')],I
                a=[x for x in I if x['lid']=='L1'][0];assert (a['project_id'],a['customer_id'],a['date'],a['target'],a['done'],a['closed'],a['log'],a['rec_by'])==('p1','c1',D,'2027-01-31',0,False,[],'e1'),a
                assert says(put('installations','more',{'dispatch_id':'x1','job_id':'j1','lid':'L1','project_id':'p1','qty':1,'done':0,'closed':False,'assignee':'e1','vendor_id':''},400),'is on the challan') ;put('installations','rest',{'dispatch_id':'x1','job_id':'j1','lid':'L3','project_id':'p1','qty':2,'done':0,'closed':False,'assignee':'e1','vendor_id':''},by=E)
                ch('x2',[line('L1',1,install=False),line('L2',1)]);ch('x3',[line('L1',1)],installation=False);ch('x4',[line('L1',1)],date='2027-02-05');L=[(a['dispatch_id'],a['lid'],a['date'],a['target']) for a in rows('installations') if a['dispatch_id'] in('x2','x3','x4')]
                assert sorted(L)==[('x2','L2',D,'2027-01-31'),('x4','L1','2027-02-05','2027-02-05')],L
                update('dispatches','x1',{'remarks':'late'});assert len([a for a in rows('installations') if a['dispatch_id']=='x1'])==3   # a challan that is changed gives nothing again
                # the person gets the work, sees it and can be changed there as before
                U=Client(c.base);update('masters/users/rows','i1',{'data_own':['projects'],'perm_edit':['projects.pending-installation']});U.login('Inder',pw);seen=U.call('list&path=installations')['docs'];assert [x['id'] for x in seen if not x['data'].get('_p')]==[a['id'] for a in rows('installations') if a['assignee']=='i1'] ,seen
                update('installations',a['id'],{'done':5,'closed':True,'log':[{'date':D,'qty':5,'by':'i1','ppt':{'id':'0'*32,'name':'Site.pptx'}}]},by=U)
                print('Change Assignee – Fabrication passed: who may change it, the rest of a part-made work, the Installation Person & PPT alone or with it, and the installation after the challan.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
