"""Jobs from approved designs, their rates and billing, and assigning many tasks (api/design_jobs.php), against an isolated SQLite store; never accesses production."""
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
                says=lambda r,t:json.dumps(r).replace('\\/','/').find(t)>=0
                row=lambda **k:dict(dict(item_id='i1',description='Main Board',location='Tezpur',width=10,height=3,uom='Foot',qty=2),**k)
                st=lambda id:{l['k']:l.get('st','') for l in get('designs',id)['lines']}
                nums=lambda id:(lambda d:(d['count'],d['done']['completed'],d['done']['cancel'],d['done']['approved'],d['job_qty'],d['status']))(get('designs',id))
                for i,n in [('i1','Front Sign Board'),('i2','Flex Banner'),('i3','Standee')]:put('masters/part-names/rows',i,{'name':n,'status':'Active'})
                put('masters/items/rows','old1',{'name':'Front Sign Board','status':'Active'});put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'});put('masters/vendors/rows','v1',{'name':'Print House','status':'Active'})
                put('masters/machines/rows','m1',{'name':'Printer A','job_step':'Printing','status':'Active'});put('masters/machines/rows','m2',{'name':'Laser A','job_step':'Laser','status':'Active'})
                ql=lambda k,i,q,rate,base,**o:dict({'lk':k,'item_id':i,'make':'Production','qty':str(q),'uom':'Foot','width':'10','height':'3','rate':str(rate),'gst_pct':'18','base':base,'gst':base*.18,'amount':base*1.18},**o)
                Q=lambda id,p,items:put('quotations',id,{'no':'UC/'+id,'mode':'app','status':'Approved','approved_once':True,'customer_id':'c1','firm_id':'f1','project_id':p,'items':items})
                Q('q1','p1',[ql('0','old1',5,100,15000),ql('1','i3',4,500,2000,make='Readymade',width='',height='',uom='Nos'),{'lk':'2','kind':'charge','item_id':'i2','qty':'1','uom':'Nos','rate':'1000','gst_pct':'18','base':1000,'gst':180,'amount':1180}])
                Q('q2','p2',[ql('0','i1',2,90,5400)])
                for p,q in [('p1','q1'),('p2','q2')]:put('projects',p,{'no':'26-27/'+p,'customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':q,'owner':'x'})
                D=lambda id,p,rows,who='u7':put('designs',id,{'no':'DSN-'+id,'project_id':p,'customer_id':'c1','designer':who,'due':'2027-01-10','approval_required':True,'lines':rows})
                D('d1','p1',[row(),row(item_id='i2',description='Offer',width=60,height=30,uom='Inch',qty=4),row(description='Not yet'),row(description='Four')]);D('d2','p2',[row(description='Other project')],'u8')
                step=lambda id,d,s,ks,status=200,**k:put('design_updates',id,dict({'design_id':d,'step':s,'lines':ks,'by':'u7'},**k),status)
                step('w1','d1','completed',['1','2','3','4']);step('a1','d1','approved',['1','2','4']);step('w2','d2','completed',['1']);step('a2','d2','approved',['1'])
                part=lambda lid,q,*s:[{'lid':lid,'name':'','per':1,'qty':q,'steps':list(s)}]
                it=lambda n,src,q,*s,**k:dict({'lid':'L%d'%n,'type':'Production','src':src,'qty':q,'uom':'Foot','item_id':'i1','parts':part('L%d.1'%n,q,*s),'steps':list(s)},**k)
                job=lambda items,p='p1',q='q1',**k:dict({'date':'2026-12-25','project_id':p,'quotation_id':q,'customer_id':'c1','status':'Pending','items':items},**k)
                # ---- a job is made only from approved designs of its own project, each once; the design decides item, size and quantity
                for items,t in [([it(1,'D:d1:3',2,'Printing')],'not approved'),([it(1,'D:d2:1',2,'Printing')],'another project'),([it(1,'D:d1:9',2,'Printing')],'not approved'),([it(1,'D:d1:1',2,'Printing'),it(2,'q1:0',2,'Printing')],'only designs in it'),([it(1,'D:d1:1',2,'Printing',type='Readymade',parts=[])],'always Production')]:
                    r=put('jobs','jx',job(items),400);assert says(r,t),(t,r)
                r=put('jobs','jx',job([it(1,'D:d1:1',5,'Printing')]),400);assert says(r,'quantity of a part'),r   # the quantity of the design is 2
                put('jobs','j1',job([it(1,'D:d1:1',2,'Printing','Laser',item_id='i2',width='99',description='changed'),it(2,'D:d1:2',4,'Printing')]));j=get('jobs','j1')
                assert [(x['item_id'],x['width'],x['height'],x['uom'],x['qty'],x['description'],x['location']) for x in j['items']]==[('i1','10','3','Foot',2,'Main Board','Tezpur'),('i2','60','30','Inch',4,'Offer','Tezpur')] and j['designer']=='u7' and j['no'],j
                r=put('jobs','jy',job([it(1,'D:d1:1',2,'Printing')]),400);assert says(r,'already in Job '+j['no']),r
                r=step('x1','d1','revised',['1'],400,remarks='x');assert says(r,'in Job'),r
                r=step('x2','d1','canceled',['2'],400,remarks='x');assert says(r,'in Job'),r
                r=update('designs','d1',{'status':'Canceled'},400);assert says(r,'in Job'),r
                step('x3','d1','revised',['4'],remarks='bigger');step('w3','d1','completed',['4']);step('a3','d1','approved',['4'])
                update('jobs','j1',{'status':'Canceled'});step('x4','d1','revised',['1'],remarks='free again');step('w4','d1','completed',['1']);step('a4','d1','approved',['1'])   # a canceled job gives its designs back
                put('jobs','j2',job([it(1,'D:d1:1',2,'Printing','Laser'),it(2,'D:d1:2',4,'Printing')]));put('jobs','j3',job([it(1,'D:d2:1',2,'Printing')],'p2','q2'))
                # an approved design can be linked to a job that was made from the quotation before
                put('jobs','jo',job([it(1,'q1:0',1,'Printing')],design_lines=['D:d1:4']));assert get('jobs','jo')['designer']=='u7';r=put('jobs','jz',job([it(1,'D:d1:4',2,'Printing')]),400);assert says(r,'already in Job'),r;update('jobs','jo',{'status':'Canceled'})
                # ---- assigning many tasks at once
                def give(tasks,status=200,who=c,**k):return who.call('jobtasks',dict({'stage':'Printing','tasks':tasks,'date':'2026-12-25','target':'2026-12-30'},**k),expected=status)
                T=lambda j,l,**k:dict({'job_id':j,'lid':l},**k)
                r=give([T('j2','L1.1'),T('j3','L1.1')],400,vendor_id='v1');assert says(r,'one project'),r
                assert says(give([T('j2','L1.1')],400),'machine or a vendor') and says(give([T('j2','L1.1')],400,machine_id='m2'),'machine of this step') and says(give([T('j2','L2.1')],400,machine_id='m2',stage='Laser'),'not there') and says(give([T('j2','L1.1',qty=3)],400,machine_id='m1'),'assigned by someone else')
                assert len(give([T('j2','L1.1',qty=1),T('j3','L1.1')],machine_id='m1')['ids'])==2 and get('jobs','j2')['status']=='In Progress'   # one machine, two projects
                ids=give([T('j2','L1.1'),T('j2','L2.1')],vendor_id='v1')['ids'];assert sorted(get('job_assign',i)['qty'] for i in ids)==[1,4];assert says(give([T('j2','L2.1')],400,machine_id='m1'),'assigned by someone else')
                other=give([T('j3','L1.1',qty=1)],400,vendor_id='v1');assert says(other,'assigned by someone else')
                give([T('j2','L1.1')],stage='Laser',vendor_id='v1')
                import uuid
                wo=lambda ks,status=200:c.call('workorder',{'command':'save_order','request_id':uuid.uuid4().hex,'vendor_id':'v1','firm_id':'f1','date':'2026-12-25','status':'Issued','tax_mode':'None','round_off':'0','lines':[{'kind':'job_assign','source_id':k,'rate':'10','basis':'unit','gst_pct':'0'} for k in ks]},expected=status)
                assert wo(ids)['no'].startswith('WO-')
                put('jobs','j4',job([it(1,'D:d1:4',2,'Printing')]));put('designs','d3',{'no':'DSN-d3','project_id':'p2','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(description='P2 b')]});step('w5','d3','completed',['1']);step('a5','d3','approved',['1']);put('jobs','j5',job([it(1,'D:d3:1',2,'Printing')],'p2','q2'))
                a=give([T('j4','L1.1')],vendor_id='v1')['ids'];b=give([T('j5','L1.1')],vendor_id='v1')['ids'];r=wo(a+b,400);assert says(r,'one project'),r
                # ---- rates: from the quotation by item name, or typed; never below what is billed
                src=lambda k:'D:d1:'+k
                r=put('project_rates','p1',{'rates':{src('2'):{'rate':'0','per':'area'}}},400);assert says(r,'above 0'),r
                r=put('project_rates','p1',{'rates':{'D:zz:1':{'rate':'5','per':'area'}}},400);assert says(r,'not there'),r
                line=lambda k,base,item='i1':{'src':src(k),'item_id':item,'base':base,'gst':round(base*.18,2),'gst_pct':'18'}
                def bill(id,lines,status=200,p='p1',who=c):
                    s=round(sum(l['base'] for l in lines),2);g=round(sum(l['gst'] for l in lines),2);return put('proformas',id,{'type':'Bill','no':'PI-'+id,'project_id':p,'status':'Not Sent','date':'2026-12-25','lines':lines,'subtotal':s,'gst':g,'round_off':0,'total':round(s+g,2)},status,who)
                assert says(bill('b1',[line('1',6000)],400),'delivery challan') and says(bill('b1',[line('2',100,'i2')],400),'Fill the rate')
                put('dispatches','x1',{'no':'1','project_id':'p1','customer_id':'c1','date':'2026-12-26','installation':True,'items':[{'job_id':'j2','lid':'L1','qty':1},{'job_id':'j2','lid':'L2','qty':3,'install':False}]})
                assert says(bill('b1',[line('1',3001)],400),'delivery challan');bill('b1',[line('1',3000)])   # 10 x 3 x 2 x 100 = 6000, one of two on a challan; installation is still pending
                put('project_rates','p1',{'rates':{src('2'):{'rate':'12.5','per':'piece','disc':'10','gst':'18'}}})
                put('project_rates','p1',{'rates':{src('1'):{'rate':'100','per':'area','disc':'','gst':'18'}}});assert sorted(get('project_rates','p1')['rates'])==[src('1'),src('2')]   # the other rows stay
                assert says(bill('b2',[line('2',45,'i2')],400),'delivery challan');bill('b2',[line('2',33.75,'i2')])   # 4 x 12.5 less 10% = 45; 3 of 4 delivered
                r=put('project_rates','p1',{'rates':{src('1'):{'rate':'40','per':'area','gst':'18'}}},400);assert says(r,'already on proforma'),r
                r=put('project_rates','p1',{'rates':{src('1'):None}},400);assert says(r,'already on proforma'),r
                r=put('project_rates','p1',{'rates':{src('1'):{'rate':'100','per':'area','gst':'12'}}},400);assert says(r,'GST'),r
                r=bill('b3',[dict(line('1',10),gst=5)],400);assert r
                put('dispatches','x1b',{'no':'1b','project_id':'p1','customer_id':'c1','date':'2026-12-26','installation':True,'items':[{'job_id':'j2','lid':'L1','qty':1}]});assert says(bill('b3',[line('1',3001)],400),'delivery challan');bill('b3',[line('1',3000)])
                # Full or part: ready-made items and charges of the quotation, and every design, count; the production line of the quotation does not
                for x in ['b1','b2','b3']:update('proformas',x,{'status':'Pending Tally'})
                post=lambda ids,no,amt:c.call('proforma',{'cmd':'post','ids':ids,'no':no,'date':'2026-12-27','amount':str(amt),'by':'u7','reason':'r'});r=post(['b1'],'T1',3540);assert r['bill_type']=='Part'
                # a project that began the old way: 2 of 5 were put in a job from the quotation, the rest was designed. Only those 2 are billed from the quotation, and the bill is then full
                Q('q3','p3',[ql('0','i1',5,100,15000)]);put('projects','p3',{'no':'26-27/p3','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q3','owner':'x'})
                put('jobs','o3',job([it(1,'q3:0',2,'Printing',item_id='i1',width='10',height='3')],'p3','q3'));put('designs','d5',{'no':'DSN-d5','project_id':'p3','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(qty=1)]});step('w7','d5','completed',['1']);step('a7','d5','approved',['1']);put('jobs','n3',job([it(1,'D:d5:1',1,'Printing')],'p3','q3'))
                put('dispatches','x3',{'no':'3','project_id':'p3','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'o3','lid':'L1','qty':2},{'job_id':'n3','lid':'L1','qty':1}]})
                old={'src':'q3:0','item_id':'i1','base':6000,'gst':1080,'gst_pct':'18'};new={'src':'D:d5:1','item_id':'i1','base':3000,'gst':540,'gst_pct':'18'}
                bill('c1',[old],p='p3');bill('c2',[new],p='p3')
                for x in ['c1','c2']:update('proformas',x,{'status':'Pending Tally'})
                assert post(['c1'],'T2',7080)['bill_type']=='Part' and post(['c2'],'T3',3540)['bill_type']=='Full'
                # ---- a design without a size: in a job, rate per piece only (a rate per sq. ft. of the quotation is not used)
                Q('q9','p9',[ql('0','i1',5,100,15000)]);put('projects','p9',{'no':'26-27/p9','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q9','owner':'x'})
                put('designs','d9',{'no':'DSN-d9','project_id':'p9','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(width='',height='',uom='',qty=3)]});step('w9','d9','completed',['1']);step('a9','d9','approved',['1']);put('jobs','j9',job([it(1,'D:d9:1',3,'Printing')],'p9','q9'));x=get('jobs','j9')['items'][0];assert (x['width'],x['height'],x['uom'],x['qty'])==('','','',3),x
                put('dispatches','x9',{'no':'9','project_id':'p9','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'j9','lid':'L1','qty':3}]});n9={'src':'D:d9:1','item_id':'i1','base':150,'gst':27,'gst_pct':'18'}
                assert says(bill('e9',[n9],400,'p9'),'Fill the rate');assert says(put('project_rates','p9',{'rates':{'D:d9:1':{'rate':'50','per':'area','gst':'18'}}},400),'choose Per Piece')
                put('project_rates','p9',{'rates':{'D:d9:1':{'rate':'50','per':'piece','gst':'18'}}});bill('e9',[n9],p='p9')
                # ---- an item quoted in Running Inch (height or width x quantity x rate): 15 is for one inch, so it is never taken as the rate of one piece; the other item is filled as before
                Q('q10','p10',[ql('0','i2',8,15,1440,uom='Running Inch',width='12',height=''),ql('1','i3',1,50,50,uom='Nos',width='',height='')]);put('projects','p10',{'no':'26-27/p10','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q10','owner':'x'})
                put('designs','d10',{'no':'DSN-d10','project_id':'p10','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(item_id='i2',width=60,height=12,uom='Inch',qty=1),row(item_id='i3',width='',height='',uom='',qty=1)]});step('w10','d10','completed',['1','2']);step('a10','d10','approved',['1','2'])
                put('jobs','j10',job([it(1,'D:d10:1',1,'Printing'),it(2,'D:d10:2',1,'Printing')],'p10','q10'));put('dispatches','x10',{'no':'10','project_id':'p10','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'j10','lid':'L1','qty':1},{'job_id':'j10','lid':'L2','qty':1}]})
                ri=lambda k,i,b:{'src':'D:d10:'+k,'item_id':i,'base':b,'gst':round(b*.18,2),'gst_pct':'18'}
                assert says(bill('r1',[ri('1','i2',15)],400,'p10'),'Fill the rate');bill('r1',[ri('2','i3',50)],p='p10')
                put('project_rates','p10',{'rates':{'D:d10:1':{'rate':'1440','per':'piece','gst':'18'}}});bill('r2',[ri('1','i2',1440)],p='p10')
                # ---- Cancel Order knows the designs
                r=c.call('credit',{'cmd':'cancel_order','project_id':'p2','date':'2026-12-25','by':'u7','reason':'client stopped','lines':{'D:d2:1':{'qty':0,'charge':'0'},'D:d3:1':{'qty':0,'charge':'0'}}});assert r['final'],r
                assert get('jobs','j3')['status']=='Canceled'
                # ---- rights: a designer never gets a rate, and assigns only the jobs of their own designs
                salt='ab'*16;pw='Pass-Word-1';put('masters/user-roles/rows','emp',{'name':'Employee'})
                for u,n,v in [('u7','Asha',['design.pending-jobs','design.pending-assign','design.in-progress']),('u8','Bina',['design.pending-assign']),('u9','Chetan',['design.in-progress'])]:put('masters/users/rows',u,{'name':n,'email':u+'@example.invalid','role_id':'emp','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':v})
                A,B,C=[Client(c.base) for _ in range(3)]
                for x,n in [(A,'Asha'),(B,'Bina'),(C,'Chetan')]:x.login(n,pw)
                for x in (A,B,C):
                    assert x.call('list&path=project_rates')['docs']==[] and x.call('get&path=project_rates&id=p1')['exists'] is False and x.call('batch&paths=project_rates,jobs&vers=,')['lists']['project_rates']==[];put('project_rates','p1',{'rates':{}},403,x)
                assert c.call('list&path=project_rates')['docs'] and c.call('batch&paths=project_rates&vers=')['lists']['project_rates']
                assert 'j2' in {x['id'] for x in A.call('list&path=jobs')['docs']} and 'j2' not in {x['id'] for x in B.call('list&path=jobs')['docs']}
                put('designs','d4',{'no':'DSN-d4','project_id':'p1','customer_id':'c1','designer':'u7','approval_required':True,'lines':[row(description='By Asha')]});step('w6','d4','completed',['1']);step('a6','d4','approved',['1'])
                put('jobs','j6',job([it(1,'D:d4:1',2,'Printing')]),200,A);r=put('jobs','j7',job([it(1,'q1:1',2,'Printing')]),400,A);assert says(r,'Tick the approved designs'),r
                r=give([T('j6','L1.1')],400,B,machine_id='m1');assert says(r,'not yours'),r
                give([T('j6','L1.1')],403,C,machine_id='m1');assert give([T('j6','L1.1')],200,A,machine_id='m1')['ids']
                # ---- a vendor is chosen only by Admin, Project Owner, Project Controller or a person with the tick; others ask for it
                R='right:assign-outsource';M=['projects.assign-printing','projects.pending-printing']
                for u,n,v in [('o1','Omar',['leads.in-progress']),('k1','Kiran',['leads.in-progress']),('t1','Tara',[R]),('z1','Zed',M),('z2','Zia',M+[R])]:put('masters/users/rows',u,dict({'name':n,'email':u+'@example.invalid','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':v},**({} if u[0]=='z' else {'role_id':'emp'})))
                O,K,Q,Z,ZZ=[Client(c.base) for _ in range(5)]
                for x,n in [(O,'Omar'),(K,'Kiran'),(Q,'Tara'),(Z,'Zed'),(ZZ,'Zia')]:x.login(n,pw)
                put('designs','dv',{'no':'DSN-dv','project_id':'p1','customer_id':'c1','designer':'u7','approval_required':True,'lines':[row(description='V%d'%i) for i in range(3)]});step('wv','dv','completed',['1','2','3']);step('av','dv','approved',['1','2','3'])
                put('jobs','j8',job([it(1,'D:dv:1',2,'Printing','Laser'),it(2,'D:dv:2',2,'Printing'),it(3,'D:dv:3',2,'Printing')]));see=lambda x:{r['id'] for r in x.call('list&path=jobs')['docs']}
                need=lambda:(get('jobs','j8').get('need_outsource') or {});ask=lambda t,st=200,x=A,**k:x.call('jobtasks',dict({'stage':'Printing','outsource':1,'tasks':t,'target':'2099-12-30','remarks':'weld'},**k),expected=st)
                r=give([T('j8','L1.1')],400,A,vendor_id='v1');assert says(r,'Required Outsource'),r
                assert 'j8' not in see(Q) and 'j8' not in see(O)
                ask([T('j8','L1.1',qty=1.5),T('j8','L2.1')]);n=need();assert (n['L1.1|Printing']['qty'],n['L2.1|Printing']['qty'],n['L1.1|Printing']['by'],n['L1.1|Printing']['remarks'])==(1.5,2,'u7','weld') and get('jobs','j8')['status']=='Pending'
                ask([T('j8','L1.1',qty=1)],400);ask([T('j8','L1.1')],400,B);ask([T('j8','L1.1')],403,C);ask([T('j8','L3.1')],400,target='2020-01-01');ask([T('j8','L3.1')],403,O)
                r=give([T('j8','L1.1',qty=1)],400,A,machine_id='m1');assert says(r,'assigned by someone else'),r   # only 0.5 is not asked for outsource
                update('jobs','j8',{'remarks':'x','need_outsource':{}});assert len(need())==2   # nobody changes it from another form
                assert 'j8' in see(Q)   # the tick shows the asked tasks of every designer
                give([T('j8','L1.1')],400,Q,vendor_id='v1');r=give([T('j8','L1.1',need=1)],400,A,vendor_id='v1');assert says(r,'Required Outsource'),r
                a=give([T('j8','L1.1',need=1)],200,Q,vendor_id='v1')['ids'];assert get('job_assign',a[0])['qty']==1.5 and list(need())==['L2.1|Printing'] and get('jobs','j8')['status']=='In Progress'
                update('projects','p1',{'controller':'k1','owner':'o1'});ask([T('j8','L1.1',stage='Laser')])
                r=give([T('j8','L2.1',need=1),T('j8','L1.1',need=1,stage='Laser')],400,K,machine_id='m1');assert says(r,'machine of this step'),r
                assert len(give([T('j8','L2.1',need=1,qty=1),T('j8','L1.1',need=1,stage='Laser')],200,K,vendor_id='v1')['ids'])==2 and need()['L2.1|Printing']['qty']==1   # two steps, one vendor
                c.call('jobtasks',{'take_back':1,'stage':'Printing','tasks':[T('j8','L1.1')]},expected=400);A.call('jobtasks',{'take_back':1,'stage':'Printing','tasks':[T('j8','L2.1')]});assert 'need_outsource' not in get('jobs','j8')
                give([T('j8','L2.1')],200,O,machine_id='m1')
                # the older Assign and Change buttons follow the same rule
                asg=lambda i,x,st,**k:put('job_assign',i,dict({'job_id':'j8','lid':'L3.1','stage':'Printing','qty':1,'date':'2026-12-25','target':'2026-12-30','completed':0,'closed':False,'log':[]},**k),st,x)
                r=asg('b1',Z,400,vendor_id='v1');assert says(r,'Required Outsource'),r
                asg('b1',Z,200,machine_id='m1');r=Z.call('update',{'path':'job_assign','id':'b1','data':{'vendor_id':'v1','machine_id':''}},expected=400);assert says(r,'Required Outsource'),r
                ask([T('j8','L3.1')],200,Z);assert need()['L3.1|Printing']['qty']==1;ZZ.call('update',{'path':'job_assign','id':'b1','data':{'vendor_id':'v1','machine_id':''}});assert need()['L3.1|Printing']['qty']==1
                Z.call('update',{'path':'job_assign','id':'b1','data':{'completed':1}});asg('b2',ZZ,200,vendor_id='v1');assert need()=={}   # given from the older screen: the mark goes
                update('projects','p1',{'controller':'','owner':''})
                # all screens without the tick gives no vendor; the tick of its own does
                put('designs','dw',{'no':'DSN-dw','project_id':'p1','customer_id':'c1','designer':'u7','approval_required':True,'lines':[row(description='W')]});step('ww','dw','completed',['1']);step('aw','dw','approved',['1']);put('jobs','j9',job([it(1,'D:dw:1',2,'Printing')]))
                for tick,st in [(None,400),(False,400),(True,200)]:
                    update('masters/users/rows','z1',dict({'allowed_views':None,'perm_add':None,'perm_edit':None},**({} if tick is None else {'assign_outsource':tick})));Z=Client(c.base);Z.login('Zed',pw);r=give([T('j9','L1.1')],st,Z,vendor_id='v1');assert st==200 or says(r,'Required Outsource'),r
                raw=json.dumps(A.call('batch&paths=projects,quotations,jobs,designs,proformas&vers=,,,,')['lists']);assert '"rate"' not in raw and '"base"' not in raw
                print('Jobs from designs passed: approved once, own project, assigning, Work Order of one project, rates, billing from the delivery challan, Cancel Order, rights.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
