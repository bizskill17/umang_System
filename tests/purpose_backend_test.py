"""Purpose of a project (owner, 26/12/2026): Sample, Warranty and Charity are free of cost: approved by one of three people, never billed, closed without a bill. Works on an isolated SQLite store."""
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

                U=lambda i,n,**k:put('masters/users/rows',i,dict({'name':n,'email':i+'@example.invalid','status':'Active','pw_salt':'a'*32,'pw_hash':'b'*64},**k))
                U('a1','Amit Jain');U('a2',' ankit  JAIN ');U('a3','Vikash Jain');U('a4','Somebody Else');U('a5','Amit Jain',status='Inactive')
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='user-name-v1'");db.commit();db.close();put('masters/uom/rows','n1',{'name':'Nos','status':'Active'})
                x=get('masters/users/rows','a3');assert x['name']=='Bikash Jain' and x['email']=='a3@example.invalid' and x['status']=='Active',x
                assert get('masters/users/rows','a4')['name']=='Somebody Else'
                U('a6','Vikash Jain');put('masters/uom/rows','n2',{'name':'Set','status':'Active'});assert get('masters/users/rows','a6')['name']=='Vikash Jain'   # once only
                P=lambda id,status=200,**k:put('projects',id,dict({'no':'26-27/'+id,'customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','quotation_id':'','owner':'x'},**k),status)
                # who approved it
                assert says(P('n0',400,purpose='Sample'),'Choose who approved');assert says(P('n0',400,purpose='Charity',approved_by='a4'),'Choose who approved');assert says(P('n0',400,purpose='Charity',approved_by='a5'),'Choose who approved');assert says(P('n0',400,purpose='Gift',approved_by='a1'),'Choose the purpose')
                for i,a in (('n1','a1'),('n2','a2'),('n3','a3')):P(i,purpose='Warranty',approved_by=a,purpose_log=[{'to':'x'}]);g=get('projects',i);assert g['approved_by']==a and [(e['from'],e['to'],e['by1']) for e in g['purpose_log']]==[('','Warranty',a)]
                P('n4',purpose='Regular',approved_by='a1');assert get('projects','n4')['approved_by']=='' and 'purpose_log' not in get('projects','n4');P('n5');update('projects','n5',{'remarks':'x'});assert 'purpose_log' not in get('projects','n5')
                update('projects','n1',{'remarks':'x','purpose_log':[]});assert len(get('projects','n1')['purpose_log'])==1
                # one that is free of cost is never billed: bill, advance, tax invoice
                p,q=project(ql('0',10,100,1000),fee);j,(s1,)=typed(p,dict(qty=10));x=send(p,j,4);foc=lambda p,**k:update('projects',p,dict({'purpose':'Sample','approved_by':'a1'},**k))
                assert says(update('projects',p,{'purpose':'Sample'},400),'Choose who approved');foc(p)
                assert says(bill(p,s1,100,400),'billing is not required') and says(bill(p,q+':9',100,400,'i2'),'billing is not required')
                r=put('proformas',new('b'),dict(body(p,[]),type='Advance',subtotal=100,gst=18,total=118),400);assert says(r,'billing is not required'),r
                r=put('invoices',new('i'),{'no':'T-1','date':D,'project_id':p,'customer_id':'c1','before':100,'gst':18,'after':118,'bill_type':'Full'},400);assert says(r,'billing is not required'),r
                # back to Regular: what is delivered can be billed; then it can't be made free of cost any more
                update('projects',p,{'purpose':'Regular'});g=get('projects',p);assert g['approved_by']=='' and [(e['from'],e['to']) for e in g['purpose_log']]==[('Regular','Sample'),('Sample','Regular')]
                b=due(p,s1,400);r=update('projects',p,{'purpose':'Charity','approved_by':'a1'},400);assert says(r,'is made for this project. Cancel it first'),r;update('proformas',b,{'status':'Canceled'});foc(p);update('projects',p,{'purpose':'Regular'})
                b=due(p,s1,400);post(b);assert says(update('projects',p,{'purpose':'Charity','approved_by':'a1'},400),'Cancel it first')
                # goods that come back: no rate is asked and no credit note is made
                p,q=project(fee);j,(s1,)=typed(p,dict(qty=10));x=send(p,j,4);foc(p);r=credit(cmd='return',dispatch_id=x,outcome='Credit',items=[{'job_id':j,'lid':'L1','qty':1}]);assert not r['notes'] and not r['by_hand'],r
                assert says(update('projects',p,{'purpose':'Regular'},400),'Cancel that return')
                # Cancel Order: only the quantities count
                p,q=project(ql('0',10,100,1000),fee);older('quotations',q,quote(p,[ql('0',10,100,1000),fee],status='Pending Checking'));j,(s1,)=typed(p,dict(qty=10));x=send(p,j,4);foc(p)
                assert says(credit(cmd='cancel_order',project_id=p,status=400,lines={s1:{'qty':3,'charge':'0'}}),'already delivered')
                r=credit(cmd='cancel_order',project_id=p,lines={s1:{'qty':4,'charge':'0'}});assert r['final'] and not r['notes'] and get('projects',p)['status']=='Canceled' and get('jobs',j)['items'][0]['qty']==4,r
                assert says(update('projects',p,{'purpose':'Regular'},400),'order is canceled')
                # Demo: approved and never billed like the others; its challan needs remarks, here too and not only in the form
                assert says(P('n6',400,purpose='Demo'),'Choose who approved this Demo project')
                p,q=project(ql('0',10,100,1000));j,(s1,)=typed(p,dict(qty=10));x0=send(p,j,1);update('projects',p,{'purpose':'Demo','approved_by':'a2'});assert get('projects',p)['purpose']=='Demo'
                assert says(bill(p,s1,100,400),'billing is not required')
                D1=lambda status=200,**k:put('dispatches',new('x'),dict({'project_id':p,'customer_id':'c1','date':D,'items':[{'job_id':j,'lid':'L1','qty':1}]},**k),status)
                for k in ({},{'remarks':''},{'remarks':'  '}):assert says(D1(400,**k),'required for a Demo project'),k
                x='x'+str(count[0]+1);D1(remarks='To be shown for ten days');assert get('dispatches',x)['remarks']=='To be shown for ten days'
                assert says(update('dispatches',x,{'remarks':''},400),'required for a Demo project');update('dispatches',x,{'remarks':'Shown'});update('dispatches',x0,{'delivered_by':'u7'})   # the one saved before it was a Demo may stay without
                update('projects',p,{'purpose':'Regular'});D1();b=due(p,s1,300)   # bought after all: what is delivered is billed, and remarks are optional again
                p,q=project();j,(s1,)=typed(p,dict(qty=2));foc(p);send(p,j,1)   # Sample: no remarks needed
                # a Regular order still asks for its rates and charges
                p,q=project(fee);j,(s1,)=typed(p,dict(qty=10));assert says(credit(cmd='cancel_order',project_id=p,status=400,lines={s1:{'qty':4,'charge':'0'},q+':9':{'charge':'0'}}),'has no rate yet')
                print('Purpose passed: three people approve, never billed, back to Regular, Demo with remarks on its challan, returns and Cancel Order without a value, name of a user put right once.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
