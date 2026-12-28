"""Isolated vendor finance tests. No production credentials or data are used."""
import os,json,tempfile,shutil,socket,subprocess,time,uuid,concurrent.futures
from pathlib import Path
from backend_test import Client,ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]
def main():
 with tempfile.TemporaryDirectory(prefix='umang-work-order-') as tmp:
  root=Path(tmp);web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
  config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
  (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
  with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
  env=dict(os.environ,PHP_CLI_SERVER_WORKERS='4')
  with open(root/'php.log','wb') as log:
   server=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log,env=env,start_new_session=True)
   try:
    for _ in range(100):
     try:
      with socket.create_connection(('127.0.0.1',port),timeout=.2):break
     except OSError:time.sleep(.05)
    c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
    def put(path,id,data):return c.call('set',{'path':path,'id':id,'data':data})
    def rows(path):return [dict(r['data'],id=r['id']) for r in c.call('list&path='+path)['docs']]
    def command(cmd,data=None,status=200,request=None,client=None):
     return (client or c).call('workorder',dict(dict(command=cmd,vendor_id='v1',firm_id='f1',date='2026-10-28',advance_ok=True,request_id=request or uuid.uuid4().hex),**(data or {})),expected=status)
    for v in ['v1','v2']:put('masters/vendors/rows',v,{'name':v,'status':'Active'})
    for f in ['f1','f2']:put('masters/firm/rows',f,{'name':f,'status':'Active'})
    put('projects','p1',{'no':'P1','firm_id':'f1','customer_id':'c1','status':'In Progress'})
    for i in range(1,10):put('designs','d'+str(i),{'no':'D'+str(i),'project_id':'p1','vendor_id':'v1','count':1,'status':'In Progress','date':'2026-10-28','due':'2026-11-01'})
    def order(ids,rate='100',**extra):return dict(lines=[dict(kind='designs',source_id=i,rate=rate,gst_pct='0') for i in ids],status='Issued',tax_mode='None',round_off='0',**extra)
    w1=command('save_order',order(['d1','d2']))['id'];w2=command('save_order',order(['d3'],'300'))['id']
    assert rows('work_orders')[0]['no'].startswith('WO-26/27-')
    command('save_order',order(['d1']),400)
    command('save_order',dict(order(['d4']),tax_mode='None',lines=[dict(kind='designs',source_id='d4',rate='100',gst_pct='18')]),400)
    tax=command('save_order',dict(order(['d4']),tax_mode='CGST/SGST',lines=[dict(kind='designs',source_id='d4',rate='100',gst_pct='18')]))['id']
    assert next(w for w in rows('work_orders') if w['id']==tax)['total_cents']==11800
    unpriced=command('save_order',order(['d5'],''))['id']
    req=uuid.uuid4().hex;payload=dict(amount='250',mode='UPI',account='Bank',reference='P1',allocations=[dict(work_order_id=w1,amount='100')])
    p1=command('payment',payload,request=req)['id'];assert command('payment',payload,request=req)['id']==p1
    assert len(rows('vendor_payments'))==1
    command('payment',dict(payload,amount='251'),400,request=req)
    command('allocate',{'allocations':[dict(payment_id=p1,work_order_id=unpriced,amount='1')],'advance_ok':False},400) # paying before work is accepted must be confirmed as an advance
    command('allocate',{'allocations':[dict(payment_id=p1,work_order_id=w1,amount='101')]},400)
    command('allocate',{'allocations':[dict(payment_id=p1,work_order_id=w2,amount='151')]},400)
    command('allocate',{'allocations':[dict(payment_id=p1,work_order_id=w1,amount='100'),dict(payment_id=p1,work_order_id=w2,amount='50')]})
    total=rows('finance_events')[-1] # Verify actual sums, independent of random event ID ordering.
    active=[a for a in rows('vendor_allocations') if a['status']=='Active'];assert sum(a['amount_cents'] for a in active if a['work_order_id']==w1)==20000
    # Excess payment: allocate only the remaining due, leaving an available advance.
    p2=command('payment',dict(amount='400',mode='Bank Transfer',account='Bank',allocations=[dict(work_order_id=w2,amount='250')]))['id']
    r=command('refund',dict(payment_id=p2,amount='20',reference='REF',account='Bank'))['id']
    command('refund',dict(payment_id=p2,amount='131'),400)
    command('reverse_payment',dict(id=p2,reason='Correction'),400)
    command('reverse_refund',dict(id=r,reason='Refund corrected'))
    command('save_order',order(['d1','d2'],'50',id=w1),400)
    command('save_order',dict(order(['d1','d2'],'50',id=w1),release_surplus=True))
    assert len([v for v in rows('work_order_versions') if v['work_order_id']==w1])==2
    assert sum(a['amount_cents'] for a in rows('vendor_allocations') if a['status']=='Active' and a['work_order_id']==w1)==10000
    command('cancel_order',dict(id=w1,reason='Scope cancelled'))
    assert not [a for a in rows('vendor_allocations') if a['status']=='Active' and a['work_order_id']==w1]
    command('reverse_payment',dict(id=p2,reason='Wrong transaction'))
    assert next(p for p in rows('vendor_payments') if p['id']==p2)['status']=='Reversed'
    # Reassignment creates a new vendor-specific obligation without changing the original document.
    c.call('update',{'path':'designs','id':'d3','data':{'vendor_id':'v2'}})
    alt=dict(order(['d3']),vendor_id='v2');command('save_order',alt)
    command('save_order',dict(order(['d6']),firm_id='f2'),400)
    # Direct mutations cannot bypass the financial transaction engine.
    c.call('update',{'path':'vendor_payments','id':p1,'data':{'amount_cents':999999}},expected=403)
    c.call('delete',{'path':'work_orders','id':w2},expected=403)
    put('projects','p2',{'no':'P2','firm_id':'f1','status':'In Progress','outsource':'Yes','outsource_to':'','vendor_id':'v1'})
    command('save_order',dict(order(['d9']),lines=[dict(kind='projects',source_id='p2',rate='50',gst_pct='0')]))
    # A project sheet keeps its vendors in a list (vendor_ids) and its jobs as a list too.
    put('projects','p3',{'no':'P3','firm_id':'f1','status':'In Progress','outsource':'Yes','vendor_ids':['v1'],'outsource_job':['Printing','Laser']})
    command('save_order',dict(order(['d9']),lines=[dict(kind='projects',source_id='p3',rate='50',gst_pct='0')]))
    # Document preparation permission does not grant cash/payment permission.
    import hashlib
    salt='0123456789abcdef0123456789abcdef';pw='WorkOrderEmployee123'
    put('masters/users/rows','wo-employee',{'name':'WO Employee','email':'wo@example.invalid','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':['outsource.work-orders']})
    employee=Client(c.base);employee.login('WO Employee',pw)
    command('save_order',order(['d8']),client=employee)
    command('payment',dict(amount='5',mode='Cash',account='Cash'),403,client=employee)
    # Concurrent allocations from different sessions cannot spend the same advance twice.
    race_order=command('save_order',order(['d7'],'100'))['id'];race_payment=command('payment',dict(amount='30',mode='Cash',account='Cash'))['id']
    clients=[Client(c.base),Client(c.base)]
    for client in clients:client.login()
    def race(client):
     data=dict(command='allocate',vendor_id='v1',firm_id='f1',date='2026-10-28',request_id=uuid.uuid4().hex,advance_ok=True,allocations=[dict(payment_id=race_payment,work_order_id=race_order,amount='20')])
     try:client.call('workorder',data);return True
     except AssertionError as e:
      assert 'insufficient available advance' in str(e),str(e);return False
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:results=list(pool.map(race,clients))
    assert sum(results)==1,results
    assert sum(a['amount_cents'] for a in rows('vendor_allocations') if a['payment_id']==race_payment and a['status']=='Active')==2000
    # Sizes, area rate, other charges, part of a quantity cancelled, and the lock after the vendor's invoice.
    put('masters/part-names/rows','i1',{'name':'Glow Sign Board','status':'Active'});put('masters/part-names/rows','i2',{'name':'Flex Banner','status':'Active'})
    put('quotations','qz',{'no':'UC-9','customer_id':'c1','firm_id':'f1','project_id':'p1','status':'Approved','items':[{'lk':'0','item_id':'i1','qty':'100','uom':'Foot'}]})
    it=lambda n,i,w,h,u,q,**k:dict(dict(lid='L%d'%n,type='Production',src='',item_id=i,description='Row %d'%n,location='Site %d'%n,width=w,height=h,uom=u,qty=q,steps=['Printing'],parts=[{'lid':'L%d.1'%n,'name':'','per':1,'qty':q,'steps':['Printing']}]),**k)
    put('jobs','jz',{'project_id':'p1','quotation_id':'qz','customer_id':'c1','status':'Pending','lid_seq':4,'items':[it(1,'i1','10','3','Foot',2),it(2,'i1','24','36','Inch',5),it(3,'i2','','','Nos',4)]})
    ja=lambda i,l,q,**k:put('job_assign',i,dict(dict(job_id='jz',lid=l+'.1',stage='Printing',qty=q,vendor_id='v1',machine_id='',assignee='',date='2026-10-28',target='2026-11-05',completed=0,closed=False,log=[]),**k))
    ja('a1','L1',2);ja('a2','L2',5);ja('a3','L3',4)
    wo=lambda i:next(w for w in rows('work_orders') if w['id']==i);ln=lambda i,r,b='unit',g='18':dict(kind='job_assign',source_id=i,rate=r,basis=b,gst_pct=g);key=lambda i,v='v1':'job_assign:%s:%s'%(i,v)
    base=dict(status='Issued',tax_mode='CGST/SGST',round_off='0')
    command('save_order',dict(base,lines=[ln('a3','10','sqft')]),400)   # no size, so no rate per sq. ft.
    for bad in ([{'name':'','amount':'5'}],[{'name':'Freight','amount':'0'}],[{'name':'Freight','amount':'5','gst_pct':'101'}]):command('save_order',dict(base,lines=[ln('a1','10')],charges=bad),400)
    z=command('save_order',dict(base,lines=[ln('a1','20','sqft'),ln('a2','20','sqft'),ln('a3','50')],charges=[{'name':'Transportation','amount':'500','gst_pct':'18','base_cents':1},{'name':'Freight','amount':'100','gst_pct':'0'}]))['id'];w=wo(z);L=w['lines']
    assert [l['area'] for l in L]==[60,30,None] and [l['uom'] for l in L]==['Nos','Nos','Nos'] and [l['item_name'] for l in L]==['Glow Sign Board']*2+['Flex Banner'],L
    assert [l['base_cents'] for l in L]==[120000,60000,20000] and w['subtotal_cents']==260000 and w['gst_cents']==36000+9000 and w['total_cents']==305000 and not w['value_pending'],w
    assert L[0]['location']=='Site 1' and L[0]['detail']=='Row 1' and w['charges'][0]=={'name':'Transportation','base_cents':50000,'gst_bp':1800,'gst_cents':9000}
    cut=lambda ls,st=200,cl=None,**k:command('cancel_qty',dict(dict(id=z,reason='Vendor can not do it',lines=[{'key':key(a),'qty':q} for a,q in ls]),**k),st,client=cl)
    adv=command('payment',dict(amount='3000',mode='UPI',account='Bank',allocations=[dict(work_order_id=z,amount='3000')]))['id']
    c.call('update',{'path':'job_assign','id':'a2','data':{'completed':2}})
    cut([('a2','4')],400);cut([('a2','0')],400);cut([('a1','3')],400);cut([('zz','1')],400);cut([('a2','1')],400,reason=' ');cut([('a1','2'),('a2','3'),('a3','4'),('zz','1')],400);assert wo(z)['revision']==0
    cut([('a2','3'),('a1','2')]);w=wo(z);L=w['lines']
    assert [(l['ordered'],l['cancelled'],l['quantity'],l['area'],l['base_cents']) for l in L[:2]]==[(2,2,0,0,0),(5,3,2,12,24000)] and w['revision']==1,L
    assert w['subtotal_cents']==24000+20000+60000 and w['gst_cents']==4320+3600+9000 and w['total_cents']==120920
    assert sum(a['amount_cents'] for a in rows('vendor_allocations') if a['work_order_id']==z and a['status']=='Active')==120920   # what was paid above the new value is advance again
    js={r['id']:r for r in rows('job_assign')};assert js['a2']['qty']==2 and js['a2']['closed'] is True and js['a1']['qty']==2;new=[r for r in js.values() if r.get('from')=='a2'];assert len(new)==1 and (new[0]['qty'],new[0]['completed'],new[0]['vendor_id'],new[0]['closed'])==(3,0,'v1',False)
    assert next(v for v in rows('work_order_versions') if v['work_order_id']==z and v['revision']==0)['lines'][0]['quantity']==2
    # The cancelled work goes to another vendor on a Work Order of its own; a revision keeps the cancelled line.
    c.call('update',{'path':'job_assign','id':'a1','data':{'vendor_id':'v2'}});command('save_order',dict(base,vendor_id='v2',lines=[ln('a1','30','sqft')]))
    command('save_order',dict(base,lines=[ln(new[0]['id'],'20','sqft')]))
    command('save_order',dict(base,id=z,release_surplus=True,lines=[ln('a2','25','sqft'),ln('a3','50')]));w=wo(z);assert [(l.get('ordered'),l.get('cancelled',0),l['quantity'],l['base_cents']) for l in w['lines']]==[(2,2,0,0),(5,3,2,30000),(4,0,4,20000)],w['lines'];assert len(w['charges'])==2 and w['revision']==2
    command('save_order',dict(base,id=z,release_surplus=True,lines=[ln('a3','50')]),400)   # done work can't be taken out
    command('save_order',dict(base,id=z,release_surplus=True,charges=[],lines=[ln('a2','25','sqft')]));w=wo(z);assert (w['lines'][2]['cancelled'],w['lines'][2]['quantity'])==(4,0) and w['charges']==[] and w['total_cents']==35400
    command('save_order',dict(base,lines=[ln('a3','50')]))   # free again
    # A part counts in items, its Work Order in pieces (owner, 28/12/2026): 10 items of 3 pieces are 30, 2 items done are 6 accepted, and only whole items can be cancelled.
    pj=it(1,'i1','','','Nos',10);pj['parts']=[{'lid':'L1.1','name':'Letter','per':1,'qty':10,'pcs':3,'width':'12','height':'12','unit':'Inch','note':'Red acrylic','steps':['Printing']},{'lid':'L1.2','name':'Frame','per':1,'qty':10,'steps':['Printing']}]
    put('jobs','jp',{'project_id':'p1','quotation_id':'qz','customer_id':'c1','status':'Pending','lid_seq':1,'items':[pj]});ja('p1a','L1',10,job_id='jp');ja('p1b','L1',10,job_id='jp',lid='L1.2')
    y=command('save_order',dict(base,lines=[ln('p1a','500',g='0'),ln('p1b','100',g='0')]))['id'];w=wo(y);L=w['lines'];assert [(l['quantity'],l.get('pcs'),l['area'],l['base_cents']) for l in L]==[(30,3,30,1500000),(10,None,None,100000)] and L[0]['detail']=='Row 1 · Red acrylic',L
    c.call('update',{'path':'job_assign','id':'p1a','data':{'completed':2}});cp=lambda q,st=200:command('cancel_qty',dict(id=y,reason='x',lines=[{'key':key('p1a'),'qty':q}]),st)
    cp('25',400);cp('4',400);cp('6');L=wo(y)['lines'];assert (L[0]['quantity'],L[0]['cancelled'],L[0]['base_cents'])==(24,6,1200000),L[0];js={r['id']:r for r in rows('job_assign')};assert js['p1a']['qty']==8 and [r['qty'] for r in js.values() if r.get('from')=='p1a']==[2]
    pay=command('payment',dict(amount='3001',mode='UPI',account='Bank'))['id'];alo=lambda a,st=200:command('allocate',{'allocations':[dict(payment_id=pay,work_order_id=y,amount=a)],'advance_ok':False},st)
    alo('3001',400);alo('3000')   # 2 items done are 6 pieces x 500
    bad=json.loads(json.dumps(pj));bad['parts'][0]['pcs']=2
    for u,q in ((bad,2),(dict(bad,parts=[dict(bad['parts'][0],pcs=2.5),bad['parts'][1]]),2.5)):
        try:c.call('update',{'path':'jobs','id':'jp','data':{'items':[u]}});assert False,'pieces changed after work was given'
        except AssertionError as e:assert 'pieces in 1 item' in str(e).lower(),str(e)
    assert len(rows('finance_events'))
    # Accepted work counts only what is still ordered: 2 of 2 are done, so all of it may be paid without a warning.
    command('unallocate',dict(id=next(a['id'] for a in rows('vendor_allocations') if a['work_order_id']==z and a['status']=='Active'),reason='x'))
    command('allocate',{'allocations':[dict(payment_id=adv,work_order_id=z,amount='354')],'advance_ok':False})
    command('record_bill',dict(id=z,bill_reference='INV-7',bill_date='2026-10-28',bill_amount='354'))
    command('save_order',dict(base,id=z,lines=[ln('a2','26','sqft')]),400);cut([('a2','1')],400);command('cancel_order',dict(id=z,reason='x'),400);command('remove_bill',dict(id=z,reason='Wrong invoice'),400,client=employee);command('remove_bill',dict(id=z,reason=''),400);command('remove_bill',dict(id=z,reason='Wrong invoice'))
    w=wo(z);assert w['bill_reference']=='' and w['bill_log'][0]['bill_reference']=='INV-7';command('save_order',dict(base,id=z,release_surplus=True,lines=[ln('a2','20','sqft')]))
    # A design has its own rows, so it is cancelled only completely; its rows go to the list.
    put('masters/part-names/rows','i3',{'name':'Pylon','status':'Active'});put('designs','dz',{'no':'D-Z','project_id':'p1','vendor_id':'v1','date':'2026-10-28','due':'2026-11-01','status':'In Progress','lines':[{'item_id':'i3','description':'Gate %d'%n,'location':'','width':'','height':'','uom':'','qty':1} for n in (1,2)]})
    y=command('save_order',dict(base,lines=[dict(kind='designs',source_id='dz',rate='10',gst_pct='0'),dict(kind='designs',source_id='d6',rate='10',gst_pct='0')]))['id'];assert [x['detail'] for x in wo(y)['lines'][0]['list']]==['Gate 1','Gate 2'] and wo(y)['lines'][0]['quantity']==2
    doc=lambda p,i:next(r for r in rows(p) if r['id']==i);cq=lambda w,ls,st=200:command('cancel_qty',dict(id=w,reason='x',lines=ls),st)
    cq(y,[{'key':'designs:dz:v1','qty':1}],400);cq(y,[{'key':'designs:dz:v1','rows':['9']}],400);cq(y,[{'key':'designs:dz:v1','rows':[]}],400);cq(y,[{'key':'designs:dz:v1','rows':['1','2']},{'key':'designs:d6:v1','qty':1}],400);assert wo(y)['revision']==0 and doc('designs','dz')['count']==2
    # One design of two goes to someone else: it gets a design record with a number of its own; the other stays.
    cq(y,[{'key':'designs:dz:v1','rows':['2']}]);w=wo(y);l=w['lines'][0];assert (l['ordered'],l['cancelled'],l['quantity'],[x.get('gone') for x in l['list']])==(2,1,1,[None,1]) and w['total_cents']==2000
    new=[r for r in rows('designs') if r.get('from')=='dz'];assert len(new)==1 and [x['k'] for x in new[0]['lines']]==['2'] and new[0]['count']==1 and new[0]['no'].startswith('DSN-') and new[0]['project_id']=='p1' and new[0]['status']=='In Progress' and doc('designs','dz')['count']==1
    cq(y,[{'key':'designs:dz:v1','rows':['2']}],400);command('save_order',dict(base,id=y,release_surplus=True,lines=[dict(kind='designs',source_id='dz',rate='15',gst_pct='0'),dict(kind='designs',source_id='d6',rate='10',gst_pct='0')]));l=wo(y)['lines'][0];assert (l['ordered'],l['cancelled'],l['quantity'],l['base_cents'])==(2,1,1,1500) and [(x['k'],x.get('gone')) for x in l['list']]==[('1',None),('2',1)]
    command('save_order',dict(base,lines=[dict(kind='designs',source_id=new[0]['id'],rate='10',gst_pct='0')]))
    cq(y,[{'key':'designs:dz:v1','rows':['1']}]);assert wo(y)['total_cents']==1000 and doc('designs','dz')['count']==1   # all of it: the record itself is free again
    # Recce: 2 of 5 sites are done; the other 3 get a recce with the next number, and the vendor is paid for 2.
    put('leads','lr',{'customer_id':'c1','firm_id':'f1','status':'In Progress'});put('recce','rr',{'no':'REC-26-27/7','seq':7,'fy':'26-27','lead_id':'lr','source_locked':True,'customer_id':'c1','vendor_id':'v1','ppt_by':'u9','units':5,'date':'2026-12-20','target':'2026-12-30','site_address':'Fancy Bazar','site_contact':'9876543210','status':'In Progress','done':{'completed':2,'denied':0,'cancel':0},'ppt':{'id':'x'}})
    rk='recce:rr:v1';q=command('save_order',dict(base,lines=[dict(kind='recce',source_id='rr',rate='300',gst_pct='0')]))['id'];cq(q,[{'key':rk,'qty':'4'}],400);cq(q,[{'key':rk,'qty':'1.5'}],400);cq(q,[{'key':rk,'qty':'3'}]);l=wo(q)['lines'][0];assert (l['ordered'],l['cancelled'],l['quantity'])==(5,3,2) and wo(q)['total_cents']==60000
    r=doc('recce','rr');n=[x for x in rows('recce') if x.get('from')=='rr'];assert (r['units'],r['status'],r['no'],r['ppt'])==(2,'Completed','REC-26-27/7',{'id':'x'}) and len(n)==1;n=n[0];assert (n['units'],n['no'],n['status'],n['lead_id'],n['site_address'],n['vendor_id'],n['done']['completed'],'ppt' in n)==(3,'REC-26-27/8','In Progress','lr','Fancy Bazar','v1',0,False),n
    assert next(x for x in rows('counters') if x['id']=='recce-26-27')['next']==9
    pr=command('payment',dict(amount='600',mode='Cash',account='Cash'))['id'];command('allocate',{'allocations':[dict(payment_id=pr,work_order_id=q,amount='600')],'advance_ok':False})   # the 2 sites are accepted, so all of it may be paid
    c.call('update',{'path':'recce','id':n['id'],'data':{'vendor_id':'v2'}});command('save_order',dict(base,vendor_id='v2',lines=[dict(kind='recce',source_id=n['id'],rate='250',gst_pct='0')]))
    print('Work Order backend passed: combined tasks, GST, unpriced orders, duplicate prevention, idempotency, part/excess payments, advances, refunds, revisions, cancellations, scope validation and concurrent allocations.')
   finally:
    import signal
    os.killpg(server.pid,signal.SIGTERM);server.wait(timeout=10)
if __name__=='__main__':main()
