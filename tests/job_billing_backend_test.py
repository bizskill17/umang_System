"""Bills of jobs that have no link with a quotation (owner, 26/12/2026: "No link with quotation"): the rare cases. Goods that were billed from a quotation before that day, the unit of a rate,
returns for credit, canceled orders, and who is sent the rates. Works on an isolated SQLite store; never accesses production."""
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

                # ---- goods that were billed from the quotation, without a job: a job typed later is not billed for them again
                p,q=project(ql('0',10,100,1000));first=new('b');older('proformas',first,body(p,[(q+':0',600,'i3',6)]))
                j,(s,)=typed(p,dict(qty=10));send(p,j,10);assert says(bill(p,q+':0',1,400),'more than what is left');last=due(p,s,400)
                assert (post(first),post(last))==('Part','Full')
                # its older job was canceled, or made smaller, after the bill
                p,q=project(ql('0',10,100,1000));o=from_quote(p,q,qty=10);bill(p,q+':0',1000);update('jobs',o,{'status':'Canceled'});j,(s,)=typed(p,dict(qty=10));x=send(p,j,10);due(p,s,0)
                r=credit(cmd='return',dispatch_id=x,outcome='Credit',items=[{'job_id':j,'lid':'L1','qty':1}]);assert r['by_hand'] and not r['notes'],r   # they stand on the invoice under the quotation, so the credit note is made there
                p,q=project(ql('0',10,100,1000));o=from_quote(p,q,qty=10);bill(p,q+':0',1000);update('jobs',o,{'items':[dict(get('jobs',o)['items'][0],qty=4)]});j,(s,)=typed(p,dict(qty=6));send(p,j,6);due(p,s,0);assert says(bill(p,q+':0',1,400),'more than what is left')
                # that money counts for the oldest job first; another item, or the same one in another project, is not touched
                p,q=project(ql('0',10,100,1000),ql('1',5,200,1000,'i1'));older('proformas',new('b'),body(p,[(q+':0',700,'i3',7)]));a,(sa,)=typed(p,dict(qty=5));b,(sb,sc)=typed(p,dict(qty=5),dict(qty=5,item_id='i1'));send(p,a,5);send(p,b,5,5);due(p,sa,0);due(p,sb,300);due(p,sc,1000,'i1')

                # ---- the rate of the quotation is taken only in its own unit; one per Sq. Ft also for an item with a size
                p,q=project(ql('0',200,12,2400,'i2',uom='Sq. Ft'),ql('1',5,900,4500,uom='Set'));j,S=typed(p,dict(item_id='i2',width='10',height='4',uom='Foot',qty=5),dict(qty=20),dict(qty=2,uom='set'));send(p,j,5,20,2);due(p,S[0],2400,'i2');assert says(bill(p,S[1],1,400),'Fill the rate');due(p,S[2],1800)

                # ---- 3 of 4 are billed and posted, 1 comes back for credit: the fourth can still be billed when it goes out
                p,q=project(ql('0',4,100,400));j,(s,)=typed(p,dict(qty=4));x=send(p,j,3);b=due(p,s,300);assert post(b)=='Part'
                r=credit(cmd='return',dispatch_id=x,outcome='Credit',items=[{'job_id':j,'lid':'L1','qty':1}]);assert len(r['notes'])==1 and not r['by_hand'],r;assert says(bill(p,s,1,400),'delivery challan');send(p,j,1);assert post(due(p,s,100))=='Full'

                # ---- without a rate a credit or a canceled order can't be worked out. What was never made and has no rate is left out of the bill
                p,q=project(fee);j,S=typed(p,dict(qty=10),dict(qty=3,item_id='i1'));x=send(p,j,4);r=credit(cmd='return',dispatch_id=x,outcome='Credit',items=[{'job_id':j,'lid':'L1','qty':1}],status=400);assert says(r,'Standee has no rate yet'),r
                stop=lambda st=200:credit(cmd='cancel_order',project_id=p,status=st,lines={q+':9':{'charge':'0'},S[0]:{'qty':6,'charge':'600'},S[1]:{'qty':0,'charge':'0'}});r=stop(400);assert says(r,'Standee has no rate yet'),r
                put('project_rates',p,{'rates':{S[0]:{'rate':'100','per':'piece','gst':'18'}}});r=stop();assert not r['final'],r
                assert says(put('project_rates',p,{'rates':{S[1]:{'rate':'5','per':'piece','gst':'18'}}},400),'not there any more') and [(x['src'],x['qty']) for x in get('jobs',j)['items']]==[(S[0],6)]
                # nothing is added to a canceled order; a text can still be changed
                I=get('jobs',j)['items'];no=lambda r:says(r,'This order is canceled');assert no(update('jobs',j,{'items':I+[ty(2,item_id='i1')]},400)) and no(update('jobs',j,{'items':[dict(I[0],qty=7)]},400)) and no(put('jobs','jx',{'date':D,'project_id':p,'customer_id':'c1','status':'Pending','items':[ty(1)]},400));update('jobs',j,{'items':[dict(I[0],location='Lobby')]})
                send(p,j,2);assert post(due(p,S[0],600))=='Full'

                # ---- while the quotation is revised nobody knows the rate: a job that is billed in part can be changed, only what is billed stays
                p,q=project(ql('0',10,100,1000));j,(s,)=typed(p,dict(qty=10));send(p,j,5);bill(p,s,500,qty=5);older('quotations',q,quote(p,[ql('0',10,100,1000)],status='Pending Checking',revision=1));I=lambda **k:[dict(get('jobs',j)['items'][0],**k)]
                for k in [dict(location='Lobby'),dict(qty=12),dict(qty=8)]:update('jobs',j,{'items':I(**k)})
                update('jobs',j,{'items':I()+[ty(2,item_id='i1')]})
                for k in [dict(qty=4),dict(uom='Set'),dict(width='2',height='3',uom='Foot')]:assert says(update('jobs',j,{'items':I(**k)},400),'below that'),k

                # ---- an order that was canceled before the change: its 4 delivered pieces are still billed from the quotation
                p,q=project(ql('0',10,100,1000));o=from_quote(p,q,qty=4);send(p,o,4);b=get('jobs',o);older('jobs',o,dict(b,status='Completed',short_close={'at':D,'by':'u7','items':b['items']}));older('bill_waivers',new('w'),{'project_id':p,'src':q+':0','base':600,'kind':'cancel','ref_id':p,'reason':'Order canceled','status':'Active','by':'u7'})
                older('projects',p,dict(get('projects',p),order_canceled={'date':D,'by':'u7','reason':'r','at':D}));assert says(bill(p,q+':0',401,400),'more than what is left');assert post(bill(p,q+':0',400))=='Full'

                # ---- a person who sees only their own projects is sent the rates of those they run, and a designer never
                salt='ab'*16;pw='Pass-Word-1';put('masters/user-roles/rows','emp',{'name':'Employee'});p,q=project(ql('0',4,100,400));other,_=project(ql('0',4,100,400));update('projects',p,{'controller':'k1'})
                for u,n in [('k1','Kiran'),('d1','Divya')]:put('masters/users/rows',u,{'name':n,'email':u+'@example.invalid','role_id':'emp','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':['projects.in-progress','design.pending-jobs']})
                put('designs','dd',{'no':'DSN-1','project_id':p,'customer_id':'c1','designer':'d1','due':'2027-01-10','approval_required':True,'lines':[{'item_id':'i1','description':'Board','location':'','width':10,'height':3,'uom':'Foot','qty':2}]})
                for x in (p,other):j,(s,)=typed(x,dict(qty=4));put('project_rates',x,{'rates':{s:{'rate':'90','per':'piece','gst':'18'}}})
                for name,want in [('Kiran',[p]),('Divya',[])]:
                    e=Client(c.base);e.login(name,pw);assert [x['id'] for x in e.call('list&path=project_rates')['docs']]==want and [x['id'] for x in e.call('batch&paths=project_rates&vers=')['lists']['project_rates']]==want and [e.call('get&path=project_rates&id='+x)['exists'] for x in (p,other)]==[bool(want),False],name
                    assert p in {x['id'] for x in e.call('list&path=projects')['docs']}
                print('Bills of jobs passed: goods billed earlier from a quotation, units of a rate, credit after a return, canceled orders, changes while a quotation is revised, and who is sent the rates.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
