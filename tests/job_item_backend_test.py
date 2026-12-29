"""Item Name and Part of a job made from designs, changed after the job is made (owner, 29/12/2026: 3mm becomes 5mm): only an Admin and the Designer of the job, only while nothing is completed
in the ticked steps, never without a reason; the record of changes, the Work Order, the rate, and what the Designer is sent. Works on an isolated SQLite store; never accesses production."""
import hashlib, json, os, shutil, socket, sqlite3, subprocess, tempfile, time, uuid
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-job-item-') as tmp:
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
                base=f'http://127.0.0.1:{port}/api/index.php';c=Client(base);c.login();D='2026-12-29'
                put=lambda path,id,data,status=200,who=c:who.call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200,who=c:who.call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data']
                says=lambda r,t:t in json.dumps(r,ensure_ascii=False).replace('\\/','/')
                for i,n,o in [('i1','Sunboard 3mm',{}),('i2','Sunboard 5mm',{}),('i3','Backlit Flex',{}),('i4','Old Board',{'status':'Inactive'}),('ch','Transport',{'category':'Charge'})]:put('masters/part-names/rows',i,dict({'name':n,'status':'Active'},**o))
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'});put('masters/vendors/rows','v1',{'name':'Print House','mobile':'9876543210','status':'Active'});put('masters/machines/rows','m1',{'name':'Printer A','job_step':'Printing','status':'Active'})
                put('masters/user-roles/rows','emp',{'name':'Employee','status':'Active'});put('masters/user-roles/rows','adm',{'name':'Admin','status':'Active'});put('masters/designation/rows','ds',{'name':'Designer','status':'Active'})
                pw='Employee-test-1';salt='c'*32;hsh=hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex();EVERY=['leads','recce','installation','design','quotations','projects','invoices','complaints','outsource']
                def person(id,name,views,edit,role='emp',**k):
                    put('masters/users/rows',id,dict({'name':name,'email':id+'@x.in','role_id':role,'designation_id':'ds','status':'Active','pw_hash':hsh,'pw_salt':salt,'allowed_views':views,'perm_add':[],'perm_edit':edit,'data_own':EVERY},**k));x=Client(base);x.login(name,pw);return x
                DV=['design.master','design.in-progress'];dia=person('u7','Dia',DV,['design.master']);ravi=person('u8','Ravi',DV,['design.master']);vera=person('u9','Vera',DV,[]);esha=person('e1','Esha',['projects.jobs-in-progress','projects.add-job'],['projects.jobs-in-progress','projects.add-job'],data_own=[]);anil=person('a1','Anil',None,None,'adm',data_own=[])
                old=person('u6','Olga',DV,[]);update('masters/users/rows','u6',{'perm_add':None,'perm_edit':None})   # a user saved before the rights table: may save where they can look
                put('quotations','q1',{'no':'UC/1','mode':'app','status':'Approved','approved_once':True,'customer_id':'c1','firm_id':'f1','project_id':'p1','items':[{'lk':'0','item_id':'i1','make':'Production','qty':'20','uom':'Foot','width':'2','height':'1.5','rate':'100','gst_pct':'18','base':6000,'gst':1080,'amount':7080}]})
                put('projects','p1',{'no':'26-27/1','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q1','owner':'x'})
                row=lambda **k:dict(dict(item_id='i1',description='Rate board',location='Counter',width=2,height=1.5,uom='Foot',qty=20),**k);n=[0]
                def design(id,rows,who='u7',p='p1'):
                    put('designs',id,{'no':'DSN-'+id,'project_id':p,'customer_id':'c1','designer':who,'due':'2027-01-10','approval_required':True,'lines':rows});ks=[str(i+1) for i in range(len(rows))]
                    for s in ('completed','approved'):n[0]+=1;put('design_updates','s%d'%n[0],{'design_id':id,'step':s,'lines':ks,'by':who})
                part=lambda lid,q,*s,**k:dict({'lid':lid,'name':'','per':1,'qty':q,'steps':list(s) or ['Printing']},**k)
                def it(k,src,q=20,parts=None,item='i1',**o):
                    ps=parts or [part('L%d.1'%k,q,'Printing','Cutting')];return dict({'lid':'L%d'%k,'type':'Production','src':src,'item_id':item,'qty':q,'uom':'Foot','width':'2','height':'1.5','parts':ps,'part_seq':len(ps),'steps':sorted({s for p in ps for s in p['steps']})},**o)
                job=lambda id,items,p='p1':put('jobs',id,{'date':D,'project_id':p,'customer_id':'c1','status':'Pending','items':items})
                def give(id,j,lid,q,stage='Printing',done=0,**k):put('job_assign',id,dict({'job_id':j,'lid':lid,'stage':stage,'qty':q,'completed':done,'closed':done>=q,'machine_id':'m1','vendor_id':'','assignee':'','date':D,'target':'2027-01-05','log':[]},**k))
                WHY='Client called, he wants 5mm';S1='D:d1:1';S2='D:d1:2'
                def item(who,j,items,status=200,why=WHY,was=None,parts=(),**k):   # what the form sends
                    return update('jobs',j,dict({'items':items,'change':{'reason':why,'items':was if was is not None else {S1:'i1'},'parts':list(parts)}},**k),status,who)
                last=lambda j:get('jobs',j)['edits'][-1]

                # ---- 3mm becomes 5mm. The design and the quotation keep 3mm. Without the reason, or without saying that it was changed, nothing happens
                design('d1',[row(),row(item_id='i3',description='Front board',location='Gate',width=10,height=3,qty=10)]);two=it(2,S2,10,item='i3',width='10',height='3');job('j1',[it(1,S1,item='i2',change=1),two]);j=get('jobs','j1');assert [x['item_id'] for x in j['items']]==['i1','i3'] and j['designer']=='u7' and 'change' not in j,j   # a new job: what the design says
                update('jobs','j1',{'items':[it(1,S1,item='i2'),two]});assert get('jobs','j1')['items'][0]['item_id']=='i1' and not get('jobs','j1').get('edits')   # sent without a word about it, as from a page that was open before: it stays
                for bad,t in [(dict(why=''),'Sunboard 3mm: enter the Reason for Change.'),(dict(why=' \n '),'enter the Reason'),(dict(why=['x']),'enter the Reason'),(dict(was={S1:'i3'}),'changed a moment ago')]:assert says(item(c,'j1',[it(1,S1,item='i2'),two],400,**bad),t),(bad,t)
                for bad in ('i4','ch','nothing',''):assert says(item(c,'j1',[it(1,S1,item=bad),two],400),'choose the new Item Name from the list'),bad
                item(c,'j1',[it(1,S1,item='i2'),two],why='  Client called,\n he wants   5mm ');j=get('jobs','j1');assert [x['item_id'] for x in j['items']]==['i2','i3'] and 'change' not in j and get('designs','d1')['lines'][0]['item_id']=='i1' and get('quotations','q1')['items'][0]['item_id']=='i1',j
                assert last('j1')['what']==['Sunboard 3mm: Item Sunboard 3mm to Sunboard 5mm','Reason: '+WHY],last('j1');assert (j['items'][0]['description'],j['items'][0]['location'],j['items'][0]['width'])==('Rate board','Counter','2')
                # a form that was open meanwhile does not turn it back, and can still change the size; back to 3mm needs a reason too
                update('jobs','j1',{'items':[it(1,S1,item='i1',width='3'),two]});j=get('jobs','j1');assert (j['items'][0]['item_id'],j['items'][0]['width'])==('i2','3') and last('j1')['what']==['Sunboard 5mm: Size 2 x 1.5 to 3 x 1.5'],last('j1')
                assert says(item(c,'j1',[it(1,S1,item='i1'),two],400,was={S1:'i2'},why=''),'Sunboard 5mm: enter the Reason');item(c,'j1',[it(1,S1,item='i1',width='3'),two],was={S1:'i2'},why='x'*700);assert last('j1')['what'][-1]=='Reason: '+'x'*500 and get('jobs','j1')['items'][0]['item_id']=='i1'
                update('jobs','j1',{'items':[it(1,S1),two]})

                # ---- who may: Admin and the Designer of this job. The Designer needs no screen of Projects, only the right to save in Design
                for who,st,t in [(ravi,403,''),(vera,403,'')]:item(who,'j1',[it(1,S1,item='i2'),two],st)
                assert says(item(esha,'j1',[it(1,S1,item='i2'),two],400),'only the Designer of this job or an Admin can change Item Name and Part');item(esha,'j1',[it(1,S1,item='i2',width='4'),two],was={},why='');j=get('jobs','j1');assert (j['items'][0]['item_id'],j['items'][0]['width'])==('i1','4')   # size as before
                item(dia,'j1',[it(1,S1,item='i2'),two]);assert get('jobs','j1')['items'][0]['item_id']=='i2' and last('j1')['by']=='u7';item(anil,'j1',[it(1,S1,item='i1'),two],was={S1:'i2'},why='Back');assert last('j1')['by']=='a1'
                # nothing else on the job for that Designer: no other project or date, no cancel, no delete; the status that the app works out after a save passes
                for bad in (dict(project_id='p2'),dict(status='Canceled'),dict(date='2026-01-01'),dict(design_lines=[]),dict(remarks='x'),dict(edits=[])):update('jobs','j1',dict({'items':[it(1,S1,item='i2'),two],'change':{'reason':WHY,'items':{S1:'i1'}}},**bad),403,dia)
                dia.call('delete',{'path':'jobs','id':'j1'},expected=403);put('jobs','j1',get('jobs','j1'),403,dia);update('jobs','j1',{'status':'Pending'},who=dia);update('jobs','j1',{'date':D,'designer':'u7','items':[it(1,S1),two],'lid_seq':2},who=dia);assert get('jobs','j1')['status']=='Pending'
                # the designer of the job comes from the design: nobody makes himself the Designer. The design given to another designer: that one may now, the first not any more
                update('jobs','j1',{'designer':'e1','items':[it(1,S1,width='5'),two]},who=esha);assert get('jobs','j1')['designer']=='u7';update('jobs','j1',{'designer':'e1'},who=esha);assert get('jobs','j1')['designer']=='u7'
                update('designs','d1',{'designer':'u8'});item(dia,'j1',[it(1,S1,item='i2'),two],403);item(ravi,'j1',[it(1,S1,item='i2'),two]);item(ravi,'j1',[it(1,S1),two],was={S1:'i2'},why='Back');update('designs','d1',{'designer':'u7'})
                put('designs','dv',dict(get('designs','d1'),no='DSN-dv',lines=[row()],designer='u9'));[put('design_updates','sv'+s,{'design_id':'dv','step':s,'lines':['1'],'by':'u9'}) for s in ('completed','approved')];job('jv',[it(1,'D:dv:1')]);item(vera,'jv',[it(1,'D:dv:1',item='i2')],403,was={'D:dv:1':'i1'})   # the Designer, but with View only
                design('do',[row()],'u6');job('jo',[it(1,'D:do:1')]);old=Client(base);old.login('Olga',pw);item(old,'jo',[it(1,'D:do:1',item='i2')],was={'D:do:1':'i1'});assert get('jobs','jo')['items'][0]['item_id']=='i2'
                # what the Designer is sent: their own jobs with the work on them, not those of others; no Work Orders and no rates
                give('g0','j1','L1.1',20);give('g9','jv','L1.1',20);B=lambda w,*p:{x['id']:x['data'] for x in w.call('batch&paths='+','.join(p)+'&vers='+','*(len(p)-1))['lists'].get(p[0],[])}
                assert set(B(dia,'jobs'))=={'j1'} and B(dia,'jobs')['j1']['_p']==2 and set(B(dia,'job_assign'))=={'g0'} and set(B(ravi,'jobs'))==set() and B(dia,'work_orders')=={} and B(dia,'project_rates')=={},(B(dia,'jobs').keys(),B(dia,'job_assign').keys(),B(ravi,'jobs').keys())

                # ---- work that is only given holds nothing: the assignment stays, the Work Order keeps the old name, is named in the record, and takes the new one when it is revised
                design('d2',[row()]);A1='D:d2:1';job('j2',[it(1,A1)]);give('g2','j2','L1.1',20,machine_id='',vendor_id='v1');W=lambda **k:c.call('workorder',dict({'command':'save_order','request_id':uuid.uuid4().hex,'vendor_id':'v1','firm_id':'f1','date':D,'status':'Issued','tax_mode':'None','round_off':'0','advance_ok':True,'lines':[{'kind':'job_assign','source_id':'g2','rate':'10','basis':'sqft','gst_pct':'0'}]},**k))['id']
                w=W();no=get('work_orders',w)['no'];text=lambda:get('work_orders',w)['lines'][0]['description'];assert 'Sunboard 3mm' in text();item(dia,'j2',[it(1,A1,item='i2')],was={A1:'i1'})
                assert last('j2')['what']==['Sunboard 3mm: Item Sunboard 3mm to Sunboard 5mm','Reason: '+WHY,'Work Order '+no+' is already given and did not change: revise it.'] and 'Sunboard 3mm' in text() and get('job_assign','g2')['qty']==20,last('j2');W(id=w,release_surplus=True);assert 'Sunboard 5mm' in text(),text()
                # ---- completed: from the first piece on the Item Name stays for the Designer; an Admin changes it until a challan is made (owner, 29/12/2026). The size and the quantity do not stay
                update('job_assign','g2',{'completed':5});r=item(dia,'j2',[it(1,A1,item='i1')],400,was={A1:'i2'});assert says(r,'Sunboard 5mm: 5 completed in Printing, so its Item Name can\'t be changed.'),r;update('jobs','j2',{'items':[it(1,A1,21,item='i2',width='4')]});assert get('jobs','j2')['items'][0]['qty']==21
                assert says(item(c,'j2',[it(1,A1,21,item='i1',width='4')],400,was={A1:'i2'},why=''),'enter the Reason');item(c,'j2',[it(1,A1,21,item='i1',width='4')],was={A1:'i2'},why='Entered by mistake');assert get('jobs','j2')['items'][0]['item_id']=='i1' and get('job_assign','g2')['completed']==5;update('job_assign','g2',{'completed':0})
                # Quality Check, and a challan of this item; a challan of another item of the job holds nothing
                design('d3',[row(),row(item_id='i3')]);C1,C2='D:d3:1','D:d3:2';job('j3',[it(1,C1),it(2,C2,item='i3')]);put('qc','k3',{'job_id':'j3','lid':'L1','date':D,'passed':0,'rejected':2,'hold':0,'by':'x','log':[]});assert says(item(dia,'j3',[it(1,C1,item='i2'),it(2,C2,item='i3')],400,was={C1:'i1'}),'Quality Check has started, so its Item Name');item(c,'j3',[it(1,C1,item='i2'),it(2,C2,item='i3')],was={C1:'i1'});item(c,'j3',[it(1,C1),it(2,C2,item='i3')],was={C1:'i2'})
                put('dispatches','x3',{'no':'3','project_id':'p1','customer_id':'c1','date':D,'items':[{'job_id':'j3','lid':'L1','qty':1}]});assert says(item(c,'j3',[it(1,C1,item='i2'),it(2,C2,item='i3')],400,was={C1:'i1'}),'it is on a delivery challan, so its Item Name');item(c,'j3',[it(1,C1),it(2,C2,item='i2')],was={C2:'i3'});assert get('jobs','j3')['items'][1]['item_id']=='i2'
                assert says(item(c,'j3',[it(1,C1,parts=[part('L1.1',20,'Printing','Cutting',name='Face')]),it(2,C2,item='i2')],400,was={},parts=[C1]),'it is on a delivery challan, so this Part')

                # an Admin leaves a design out after its work is completed and checked: the work goes, and the design can be put in another job
                design('d8',[row(),row(item_id='i3')]);X1,X2='D:d8:1','D:d8:2';job('j8',[it(1,X1),it(2,X2,item='i3')]);give('g8','j8','L1.1',20);update('job_assign','g8',{'completed':20,'closed':True});put('qc','k8',{'job_id':'j8','lid':'L1','date':D,'passed':20,'hold':0,'by':'x'});U8=['L1.1|Printing','L1.1|Printing|20','L1|#qc|20']
                left=[it(2,X2,item='i3')];assert says(update('jobs','j8',{'items':left,'drop_steps':U8},400,dia),'it can\'t be removed') and says(update('jobs','j8',{'items':left},400),'Printing was assigned meanwhile');update('jobs','j8',{'items':left,'drop_steps':U8});assert get('job_assign','g8') is None and get('qc','k8') is None and [x['src'] for x in get('jobs','j8')['items']]==[X2];job('j8b',[it(1,X1)])

                # ---- Part: name, pieces, another part, a part taken out. Each needs the reason, and stays when something of that part is completed
                design('d4',[row()]);P='D:d4:1';face=lambda name='Face',**k:part('L1.1',20,'Printing',name=name,**k);back=lambda name='Back',**k:part('L1.2',20,'Laser',name=name,**k);J=lambda *ps:[it(1,P,parts=list(ps))];job('j4',J(face(),back()));pt=lambda ps,status=200,who=dia,why=WHY,named=(P,),**k:item(who,'j4',J(*ps),status,why,{},named,**k);names=lambda:[(p['name'],p.get('pcs',1)) for p in get('jobs','j4')['items'][0]['parts']]
                assert says(pt([face('Front'),back()],400,named=()),'open the job again. A change of Part needs its Reason') and says(pt([face('Front'),back()],400,why=''),'enter the Reason') and says(pt([face('Front'),back()],400,esha),'only the Designer of this job or an Admin')
                for ps in ([face()],[face(),back(),part('L1.3',20,name='Lamp')],[face(pcs=2),back()]):assert says(pt(ps,400,esha),'only the Designer')
                pt([face('Front'),back()]);assert names()==[('Front',1),('Back',1)] and last('j4')['what'][-1]=='Reason: '+WHY and 'Face: Printing; Back: Laser to Front: Printing; Back: Laser' in last('j4')['what'][0],last('j4')
                pt([face('FRONT'),back()],why='',named=());pt([face('Front',width='9',height='9',unit='Inch',note='Gold'),back()],why='',named=(),who=esha);pt([face('Front'),part('L1.2',20,'Laser','Cutting',name='Back')],why='',named=(),who=esha)   # letters, size, detail and steps are not the Part: no reason, and as before for others
                give('h1','j4','L1.1',20);give('h2','j4','L1.2',20,'Laser');pt([face('Front',pcs=3),back('Rear')]);assert names()==[('Front',3),('Rear',1)],names()   # given, nothing completed
                update('job_assign','h1',{'completed':4});assert says(pt([face('Face',pcs=3),back('Rear')],400),'4 completed in Printing, so this Part can') and says(pt([face('Front',pcs=2),back('Rear')],400),'so this Part can') and says(pt([back('Rear')],400),'so this Part can');pt([face('Face',pcs=2),back('Rear')],who=c);pt([face('Front',pcs=3),back('Rear')],who=c);assert says(pt([back('Rear')],400,c),'Printing was assigned meanwhile') and says(pt([back('Rear')],400,c,drop_steps=['L1.1|Printing']),'work was entered in Printing meanwhile');pt([face('Front',pcs=3),back('Back')]);assert names()==[('Front',3),('Back',1)]   # the other one is still open
                # a part goes with what is given for it: the form asks first; not when it is on a Work Order
                r=pt([face('Front',pcs=3)],400);assert says(r,'Laser was assigned meanwhile'),r;assert get('job_assign','h2')
                update('job_assign','h2',{'vendor_id':'v1','machine_id':''});w4=W(lines=[{'kind':'job_assign','source_id':'h2','rate':'10','basis':'piece','gst_pct':'0'}]);r=pt([face('Front',pcs=3)],400,drop_steps=['L1.2|Laser']);assert says(r,'Laser is on Work Order'),r;update('job_assign','h1',{'completed':0});pt([face('Face',pcs=3),back('Back')]);assert last('j4')['what'][-1]=='Reason: '+WHY,last('j4');pt([face('Front',pcs=3),back('Back')]);update('job_assign','h1',{'completed':4});pt([face('Front',pcs=3),back('Rear')]);assert last('j4')['what'][-1].startswith('Work Order '+get('work_orders',w4)['no']),last('j4')
                c.call('workorder',{'command':'cancel_order','vendor_id':'v1','firm_id':'f1','date':D,'id':w4,'reason':'wrong','request_id':uuid.uuid4().hex});pt([face('Front',pcs=3)],drop_steps=['L1.2|Laser']);assert names()==[('Front',3)] and get('job_assign','h2') is None and any('Laser taken off, it was assigned to Print House (20)' in x for x in last('j4')['what']) and get('job_assign','h1')['completed']==4,last('j4')
                # the Designer may also take off a step that is given, as an Admin; another employee not
                design('d5',[row()]);E1='D:d5:1';job('j5',[it(1,E1)]);give('h5','j5','L1.1',20,'Cutting');off=[it(1,E1,parts=[part('L1.1',20,'Printing')])];assert says(update('jobs','j5',{'items':off,'drop_steps':['L1.1|Cutting']},400,esha),'only an Admin can change its steps');update('jobs','j5',{'items':off,'drop_steps':['L1.1|Cutting']},who=dia);assert get('job_assign','h5') is None and get('jobs','j5')['items'][0]['steps']==['Printing']
                # an older job whose item has no parts: nothing is taken for a change of Part
                db=sqlite3.connect(next(root.rglob('*.sqlite'),None) or next(p for p in root.rglob('*') if p.is_file() and p.read_bytes()[:6]==b'SQLite'));raw=lambda path,id,f:(lambda b:(f(b),db.execute('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?',(json.dumps(b),path,id)),db.commit()))(json.loads(db.execute('SELECT body FROM umang_documents WHERE collection_path=? AND id=?',(path,id)).fetchone()[0]))
                raw('jobs','j5',lambda b:b['items'][0].pop('parts'));update('jobs','j5',{'items':[it(1,E1,parts=[part('L1.1',20,'Printing')],width='6')]},who=esha);assert get('jobs','j5')['items'][0]['width']=='6'
                # a completed job: only an Admin, and there the pieces are made; a canceled one: nobody
                raw('jobs','j5',lambda b:b.update(status='Completed'));assert says(item(dia,'j5',[it(1,E1,item='i2',parts=[part('L1.1',20,'Printing')])],400,was={E1:'i1'}),'Only an Admin can change a completed job');raw('jobs','j5',lambda b:b.update(status='Canceled'));item(dia,'j5',[it(1,E1,item='i2')],403,was={E1:'i1'})

                # ---- the rate: one that was typed for 3mm is not taken for 5mm; the rate of the quotation goes by the name of the item
                put('quotations','q6',dict(get('quotations','q1'),no='UC/6',project_id='p6'));put('projects','p6',{'no':'26-27/6','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q6','owner':'x'});design('d6',[row(),row(width='',height='',uom='')],p='p6');R1,R2='D:d6:1','D:d6:2'
                Z=dict(width='',height='',uom='');K=lambda a='i1',**k:[it(1,R1,item=a),it(2,R2,**dict(Z,**k))];job('j6',K(),'p6');rate=lambda src,v,status=200:put('project_rates','p6',{'rates':{src:v and {'rate':v,'per':'area','disc':0,'gst':'18'}}},status);R=lambda:get('project_rates','p6')['rates']
                rate(R1,120);item(c,'j6',K('i2'),was={R1:'i1'});assert R()[R1]=={'rate':120,'per':'area','disc':0,'gst':'18','item':'i1'},R()
                put('dispatches','x6',{'no':'6','project_id':'p6','customer_id':'c1','date':D,'items':[{'job_id':'j6','lid':'L1','qty':20}]})
                bill=lambda id,b,status=200,i='i2':put('proformas',id,{'no':'PI-'+id,'project_id':'p6','customer_id':'c1','type':'Bill','date':D,'status':'Not Sent','lines':[{'src':R1,'item_id':i,'base':b,'gst':round(b*.18,2),'gst_pct':'18'}],'subtotal':b,'gst':round(b*.18,2),'round_off':0,'total':round(b*1.18,2)},status)
                r=bill('b1',7200,400);assert says(r,'Fill the rate of every item'),r;rate(R1,150);assert 'item' not in R()[R1];bill('b1',9000);assert get('proformas','b1')['subtotal']==9000   # 2 x 1.5 x 20 x 150
                # with a proforma the item stays, also when its challan is not there any more
                db.execute("DELETE FROM umang_documents WHERE collection_path='dispatches' AND id='x6'");db.commit();assert says(item(c,'j6',K('i1'),400,was={R1:'i2'}),'it is on a proforma invoice, so its Item Name')
                # back to the item that the rate was typed for: the rate counts again
                design('d7',[row()],p='p6');F1='D:d7:1';job('j7',[it(1,F1)],'p6');rate(F1,130);item(c,'j7',[it(1,F1,item='i2')],was={F1:'i1'});item(c,'j7',[it(1,F1,item='i3')],was={F1:'i2'});assert R()[F1]['item']=='i1';item(c,'j7',[it(1,F1)],was={F1:'i3'},why='Back');put('dispatches','x7',{'no':'7','project_id':'p6','customer_id':'c1','date':D,'items':[{'job_id':'j7','lid':'L1','qty':20}]})
                b7=lambda b,status=200:put('proformas','b7',{'no':'PI-b7','project_id':'p6','customer_id':'c1','type':'Bill','date':D,'status':'Not Sent','lines':[{'src':F1,'item_id':'i1','base':b,'gst':round(b*.18,2),'gst_pct':'18'}],'subtotal':b,'gst':round(b*.18,2),'round_off':0,'total':round(b*1.18,2)},status);b7(7801,400);b7(7800)
                # the rate of a design that is in a job is checked with the size of the job: a size that was given there takes a rate per sq. ft.
                assert says(rate(R2,50,400),'no size in Foot');update('jobs','j6',{'items':K('i2',width='3',height='2',uom='Foot')});rate(R2,50);assert R()[R2]['rate']==50

                # ---- a job typed by hand is as before: an Admin changes the item without a reason, pieces of a part with work stay
                T=lambda item='i1',**k:[dict(it(1,'',item=item,parts=[part('L1.1',20,'Printing',**k)]),src=(get('jobs','jt') or {'items':[{'src':''}]})['items'][0]['src'])];job('jt',T());give('ht','jt','L1.1',20);item(c,'jt',T('i2'),why='',was={});assert get('jobs','jt')['items'][0]['item_id']=='i2' and 'change' not in get('jobs','jt') and last('jt')['what']==['Sunboard 3mm: Item Sunboard 3mm to Sunboard 5mm'],last('jt')
                assert says(update('jobs','jt',{'items':T('i2',pcs=2)},400,esha),'pieces in 1 item can');update('jobs','jt',{'items':T('i2',pcs=2)});update('jobs','jt',{'items':T('i2',name='Face')});item(dia,'jt',T('i1'),403)
                log.flush();bad=[l for l in (root/'server.log').read_text(errors='replace').splitlines() if ('Warning' in l or 'Fatal' in l or 'Deprecated' in l) and ('design_jobs.php' in l or 'part.php' in l)];assert not bad,bad[:3]
                print('Item Name and Part passed: who, when and why; the record of changes, Work Order, rate, proforma, the data of the Designer, and typed jobs as before.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
