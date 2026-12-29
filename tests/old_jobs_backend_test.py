"""Older jobs lose their link to the quotation, and what may be changed in a job on which work has started (owner, 26/12/2026: "Both live"). Every amount to bill stays the same.
Works on an isolated SQLite store; never accesses production."""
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
                def sql(q,*a):db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);r=db.execute(q,a).fetchall();db.close();return r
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

                def run():   # the one-time change, on what is in the database now
                    db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='old-job-link-v1'");db.commit();db.close();put('masters/uom/rows',new('u'),{'name':new('U'),'status':'Active'})
                    db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);b=json.loads(db.execute("SELECT body FROM umang_documents WHERE collection_path='_migrations' AND id='old-job-link-v1'").fetchone()[0]);db.close();return b
                src=lambda j,k=0:get('jobs',j)['items'][k]['src'];own=lambda s:s.startswith('J:') and len(s)==18
                rates=lambda p:(lambda r:(r or {}).get('rates') or {})(c.call('get&path=project_rates&id='+p).get('data'))

                # ---- one of every kind
                plain,q0=project(ql('0',10,100,1000));a=from_quote(plain,q0,qty=4)
                sized,q1=project(ql('0',5,100,15000,'i1',uom='Foot',width='10',height='3'));b=from_quote(sized,q1,qty=5,item_id='i1',uom='Foot',width='10',height='3')
                two,q2=project(ql('0',10,100,1000),ql('1',5,130,650));d=from_quote(two,q2,qty=10)                       # two rates for one name
                inch,q3=project(ql('0',8,40,320,'i1',uom='Running Inch',height='12'));e=from_quote(inch,q3,qty=8,item_id='i1',uom='Running Inch',height='12')   # an amount from before Running Inch counted the height
                odd,q4=project(ql('0',10,100,777));f=from_quote(odd,q4,qty=10)                                         # an amount that fits no rate
                paid,q5=project(ql('0',10,100,1000),ql('1',5,200,1000,'i1'));g=from_quote(paid,q5,qty=10);o=get('jobs',g);o['items'].append(ty(2,src=q5+':1',item_id='i1',qty=5));older('jobs',g,o);bill(paid,q5+':0',300)
                rev,q6=project(ql('0',10,100,1000));h=from_quote(rev,q6,qty=10);older('quotations',q6,quote(rev,[ql('0',10,100,1000)],status='Pending Checking'))
                off,q7=project(ql('0',10,100,1000));k=from_quote(off,q7,qty=10);older('jobs',k,dict(get('jobs',k),status='Canceled'))
                gone,q8=project(ql('0',10,100,1000));l=from_quote(gone,q8,qty=10);older('projects',gone,dict(get('projects',gone),order_canceled={'at':'x'}))
                free,q9=project(ql('0',10,100,1000));m=from_quote(free,q9,qty=10);older('jobs',m,dict(get('jobs',m),items=[ty(1,src='')],rework={'ref':'C1'}))
                new_,_=project(ql('0',10,100,1000));z,(sz,)=typed(new_,dict(qty=3))
                keep={x:get('jobs',x) for x in (a,b,d,e,f,g,h,k,l,m,z)};done=run();assert done['jobs']==6,done
                for x in (a,b,d,e,h):assert own(src(x)),x
                assert own(src(g,1)) and src(g,0)==q5+':0' and [src(f),src(k),src(l),src(m),src(z)]==[q4+':0',q7+':0',q8+':0','',sz]
                for x in (a,b,d,e,g,h):   # nothing else of the job has changed, and it says what it was
                    n=get('jobs',x);assert [dict(i,src='') for i in n['items']]==[dict(i,src='') for i in keep[x]['items']] and n['status']==keep[x]['status'] and n['no']==keep[x]['no'];assert [u['was'] for u in n['unlinked']]==[i['src'] for i,y in zip(keep[x]['items'],n['items']) if i['src']!=y['src']]
                assert rates(plain)=={} and rates(sized)=={} and rates(rev)=={} and rates(paid)=={},(rates(plain),rates(sized))
                assert rates(two)=={src(d):{'rate':100,'per':'piece','disc':0,'gst':'18'}} and rates(inch)[src(e)]['per']=='piece',rates(two)
                back=[json.loads(x) for x in (root/'config'/done['backup']).read_text().splitlines()];assert {r['id']:r['body'] for r in back if r['path']=='jobs'}=={x:keep[x] for x in (a,b,d,e,g,h)} and oct((root/'config'/done['backup']).stat().st_mode)[-3:]=='600'
                assert run()['jobs']==0
                # the same money, now after the delivery challan
                for p,x,n,amt,it in ((plain,a,4,400,'i3'),(sized,b,5,15000,'i1'),(two,d,10,1000,'i3'),(inch,e,8,320,'i1')):
                    assert says(bill(p,src(x),1,400,it),'only after it is on a delivery challan');send(p,x,n);due(p,src(x),amt,it)
                assert says(bill(plain,q0+':0',1,400),'billed from the job now')
                # the quotation can be changed now; what is on a proforma stays until that is canceled, then its job gets its own item too
                upd=lambda q,items,status=200:(lambda x:update('quotations',q,{'items':items,'revision':x.get('revision',0)+1,'versions':x.get('versions',[])+[{'rev':x.get('revision',0),'total':x.get('total',0),'items':x['items']}]},status))(get('quotations',q))
                p,q=project(ql('0',10,100,1000));x=from_quote(p,q,qty=10);upd(q,[ql('0',3,120,360,'i1')]);assert own(src(x)) and get('jobs',x)['items'][0]['item_id']=='i3'
                r=upd(q5,[ql('0',10,100,1000,'i2'),ql('1',5,200,1000,'i1')],400);assert says(r,'already billed for a job'),r;upd(q5,[ql('0',10,100,1000),ql('1',9,210,1890,'i1')])
                p,q=project(ql('0',10,100,1000));x=from_quote(p,q,qty=10);y=bill(p,q+':0',500);update('proformas',y,{'status':'Canceled'});assert own(src(x));send(p,x,10);due(p,src(x),1000)
                # a form that was open meanwhile still names the quotation: the item keeps its new name, and its rate
                was=src(d);update('jobs',d,{'items':[dict(get('jobs',d)['items'][0],src=q2+':0',location='Gate')]});assert src(d)==was and get('jobs',d)['items'][0]['location']=='Gate'

                # ---- what may be changed after work has started
                put('masters/user-roles/rows','ra',{'name':'Admin','status':'Active'});put('masters/user-roles/rows','rw',{'name':'Production','status':'Active'})
                pw='Work-pass-12345';salt='a'*32;hsh=hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex();V=['projects.jobs-in-progress','projects.jobs-master','projects.add-job']
                for u,ro in (('ua','ra'),('uw','rw')):put('masters/users/rows',u,{'name':u,'email':u+'@example.invalid','role_id':ro,'status':'Active','pw_salt':salt,'pw_hash':hsh,'allowed_views':None if u=='ua' else V})
                def who(u):x=Client(f'http://127.0.0.1:{port}/api/index.php');x.login(u+'@example.invalid',pw);return lambda j,items,status=200,**k:x.call('update',{'path':'jobs','id':j,'data':dict({'items':items},**k)},expected=status)
                adm,man=who('ua'),who('uw');P=lambda l,q,*st,**k:dict({'lid':l,'name':'','per':1,'qty':q,'note':'','width':'','height':'','unit':'','steps':list(st)},**k)
                def made(qty=10,*ps):
                    p,q=project(ql('0',50,100,5000));j=new('j');put('jobs',j,{'date':D,'project_id':p,'customer_id':'c1','status':'Pending','lid_seq':1,'items':[ty(1,type='Production',qty=qty,parts=list(ps) or [P('L1.1',qty,'Printing')],steps=['Printing'])]});return p,j
                def ask(f,j,how,text=None,**kw):   # how(item) changes the first item; text = why it is refused
                    I=get('jobs',j)['items'];how(I[0]);r=f(j,I,400 if text else 200,**kw)
                    if text:assert says(r,text),r
                def qty(n):
                    def f(i):
                        i['qty']=n
                        for x in i['parts']:x['qty']=n*x['per']
                    return f
                S=lambda **k:(lambda i:i.update(k));steps=lambda *s:(lambda i:i['parts'][0].update(steps=list(s)))
                p,j=made();ask(man,j,S(type='Readymade',parts=[],item_id='i1'));p,j=made()                                    # nothing started: everything
                put('job_assign',new('s'),{'job_id':j,'lid':'L1.1','stage':'Printing','qty':6,'completed':2,'closed':False,'date':D})
                ask(man,j,qty(5),'less than the 6');ask(man,j,S(item_id='i1'),'only an Admin can change the item');ask(man,j,steps('Printing','Laser'),'only an Admin can change its steps');ask(man,j,S(type='Readymade',parts=[]),'type can');ask(man,j,qty(6));ask(man,j,qty(10));ask(man,j,S(width='4',height='3',uom='Foot'));ask(man,j,S(width='',height='',uom='Nos'))
                ask(adm,j,qty(5),'less than the 6');ask(adm,j,S(item_id='i1'));ask(adm,j,S(item_id='i3'));ask(adm,j,steps('Printing','Laser'));ask(adm,j,steps('Laser'),'Printing was assigned meanwhile');ask(adm,j,S(type='Readymade',parts=[]),'Printing was assigned meanwhile');r=adm(j,[ty(2,qty=1)],400);assert says(r,'Printing was assigned meanwhile'),r;r=man(j,[ty(2,qty=1)],400);assert says(r,'it can\'t be removed'),r
                ask(adm,j,lambda i:i['parts'].append(P('L1.2',10,'Cutting',name='Back')) or i['parts'][0].update(name='Front'));ask(adm,j,lambda i:i['parts'].pop());r=adm(j,get('jobs',j)['items']+[ty(2,qty=1)]);assert len(get('jobs',j)['items'])==2
                put('qc',new('c'),{'job_id':j,'lid':'L1','passed':4,'hold':1,'failed':0,'date':D})
                ask(man,j,steps('Printing'),'Quality Check has started');ask(man,j,lambda i:i['parts'].append(P('L1.3',10,'Cutting',name='Back')) or i['parts'][0].update(name='Front'),'Quality Check has started');ask(adm,j,S(width='5',height='2',uom='Foot'))
                send(p,j,4);ask(adm,j,steps('Printing'),'Quality Check has started');ask(adm,j,lambda i:i['parts'].append(P('L1.3',10,'Cutting',name='Back')) or i['parts'][0].update(name='Front'),'Quality Check has started');ask(adm,j,S(type='Readymade',parts=[]),'type can');ask(adm,j,qty(5),'less than the 6');r=adm(j,get('jobs',j)['items'][1:],400);assert says(r,'it can\'t be removed'),r
                ask(man,j,S(width='6',height='2',uom='Foot'),'only an Admin can change its size');ask(adm,j,S(width='',height='',uom='Nos'));ask(adm,j,qty(12));ask(man,j,qty(11))
                bill(p,src(j),400);ask(adm,j,S(item_id='i1'),'on a proforma invoice');ask(adm,j,S(description='Lit',location='Gate'));ask(adm,j,qty(13))
                # completed, canceled, and what the View shows
                update('jobs',j,{'status':'Completed'});ask(man,j,qty(14),'Only an Admin can change a completed job');ask(adm,j,qty(14));
                p2,j2=made();update('jobs',j2,{'status':'Canceled'});ask(adm,j2,qty(3),'A canceled job can')
                E=get('jobs',j)['edits'];assert E[-1]['by']=='ua' and E[-1]['what']==['Standee: Quantity 13 to 14'] and any('Description empty to Lit' in w for x in E for w in x['what']) and any(w=='Standee: Item Standee to Front Sign Board' for x in E for w in x['what']) and any('Standee added, quantity 1' in w for x in E for w in x['what']),E
                n=len(E);update('jobs',j,{'status':'In Progress','edits':[],'unlinked':[{'was':'x','now':'y','lid':'L1'}]});g=get('jobs',j);assert len(g['edits'])==n and 'unlinked' not in g
                # a step that is assigned, with nothing done yet: an Admin may take it off, when the form asked about it
                p,j=made();put('masters/vendors/rows','v1',{'name':'Bright Signs','status':'Active'});A=new('s');asg=lambda i,st,q,**k:put('job_assign',i,dict({'job_id':j,'lid':'L1.1','stage':st,'qty':q,'completed':0,'closed':False,'date':D,'vendor_id':'v1'},**k));there=lambda i:any(True for _ in [c.call('get&path=job_assign&id='+i).get('data')] if _)
                asg(A,'Printing',6);B=new('s');asg(B,'Printing',4)
                ask(man,j,steps('Laser'),'only an Admin can change its steps');ask(adm,j,steps('Laser'),'was assigned meanwhile');assert there(A)
                wo=lambda st,q=6:older('work_orders','w9',{'no':'WO-9','status':st,'vendor_id':'v1','lines':[{'kind':'job_assign','source_id':A,'assignment_key':'job_assign:'+A+':v1','quantity':q,'cancelled':6-q}]});wo('Issued');K=['L1.1|Printing']
                ask(adm,j,steps('Laser'),'on Work Order WO-9. Cancel or revise',drop_steps=K);assert there(A) and there(B);wo('Issued',0);update('job_assign',B,{'completed':1});ask(adm,j,steps('Laser'),'work was entered in Printing meanwhile',drop_steps=K);assert there(A);update('job_assign',B,{'completed':0})
                ask(adm,j,steps('Laser'),drop_steps=K);g=get('jobs',j);assert not there(A) and not there(B) and 'drop_steps' not in g and g['items'][0]['parts'][0]['steps']==['Laser'] and g['edits'][-1]['what'][-1]=='Standee: Printing taken off, it was assigned to Bright Signs (6), Bright Signs (4)',g['edits']
                ask(adm,j,steps('Laser','Printing'));C=new('s');asg(C,'Printing',10);put('qc',new('c'),{'job_id':j,'lid':'L1','passed':1,'hold':0,'failed':0,'date':D});send(p,j,1);ask(adm,j,steps('Laser'),'Quality Check has started',drop_steps=K);assert there(C)
                # as long as no challan has the item, an Admin changes all of it, also after its steps are completed and Quality Check is done (owner, 29/12/2026)
                put('masters/machines/rows','h1',{'name':'Laser 1','status':'Active'});qcs=lambda j:[r for r in map(lambda x:json.loads(x[0]),sql("SELECT body FROM umang_documents WHERE collection_path='qc'")) if r['job_id']==j];what=lambda j:get('jobs',j)['edits'][-1]['what']
                def ready(n=3,q=3,hold=0):   # Laser on two parts and Cutting on one, all completed and checked
                    global_=made(q,P('L1.1',q,'Laser',name='Front'),P('L1.2',q,'Laser','Cutting',name='Back'));p,j=global_;ids=[]
                    for l,s in (('L1.1','Laser'),('L1.2','Laser'),('L1.2','Cutting')):ids.append(new('s'));put('job_assign',ids[-1],{'job_id':j,'lid':l,'stage':s,'qty':q,'completed':q,'closed':True,'machine_id':'h1','date':D})
                    put('qc',new('c'),{'job_id':j,'lid':'L1','passed':n,'hold':hold,'date':'2026-12-28','by':'uw'});update('jobs',j,{'status':'Completed'});return p,j,ids
                part=lambda n,**k:(lambda i:i['parts'][n].update(**k));Q='L1|#qc|3';L1=['L1.1|Laser','L1.1|Laser|3']
                # name, size, unit, text of the item and of its parts, pieces, and a smaller quantity: nothing that is completed goes
                p,j,(a1,a2,a3)=ready();ask(adm,j,S(item_id='i1',width='4',height='3',uom='Foot',description='Lit',location='Gate'));ask(adm,j,part(0,name='Face',width='9',height='9',unit='Inch',pcs=2));ask(adm,j,qty(2));ask(adm,j,qty(3));ask(adm,j,qty(5));assert len(qcs(j))==1 and there(a1) and there(a2) and there(a3)
                # everybody else as before
                update('jobs',j,{'status':'In Progress'});ask(man,j,part(1,steps=['Laser']),'Quality Check has started');ask(man,j,S(item_id='i3'),'only an Admin');ask(man,j,S(type='Readymade',parts=[]),'type can')
                # a completed step is taken off: only when the form asked about just this quantity. What is left is ready, so Quality Check stays
                p,j,(a1,a2,a3)=ready();ask(adm,j,part(1,steps=['Laser']),'Cutting was assigned meanwhile');ask(adm,j,part(1,steps=['Laser']),'work was entered in Cutting meanwhile',drop_steps=['L1.2|Cutting']);ask(adm,j,part(1,steps=['Laser']),'work was entered in Cutting meanwhile',drop_steps=['L1.2|Cutting','L1.2|Cutting|2']);assert there(a3)
                ask(adm,j,part(1,steps=['Laser']),drop_steps=['L1.2|Cutting','L1.2|Cutting|3']);assert not there(a3) and there(a1) and there(a2) and len(qcs(j))==1 and what(j)[-1]=='Standee: Cutting taken off, it was assigned to Laser 1 (3, 3 completed)',what(j)
                # ticked again (or another step, or another part): less is ready than was checked, so Quality Check goes, and only when the form asked
                for how in (part(1,steps=['Laser','Cutting']),part(0,steps=['Laser','Printing']),lambda i:i['parts'].append(P('L1.3',3,'Printing',name='Lamp'))):
                    p,j,_=ready(2,3,1);ask(adm,j,part(1,steps=['Laser']),drop_steps=['L1.2|Cutting','L1.2|Cutting|3']);ask(adm,j,how,'Quality Check was entered meanwhile');ask(adm,j,how,'Quality Check was entered meanwhile',drop_steps=['L1|#qc|2']);assert len(qcs(j))==1;ask(adm,j,how,drop_steps=[Q]);assert not qcs(j) and what(j)[-1]=='Standee: Quality Check taken back (2 passed, 1 on hold on 28/12/2026 by uw)',what(j)
                # a completed step is made again: it stays in the job, its assignment goes, and Quality Check with it
                p,j,(a1,a2,a3)=ready();no=lambda i:None;ask(adm,j,no,'Quality Check was entered',drop_steps=L1);assert there(a1);ask(adm,j,no,'work was entered in Laser',drop_steps=L1[:1]+[Q]);ask(adm,j,no,drop_steps=L1+[Q]);assert not there(a1) and there(a2) and there(a3) and not qcs(j) and get('jobs',j)['items'][0]['parts'][0]['steps']==['Laser'] and 'Standee: Laser to be made again, it was assigned to Laser 1 (3, 3 completed)' in what(j),what(j)
                p,j,(a1,a2,a3)=ready();older('work_orders','w7',{'no':'WO-7','status':'Issued','vendor_id':'v1','lines':[{'kind':'job_assign','source_id':a1,'assignment_key':'k','quantity':3}]});ask(adm,j,part(0,note='x'),'Laser is done on Work Order WO-7',drop_steps=L1+[Q]);update('jobs',j,{'status':'In Progress'});ask(man,j,part(0,note='x'),'stays as it is',drop_steps=L1+[Q]);send(p,j,1);ask(adm,j,part(1,note='x'),'a delivery challan is made for it, so Laser stays',drop_steps=['L1.2|Laser','L1.2|Laser|3',Q]);assert there(a2) and len(qcs(j))==1
                # only a part of it was checked, and as much is still ready: it stays; another item of the job is never touched
                p,j,(a1,a2,a3)=ready(1);update('job_assign',a1,{'completed':1,'closed':False});ask(adm,j,part(1,steps=['Laser']),drop_steps=['L1.2|Cutting','L1.2|Cutting|3']);assert len(qcs(j))==1;ask(adm,j,part(1,steps=['Laser','Cutting']),'Quality Check was entered');I=get('jobs',j)['items'];adm(j,I+[ty(2,type='Production',qty=1,parts=[P('L2.1',1,'Printing')],steps=['Printing'])]);put('qc',new('c'),{'job_id':j,'lid':'L2','passed':1,'hold':0,'date':D});ask(adm,j,part(1,steps=['Laser','Cutting']),drop_steps=['L1|#qc|1']);assert [r['lid'] for r in qcs(j)]==['L2']
                # a part goes with its completed work; the other type; the whole item
                p,j,(a1,a2,a3)=ready();ask(adm,j,lambda i:i['parts'].pop(0),drop_steps=L1);assert not there(a1) and there(a2) and len(qcs(j))==1 and [x['lid'] for x in get('jobs',j)['items'][0]['parts']]==['L1.2']
                p,j,(a1,a2,a3)=ready();U3=L1+['L1.2|Laser','L1.2|Laser|3','L1.2|Cutting','L1.2|Cutting|3'];ask(adm,j,S(type='Readymade',parts=[],steps=[]),drop_steps=U3);assert not there(a1) and not there(a3) and len(qcs(j))==1;ask(adm,j,S(type='Production',parts=[P('L1.3',3,'Laser')]),'Quality Check was entered');ask(adm,j,S(type='Production',parts=[P('L1.3',3,'Laser')]),drop_steps=[Q]);assert not qcs(j)
                p,j,(a1,a2,a3)=ready();adm(j,get('jobs',j)['items']+[ty(2,qty=1)]);rest=get('jobs',j)['items'][1:];r=adm(j,rest,400,drop_steps=U3);assert says(r,'Quality Check was entered'),r;assert there(a1);adm(j,rest,drop_steps=U3+[Q]);assert not there(a1) and not there(a2) and not qcs(j) and 'Standee removed' in what(j) and [x['lid'] for x in get('jobs',j)['items']]==['L2'],what(j)
                # work that is given and not finished still holds the quantity, unless its step goes in the same save
                p,j,(a1,a2,a3)=ready();update('job_assign',a1,{'completed':1,'closed':False});ask(adm,j,qty(2),'less than the 3');ask(adm,j,lambda i:(qty(2)(i),i['parts'][0].update(steps=['Printing'])),drop_steps=['L1.1|Laser','L1.1|Laser|1',Q]);assert get('jobs',j)['items'][0]['qty']==2
                # on a Work Order: completed or not, it stays; on a proforma: item and size stay
                p,j,(a1,a2,a3)=ready();older('work_orders','w8',{'no':'WO-8','status':'Issued','vendor_id':'v1','lines':[{'kind':'job_assign','source_id':a3,'assignment_key':'k','quantity':3}]});ask(adm,j,part(1,steps=['Laser']),'Cutting is done on Work Order WO-8, so this step',drop_steps=U3);r=adm(j,[ty(2,qty=1)],400,drop_steps=U3+[Q]);assert says(r,'Cutting is done on Work Order WO-8') and there(a1) and len(qcs(j))==1,r
                # a challan has it: as it always was, for an Admin too
                p,j,(a1,a2,a3)=ready();send(p,j,1);ask(adm,j,part(1,steps=['Laser']),'Quality Check has started',drop_steps=['L1.2|Cutting','L1.2|Cutting|3',Q]);ask(adm,j,part(0,steps=['Laser','Printing']),'Quality Check has started',drop_steps=[Q]);r=adm(j,[ty(2,qty=1)],400,drop_steps=U3+[Q]);assert says(r,'it can\'t be removed') and there(a1) and len(qcs(j))==1,r
                # nothing started: a removed row does not read as a change of the others
                p,_=project(ql('0',9,100,900));j,_s=typed(p,dict(qty=1),dict(qty=2,item_id='i1'));I=get('jobs',j)['items'];adm(j,[dict(I[1],lid='L1')]);assert get('jobs',j)['edits'][-1]['what']==['Standee removed'],get('jobs',j)['edits']
                print('Edit Job until the delivery challan passed: completed steps, Quality Check, parts, type and item go only when the form asked, a Work Order and a challan hold.');print('Older jobs and Edit Job passed: own items with the same money, backup, billed ones stay, quotation free, and what may change at each step for an Admin and for others.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
