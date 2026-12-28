"""Jobs from approved designs and jobs of typed items, their rates and billing, and assigning many tasks (api/design_jobs.php), against an isolated SQLite store; never accesses production."""
import hashlib, json, os, re, shutil, socket, sqlite3, subprocess, tempfile, threading, time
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
                # an approved design can be linked to a job of typed items that was made before
                put('jobs','jo',job([it(1,'',1,'Printing')],design_lines=['D:d1:4']));assert get('jobs','jo')['designer']=='u7';r=put('jobs','jz',job([it(1,'D:d1:4',2,'Printing')]),400);assert says(r,'already in Job'),r;update('jobs','jo',{'status':'Canceled'})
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
                # Full or part: the charges of the quotation and every item of a job count; an item that stands only in the quotation does not
                for x in ['b1','b2','b3']:update('proformas',x,{'status':'Pending Tally'})
                post=lambda ids,no,amt:c.call('proforma',{'cmd':'post','ids':ids,'no':no,'date':'2026-12-27','amount':str(amt),'by':'u7','reason':'r'});r=post(['b1'],'T1',3540);assert r['bill_type']=='Part'
                # a project that began the old way: 2 of 5 were put in a job from the quotation, the rest was designed. Only those 2 are billed from the quotation, and the bill is then full
                Q('q3','p3',[ql('0','i1',5,100,15000)]);put('projects','p3',{'no':'26-27/p3','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q3','owner':'x'})
                # such a job is written straight into the store: the server makes none any more (owner, 26/12/2026)
                def older(id,data):
                    db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('jobs',?,?)",[id,json.dumps(data)]);db.commit();db.close()
                older('o3',job([it(1,'q3:0',2,'Printing',item_id='i1',width='10',height='3')],'p3','q3',no='26/27 - 903'));put('designs','d5',{'no':'DSN-d5','project_id':'p3','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(qty=1)]});step('w7','d5','completed',['1']);step('a7','d5','approved',['1']);put('jobs','n3',job([it(1,'D:d5:1',1,'Printing')],'p3','q3'))
                put('dispatches','x3',{'no':'3','project_id':'p3','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'o3','lid':'L1','qty':2},{'job_id':'n3','lid':'L1','qty':1}]})
                old={'src':'q3:0','item_id':'i1','base':6000,'gst':1080,'gst_pct':'18'};new={'src':'D:d5:1','item_id':'i1','base':3000,'gst':540,'gst_pct':'18'}
                bill('c1',[old],p='p3');bill('c2',[new],p='p3')
                for x in ['c1','c2']:update('proformas',x,{'status':'Pending Tally'})
                assert post(['c1'],'T2',7080)['bill_type']=='Part' and post(['c2'],'T3',3540)['bill_type']=='Full'
                # ---- a design without a size: in a job, rate per piece only (a rate per sq. ft. of the quotation is not used)
                Q('q9','p9',[ql('0','i1',5,100,15000)]);put('projects','p9',{'no':'26-27/p9','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q9','owner':'x'})
                put('designs','d9',{'no':'DSN-d9','project_id':'p9','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(width='',height='',uom='',qty=3)]});step('w9','d9','completed',['1']);step('a9','d9','approved',['1']);put('jobs','j9',job([it(1,'D:d9:1',3,'Printing')],'p9','q9'));x=get('jobs','j9')['items'][0];assert (x['width'],x['height'],x['uom'],x['qty'])==('','','',3),x
                put('dispatches','x9',{'no':'9','project_id':'p9','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'j9','lid':'L1','qty':3}]});n9={'src':'D:d9:1','item_id':'i1','base':150,'gst':27,'gst_pct':'18'}
                assert says(bill('e9',[n9],400,'p9'),'Fill the rate');assert says(put('project_rates','p9',{'rates':{'D:d9:1':{'rate':'50','per':'area','gst':'18'}}},400),'per sq. ft.')
                put('project_rates','p9',{'rates':{'D:d9:1':{'rate':'50','per':'piece','gst':'18'}}});bill('e9',[n9],p='p9')
                # ---- items typed by hand (owner, 26/12/2026: "No link with quotation"): no quotation is needed for the job, and it is billed from the job
                put('projects','t1',{'no':'26-27/t1','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':'x'});T1=dict(p='t1',q='q1')
                ty=lambda n,**k:dict({'lid':'L%d'%n,'type':'Readymade','src':'','qty':4,'uom':'Nos','item_id':'i3','width':'','height':'','description':'Roll-up','location':'Shop','parts':[],'steps':[]},**k);srcs=lambda id:[x['src'] for x in get('jobs',id)['items']]
                for bad,t in [(dict(item_id=''),'Choose the item'),(dict(qty=0),'quantity above 0'),(dict(uom=''),'Choose a unit'),(dict(width='3'),'Width and Height'),(dict(width='3',height='6'),'Foot, Inch, cm or Metre')]:
                    r=put('jobs','tx',job([ty(1,**bad)],**T1),400);assert says(r,t),(t,r)
                put('jobs','t1',job([ty(1),ty(2,item_id='i2',width='8',height='3',uom='Foot',qty=2),ty(3,src='q1:1'),ty(4,src='J:0000000000000000')],**T1));j=get('jobs','t1');S=srcs('t1')
                assert 'quotation_id' not in j and len(set(S))==4 and all(re.fullmatch('J:[a-f0-9]{16}',x) for x in S) and 'J:0000000000000000' not in S,j   # its own names, whatever the page sent
                # the names stay while the numbers close up; another item, and a copy of a row, get new ones
                I=get('jobs','t1')['items'];update('jobs','t1',{'items':[dict(I[1],lid='L1'),dict(I[0],lid='L2',qty=5),dict(I[2],lid='L3',item_id='i1'),dict(I[0],lid='L4')]});N=srcs('t1');assert N[:2]==[S[1],S[0]] and N[2] not in S and N[3] not in S and len(set(N))==4,N
                update('jobs','t1',{'items':get('jobs','t1')['items'][:2]});update('jobs','t1',{'remarks':'x'});assert srcs('t1')==N[:2]
                ban,sta=N[:2];tl=lambda s,base,i='i3':{'src':s,'item_id':i,'base':base,'gst':round(base*.18,2),'gst_pct':'18'}
                put('dispatches','tx1',{'no':'t1','project_id':'t1','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'t1','lid':'L1','qty':2},{'job_id':'t1','lid':'L2','qty':3}]})
                assert says(bill('t9',[tl(sta,100)],400,'t1'),'no approved quotation')
                # a quotation made later gives the rate of the standee by its name and is billed for its charge; its own standees are not billed from it
                Q('tq','t1',[ql('0','i3',10,250,2500,width='',height='',uom='Nos',make='Readymade'),{'lk':'1','kind':'charge','item_id':'i2','qty':'1','rate':'1000','gst_pct':'18','base':1000,'gst':180,'amount':1180}])
                assert says(bill('t9',[tl('tq:0',250)],400,'t1'),'billed from the job') and says(bill('t9',[tl(sta,751)],400,'t1'),'delivery challan') and says(bill('t9',[tl(ban,960,'i2')],400,'t1'),'Fill the rate')
                assert says(put('project_rates','t1',{'rates':{'J:0000000000000000':{'rate':'5','per':'piece'}}},400),'not there') and says(put('project_rates','t1',{'rates':{sta:{'rate':'5','per':'area'}}},400),'no size')
                put('project_rates','t1',{'rates':{ban:{'rate':'20','per':'area','gst':'18'}}});bill('t9',[tl(sta,750),tl(ban,960,'i2'),tl('tq:1',1000,'i2')],p='t1')   # 3 x 250; 8 x 3 x 2 x 20
                assert says(put('project_rates','t1',{'rates':{ban:{'rate':'19','per':'area','gst':'18'}}},400),'already on proforma')
                # what is billed stays in the job
                I=get('jobs','t1')['items'];chg=lambda items,t:says(update('jobs','t1',{'items':items},400),t)
                assert chg(I[:1],'stays in this job') and chg([dict(I[0],item_id='i1'),I[1]],'stays in this job') and chg([dict(I[0],height='2'),I[1]],'below that') and chg([I[0],dict(I[1],qty=2)],'below that')
                update('jobs','t1',{'items':[I[0],dict(I[1],qty=3)]});assert says(update('jobs','t1',{'status':'Canceled'},400),'on a proforma');assert srcs('t1')==N[:2]
                # posted: full, because nothing of the job or of the charges is left; the seven other standees of the quotation do not count
                update('proformas','t9',{'status':'Pending Tally'});r=post(['t9'],'T9',3197.8);assert r['bill_type']=='Full',r
                # goods returned for credit: one standee of three
                r=c.call('credit',{'cmd':'return','dispatch_id':'tx1','date':'2026-12-26','by':'u7','reason':'broken','outcome':'Credit','items':[{'job_id':'t1','lid':'L2','qty':1}]});assert len(r['notes'])==1 and not r['by_hand'],r
                cn=[x['data'] for x in c.call('list&path=credit_notes')['docs']];assert [(x['project_id'],x['subtotal'],x['lines'][0]['src']) for x in cn]==[('t1',250,sta)],cn
                # Cancel Order: two of five typed standees are delivered, the client keeps these; the banner is not made
                put('projects','t2',{'no':'26-27/t2','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':'x'});Q('tr','t2',[ql('0','i3',5,250,1250,width='',height='',uom='Nos')]);put('jobs','t2',job([ty(1,qty=5),ty(2,item_id='i2',width='8',height='3',uom='Foot',qty=2)],'t2'));a,b=srcs('t2')
                put('dispatches','tx2',{'no':'t2','project_id':'t2','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'t2','lid':'L1','qty':2}]});r=c.call('credit',{'cmd':'cancel_order','project_id':'t2','date':'2026-12-26','by':'u7','reason':'stopped','lines':{a:{'qty':2,'charge':'500'},b:{'qty':0,'charge':'0'}}});assert r['ok'] and not r['final'],r
                assert [(x['src'],x['qty']) for x in get('jobs','t2')['items']]==[(a,2)];assert says(bill('ta',[tl(a,501)],400,'t2'),'delivery challan');bill('ta',[tl(a,500)],p='t2')
                # free rework: no name, never billed. An older job from a quotation keeps its items when it is edited, and gets no new ones from there
                put('jobs','tw',job([ty(1)],rework={'ref':'x'},**T1));assert srcs('tw')==[''];update('jobs','tw',{'items':[ty(1,qty=2)]});assert srcs('tw')==['']
                update('jobs','o3',{'items':[it(1,'q3:0',3,'Printing',width='10',height='3'),ty(2,src='q3:0'),ty(3,src='q3:7')]});O3=srcs('o3');assert O3[:2]==['q3:0','q3:0'] and O3[2].startswith('J:') and get('jobs','o3')['quotation_id']=='q3',O3
                # ---- an item quoted in Running Inch (height or width x quantity x rate): 15 is for one inch, so it is never taken as the rate of one piece; the other item is filled as before
                Q('q10','p10',[ql('0','i2',8,15,1440,uom='Running Inch',width='12',height=''),ql('1','i3',1,50,50,uom='Nos',width='',height='')]);put('projects','p10',{'no':'26-27/p10','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'q10','owner':'x'})
                put('designs','d10',{'no':'DSN-d10','project_id':'p10','customer_id':'c1','designer':'u8','approval_required':True,'lines':[row(item_id='i2',width=60,height=12,uom='Inch',qty=1),row(item_id='i3',width='',height='',uom='',qty=1)]});step('w10','d10','completed',['1','2']);step('a10','d10','approved',['1','2'])
                put('jobs','j10',job([it(1,'D:d10:1',1,'Printing'),it(2,'D:d10:2',1,'Printing')],'p10','q10'));put('dispatches','x10',{'no':'10','project_id':'p10','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'j10','lid':'L1','qty':1},{'job_id':'j10','lid':'L2','qty':1}]})
                ri=lambda k,i,b:{'src':'D:d10:'+k,'item_id':i,'base':b,'gst':round(b*.18,2),'gst_pct':'18'}
                assert says(bill('r1',[ri('1','i2',15)],400,'p10'),'Fill the rate');bill('r1',[ri('2','i3',50)],p='p10')
                put('project_rates','p10',{'rates':{'D:d10:1':{'rate':'1440','per':'piece','gst':'18'}}});bill('r2',[ri('1','i2',1440)],p='p10')
                # ---- the same item typed by hand in a job, in Running Inch: height or width (the higher one) x quantity x rate, with the rate of the quotation; one side is enough. Another item of the quotation is not mixed up with it
                L=lambda **k:ty(1,**dict(dict(item_id='i2',uom='Running Inch',width='',height='12',qty=8),**k));T10=dict(p='p10',q='')
                assert says(put('jobs','tr',job([L(height='')],**T10),400),'Enter the height or the width of an item in Running Inch');put('jobs','tr',job([L(),dict(L(height='',width='',uom='Nos',qty=2),lid='L2'),dict(L(width='60',uom='Rng. Inch',qty=1),lid='L3'),dict(L(width='10',height='',qty=2),lid='L4')],**T10));ru,pl,wd,on=srcs('tr')
                put('dispatches','xr',{'no':'11','project_id':'p10','customer_id':'c1','date':'2026-12-26','items':[{'job_id':'tr','lid':'L1','qty':4},{'job_id':'tr','lid':'L2','qty':2},{'job_id':'tr','lid':'L3','qty':1},{'job_id':'tr','lid':'L4','qty':1}]})
                assert says(bill('r3',[tl(ru,721,'i2')],400,'p10'),'delivery challan');bill('r3',[tl(ru,720,'i2'),tl(wd,900,'i2'),tl(on,150,'i2')],p='p10')   # 12 x 4 x 15, 60 x 1 x 15 and 10 x 1 x 15
                assert says(bill('r4',[tl(pl,30,'i2')],400,'p10'),'Fill the rate') and says(put('project_rates','p10',{'rates':{pl:{'rate':'15','per':'inch','gst':'18'}}},400),'not in Running Inch') and says(put('project_rates','p10',{'rates':{ru:{'rate':'15','per':'area','gst':'18'}}},400),'per sq. ft.')
                assert says(put('project_rates','p10',{'rates':{ru:{'rate':'7','per':'inch','gst':'18'}}},400),'already on proforma') and says(put('project_rates','p10',{'rates':{ru:{'rate':'20','per':'foot','gst':'18'}}},400),'choose Per');put('project_rates','p10',{'rates':{ru:{'rate':'20','per':'inch','disc':'10','gst':'18'}}});assert says(bill('r5',[tl(ru,145,'i2')],400,'p10'),'delivery challan');bill('r5',[tl(ru,144,'i2')],p='p10')   # 12 x 4 x 20 less 10% = 864, 720 are billed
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
                put('designs','dw',{'no':'DSN-dw','project_id':'p1','customer_id':'c1','designer':'u7','approval_required':True,'lines':[row(description='W')]});step('ww','dw','completed',['1']);step('aw','dw','approved',['1']);put('jobs','jw',job([it(1,'D:dw:1',2,'Printing')]))
                for tick,st in [(None,400),(False,400),(True,200)]:
                    update('masters/users/rows','z1',dict({'allowed_views':None,'perm_add':None,'perm_edit':None},**({} if tick is None else {'assign_outsource':tick})));Z=Client(c.base);Z.login('Zed',pw);r=give([T('jw','L1.1')],st,Z,vendor_id='v1');assert st==200 or says(r,'Required Outsource'),r
                L=A.call('batch&paths=projects,quotations,jobs,designs,proformas&vers=,,,,')['lists'];raw=json.dumps(L);assert '"rate"' not in raw and '"base"' not in raw and '"no"' in json.dumps(L['quotations']) and '"items"' not in json.dumps(L['quotations']),json.dumps(L['quotations'])[:600]   # of a quotation only its number
                print('Jobs passed: approved designs once and of the own project, typed items without a quotation, assigning, Work Order of one project, rates, billing from the delivery challan, returns, Cancel Order, rights.')
                # ---- more of a design after its job is made (owner, 28/12/2026): possible until a challan has something of the job
                put('projects','pq',{'no':'26-27/pq','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':'x'});D('dq','pq',[row(qty=5),row(qty=1,description='Two')]);step('wq','dq','completed',['1','2']);step('aq','dq','approved',['1','2'])
                put('jobs','jq',job([it(1,'D:dq:1',5,'Printing'),it(2,'D:dq:2',1,'Printing')],'pq'));Q7=lambda q,q2=1,**k:[it(1,'D:dq:1',q,'Printing',**k),it(2,'D:dq:2',q2,'Printing')]
                for q in (0,-1):assert says(update('jobs','jq',{'items':Q7(q)},400),'above 0')
                update('jobs','jq',{'items':Q7(7,width='99')});j=get('jobs','jq');assert (j['items'][0]['qty'],j['items'][0]['width'])==(7,'10') and get('designs','dq')['lines'][0]['qty']==5 and 'Quantity 5 to 7' in json.dumps(j['edits']),j
                put('job_assign','gq',{'job_id':'jq','lid':'L1.1','stage':'Printing','qty':6,'completed':0,'closed':False,'vendor_id':'v1','date':'2026-12-28','target':'2026-12-30','log':[]});assert says(update('jobs','jq',{'items':Q7(5)},400),'already assigned')
                put('dispatches','xq',{'no':'77','project_id':'pq','customer_id':'c1','date':'2026-12-28','items':[{'job_id':'jq','lid':'L1','qty':1}]})
                assert says(update('jobs','jq',{'items':Q7(8)},400),'challan is made') and says(update('jobs','jq',{'items':Q7(7,2)},400),'challan is made');update('jobs','jq',{'items':Q7(7),'remarks':'same quantity'})
                # ---- another size of a design after its job is made (owner, 28/12/2026): the same rule. The design keeps its own size, the bill and a revised Work Order follow the job
                put('quotations','qs',{'no':'UC/qs','mode':'app','status':'Approved','approved_once':True,'customer_id':'c1','firm_id':'f1','project_id':'ps','items':[ql('0','i1',5,100,15000)]});put('projects','ps',{'no':'26-27/ps','customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'qs','owner':'x'});D('ds','ps',[row(),row(width='',height='',uom='',description='No size')]);step('ws','ds','completed',['1','2']);step('as','ds','approved',['1','2'])
                Z=dict(width='',height='',uom='');S=lambda two=Z,**k:[it(1,'D:ds:1',2,'Printing',**dict(dict(width='10',height='3'),**k)),it(2,'D:ds:2',2,'Printing',**two)];size=lambda n=0:(lambda x:(x['width'],x['height'],x['uom'],x['qty']))(get('jobs','js')['items'][n]);put('jobs','js',job(S(width='77'),'ps','qs'));assert size()==('10','3','Foot',2) and size(1)==('','','',2)   # a new job: only what the design says
                for bad,t in [(dict(width=''),'both Width and Height'),(dict(height='0'),'both Width and Height'),(dict(width='-2'),'both Width and Height'),(dict(height='wide'),'both Width and Height'),(dict(uom='Nos'),'choose the unit'),(dict(uom=''),'choose the unit'),(dict(two=dict(width='5',height='',uom='Foot')),'both Width and Height'),(dict(two=dict(width='5',height='2',uom='')),'choose the unit')]:assert says(update('jobs','js',{'items':S(**bad)},400),t),(bad,t)
                update('jobs','js',{'items':[{a:v for a,v in x.items() if a not in('width','height')} for x in S()],'remarks':'sent without sizes'});update('jobs','js',{'items':S(two=dict(Z,uom='Foot')),'remarks':'only a unit'});assert size()==('10','3','Foot',2) and size(1)==('','','',2) and not get('jobs','js').get('edits')
                put('job_assign','gs',{'job_id':'js','lid':'L1.1','stage':'Printing','qty':2,'completed':0,'closed':False,'machine_id':'','vendor_id':'v1','date':'2026-12-28','target':'2026-12-30','log':[]});W=lambda **k:c.call('workorder',dict({'command':'save_order','request_id':uuid.uuid4().hex,'vendor_id':'v1','firm_id':'f1','date':'2026-12-28','status':'Issued','tax_mode':'None','round_off':'0','lines':[{'kind':'job_assign','source_id':'gs','rate':'10','basis':'sqft','gst_pct':'0'}]},**k))['id'];w=W();of=lambda:(lambda x:(x['lines'][0]['width'],x['lines'][0]['height'],x['total_cents']))(get('work_orders',w));assert of()==(10,3,60000)
                update('jobs','js',{'items':S(width='12.5',height='4',two=dict(width='5',height='2',uom='Foot'))});j=get('jobs','js');assert size()==('12.5','4','Foot',2) and size(1)==('5','2','Foot',2) and of()==(10,3,60000) and [(str(l['width']),str(l['height'])) for l in get('designs','ds')['lines']]==[('10','3'),('','')],j
                assert 'Size 10 x 3 to 12.5 x 4' in json.dumps(j['edits']) and 'Size empty to 5 x 2, Unit empty to Foot' in json.dumps(j['edits']) and j['edits'][-1]['by'],j['edits'];W(id=w,release_surplus=True);assert of()==(12.5,4,100000)   # 12.5 x 4 x 2 x 10
                update('jobs','js',{'items':S(two=dict(width='5',height='2',uom='Foot'),**Z)});assert size()==('','','',2);update('jobs','js',{'items':S(width='24',height='12',uom='Inch',two=dict(width='5',height='2',uom='Foot'))});assert size()==('24','12','Inch',2);update('jobs','js',{'items':S(width='12',height='4')});assert size()==('12','4','Foot',2) and size(1)==('','','',2)
                put('dispatches','xs',{'no':'78','project_id':'ps','customer_id':'c1','date':'2026-12-28','items':[{'job_id':'js','lid':'L1','qty':2}]});r=update('jobs','js',{'items':S(width='13',height='4')},400);assert says(r,'a delivery challan is made for this job (78), so its size can') and size()==('12','4','Foot',2),r;assert says(update('jobs','js',{'items':S(width='12',height='4',two=dict(width='1',height='1',uom='Foot'))},400),'size can')
                update('jobs','js',{'items':S(width='12.0',height='4'),'remarks':'the same size'});y=lambda b:[{'src':'D:ds:1','item_id':'i1','base':b,'gst':round(b*.18,2),'gst_pct':'18'}];assert says(bill('s1',y(9601),400,'ps'),'delivery challan');bill('s1',y(9600),p='ps')   # 12 x 4 x 2 x 100, not the 6000 of the design
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
