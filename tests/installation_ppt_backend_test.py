"""Installation Person & PPT beside the person or vendor who installs (owner, 28/12/2026): what is saved, who sees it, what that person may save without Add or Edit, and that only who installs gets a Work Order.
Works on an isolated SQLite store; never accesses production."""
import hashlib, json, os, shutil, socket, subprocess, tempfile, time, uuid
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-ins-ppt-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-28';T='2027-01-31'
                put=lambda path,id,data,status=200,by=None:(by or c).call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda path,id,data,status=200,by=None:(by or c).call('update',{'path':path,'id':id,'data':data},expected=status)
                get=lambda path,id:c.call('get&path='+path+'&id='+id)['data'];rows=lambda path,by=None:[dict(x['data'],id=x['id']) for x in (by or c).call('list&path='+path)['docs']]
                says=lambda r,t:t in json.dumps(r,ensure_ascii=False).replace('\\/','/')
                # ---- people. Priya makes the PPT and may only view; Inder installs and may only view; Esha gives installations; Omar and Pia have Edit with Own only; Vera may only view everything
                salt='ab'*16;pw='Pass-Word-1';put('masters/user-roles/rows','emp',{'name':'Field'});INS=['installation.assign-installation','installation.pending-installation','installation.installation-pending','installation.installation-master'];own=['installation','projects','leads']
                for u,n,k in [('p1','Priya',{'perm_add':[],'perm_edit':[],'data_own':own}),('i1','Inder',{'perm_add':[],'perm_edit':[],'data_own':own}),('e1','Esha',{'perm_add':INS,'perm_edit':INS,'data_own':[]}),('o1','Omar',{'perm_add':INS,'perm_edit':INS,'data_own':own}),('q1','Pia',{'perm_add':INS,'perm_edit':INS,'data_own':own}),('w1','Vera',{'perm_add':[],'perm_edit':[],'data_own':[]}),('g1','Gone',{'perm_add':[],'perm_edit':[],'data_own':[]})]:
                    put('masters/users/rows',u,dict({'name':n,'email':u+'@example.invalid','role_id':'emp','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':INS},**k))
                Pr,In,E,O,Pi,V=[Client(c.base) for _ in range(6)];[x.login(n,pw) for x,n in ((Pr,'Priya'),(In,'Inder'),(E,'Esha'),(O,'Omar'),(Pi,'Pia'),(V,'Vera'))]
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'})
                for i,n in [('v1','Metal Works'),('v2','Bright Signs'),('v3','Old Signs')]:put('masters/vendors/rows',i,{'name':n,'mobile':'9876543210','status':'Active' if i!='v3' else 'Inactive'})
                for i in ('i1','i2'):put('masters/part-names/rows',i,{'name':'Board '+i,'status':'Active'})
                put('projects','p1',{'no':'26-27/5','date':D,'due':T,'customer_id':'c1','firm_id':'f1','status':'In Progress','sheet_status':'Submitted','owner':'z8','controller':'z9'})
                it=lambda n,q:{'lid':'L%d'%n,'type':'Production','src':'','item_id':'i1','qty':q,'uom':'Nos','width':'','height':'','description':'','location':'','steps':['Fabrication'],'part_seq':1,'parts':[{'lid':'L%d.1'%n,'name':'','per':1,'qty':q,'steps':['Fabrication']}]}
                for j in ('j1','j2','j3'):put('jobs',j,{'date':D,'project_id':'p1','customer_id':'c1','status':'In Progress','items':[it(1,20),it(2,5),it(3,3)]})
                ch=lambda id,j,items,**k:put('dispatches',id,dict({'project_id':'p1','customer_id':'c1','date':D,'installation':True,'mode_type':'In House','items':[{'job_id':j,'lid':l,'qty':q} for l,q in items]},**k))
                ch('d1','j1',[('L1',20),('L2',5),('L3',3)]);assert rows('installations')==[]
                ins=lambda id,lid='L1',qty=5,status=200,by=None,**k:put('installations',id,dict({'dispatch_id':'d1','job_id':'j1','lid':lid,'project_id':'p1','customer_id':'c1','qty':qty,'done':0,'closed':False,'assignee':'','vendor_id':'','ppt_by':'','ppt_vendor':'','date':D,'target':T,'remarks':'','log':[]},**k),status,by)

                # ---- what is saved: one user or one vendor from the list, beside who installs. It is not compulsory, and does not replace who installs
                ins('n1',qty=10,vendor_id='v1',ppt_by='p1',by=E);x=get('installations','n1');assert (x['vendor_id'],x['assignee'],x['ppt_by'],x['ppt_vendor'],x['rec_by'])==('v1','','p1','','e1'),x
                ins('n2','L2',qty=5,assignee='i1',ppt_vendor='v2',by=E);ins('n3','L3',qty=1,assignee='i1',by=E);assert get('installations','n3')['ppt_by']=='' and get('installations','n2')['ppt_vendor']=='v2'
                assert says(ins('bad',qty=1,status=400,ppt_by='p1',by=E),'Choose a person or a vendor') and says(ins('bad',qty=1,status=400,assignee='i1',ppt_by='p1',ppt_vendor='v2',by=E),'Choose one Installation Person & PPT')
                update('masters/users/rows','g1',{'status':'Inactive'})
                for k in ({'ppt_by':'nobody'},{'ppt_vendor':'nobody'},{'ppt_by':'v1'},{'ppt_by':'g1'},{'ppt_vendor':'v3'}):assert says(ins('bad',qty=1,status=400,assignee='i1',by=E,**k),'Choose a user or vendor from the list'),k
                assert says(update('installations','n3',{'ppt_by':'g1'},400,E),'Choose a user or vendor from the list');assert len(rows('installations'))==3
                old=ins('old',qty=1,assignee='i1',by=E);b=get('installations','old');b.pop('ppt_by');b.pop('ppt_vendor');c.call('delete',{'path':'installations','id':'old'});put('installations','old',b);update('installations','old',{'done':1,'closed':True},by=E);assert 'ppt_by' not in get('installations','old')   # one given before this change: nothing asks for it

                # ---- who sees it: with Data: Own only also the Installation Person & PPT
                mine=lambda who:sorted(r['id'] for r in rows('installations',who) if not r.get('_p'));assert mine(Pr)==['n1'] and mine(In)==['n2','n3','old'] and mine(O)==[],(mine(Pr),mine(In),mine(O))
                r=Pr.call('batch&paths=installations,jobs,dispatches&vers=');L={p:{x['id']:x['data'] for x in r['lists'][p]} for p in ('installations','jobs','dispatches')};assert not L['installations']['n1'].get('_p') and L['jobs']['j1'].get('items') and L['dispatches']['d1'].get('items'),'what the page needs comes along'

                # ---- Priya may only view, but this installation she may update: the quantity and new entries, nothing else
                one=lambda q,**k:dict({'date':D,'at':D+'T10:00:00Z','qty':q,'by':'p1','photo':None,'ppt':None,'remarks':''},**k);l1=[one(4)];l2=l1+[one(6,remarks='rest')]
                update('installations','n1',{'done':4,'closed':False,'log':l1},by=Pr);x=get('installations','n1');assert (x['done'],x['closed'],x['log'],x['upd_by'],x['vendor_id'],x['ppt_by'])==(4,False,l1,'p1','v1','p1'),x
                for k in ({'assignee':'p1','vendor_id':''},{'ppt_by':''},{'target':'2027-05-01'},{'qty':12},{'done':5,'closed':False,'log':l1+[one(1)],'remarks':'x'}):update('installations','n1',k,403,Pr)
                for k in ({'done':2,'log':l1},{'done':4,'closed':True,'log':l1}):update('installations','n1',k,403,Pr)   # less than before, closed too early
                for w in (Pr,E,c):   # an entry that is there is never lost, whoever saves: another one made on an older copy is refused
                    for k in ({'done':5,'log':[one(5)]},{'log':[]},{'log':None},{'done':5,'log':[one(1)]+l1}):assert says(update('installations','n1',k,400,w),'was updated a moment ago'),k
                assert says(update('installations','n1',{'done':11,'closed':True,'log':l1+[one(7)]},400,Pr),'more than the quantity given')
                put('installations','n1',dict(x,done=5),403,Pr);Pr.call('delete',{'path':'installations','id':'n1'},expected=403);update('installations','n2',{'done':1,'closed':False,'log':[one(1)]},403,Pr);ins('new',qty=1,assignee='p1',status=403,by=Pr);update('dispatches','d1',{'install_date':D},403,Pr)
                update('installations','n2',{'done':1,'closed':False,'log':[one(1)]},403,In);update('installations','n1',{'done':5,'closed':False,'log':l1+[one(1)]},403,V)   # who installs needs Edit, as before
                update('installations','n1',{'done':10,'closed':True,'log':l2},by=Pr);l3=l2+[one(0,ppt={'id':'0'*32,'name':'Site.pptx'})];update('installations','n1',{'log':l3},by=Pr);x=get('installations','n1');assert (x['done'],x['closed'],x['log'][2]['ppt']['name'])==(10,True,'Site.pptx'),x   # also the PPT after the work is completed

                # ---- another person is chosen: it is no longer hers. Pia (Edit, Own only) then gives the rest of it to somebody else, and may save the certificate
                ins('n4',qty=6,vendor_id='v1',ppt_by='p1',by=E);update('installations','n4',{'done':1,'closed':False,'log':[one(1)]},by=Pr);update('installations','n4',{'ppt_by':'q1'},by=E);assert 'n4' not in mine(Pr) and 'n4' in mine(Pi) and 'n4' not in mine(O)
                update('installations','n4',{'done':2,'closed':False,'log':[one(1),one(1)]},403,Pr);update('installations','n4',{'done':2,'closed':False,'log':[one(1),one(1)]},403,O);rest=lambda k,st=200,by=None:ins(k,qty=4,assignee='i1',ppt_by='q1',status=st,by=by,**{'from':'n4'})
                update('installations','n4',{'done':2,'closed':True,'qty':2,'log':[one(1),one(1)]},by=Pi);rest('n5',403,O);rest('n5',200,Pi);assert (get('installations','n5')['from'],get('installations','n5')['ppt_by'])==('n4','q1')
                update('dispatches','d1',{'install_date':D},403,O);update('dispatches','d1',{'remarks':'x'},403,Pi);update('dispatches','d1',{'install_date':D},by=Pi)

                # ---- somebody who has left stays where they were chosen, also for the rest of that installation, and nowhere else
                update('masters/users/rows','q1',{'status':'Inactive'});update('installations','n5',{'done':1,'closed':True,'qty':1,'log':[one(1)]},by=E);ins('n6',qty=3,assignee='i1',ppt_by='q1',by=E,**{'from':'n5'});assert says(ins('n7',qty=1,assignee='i1',ppt_by='q1',status=400,by=E),'from the list')
                for m,i in (('users','p1'),('vendors','v2')):assert says(c.call('delete',{'path':'masters/%s/rows'%m,'id':i},expected=400),'used by existing records'),m

                # ---- chosen in Fabrication: the challan gives the installation to that one, who installs and makes the PPT
                for a,l in (('w1','L1.1'),('w2','L2.1')):put('job_assign',a,{'job_id':'j2','lid':l,'stage':'Fabrication','qty':1,'date':D,'target':T,'machine_id':'m1','vendor_id':'','assignee':'','completed':0,'closed':False,'log':[]})
                c.call('jobtasks',{'change':'w1','inst':'u:p1'});c.call('jobtasks',{'change':'w2','inst':'v:v2'});ch('d2','j2',[('L1',2),('L2',3),('L3',1)])
                A=sorted((a['lid'],a['qty'],a['assignee'],a['vendor_id'],a['ppt_by'],a['ppt_vendor'],a.get('by_itself')) for a in rows('installations') if a['dispatch_id']=='d2');assert A==[('L1',2,'p1','','p1','',True),('L2',3,'','v2','','v2',True)],A
                a=[x for x in rows('installations') if x['dispatch_id']=='d2' and x['lid']=='L1'][0]['id'];update('installations',a,{'done':2,'closed':True,'log':[one(2)]},by=Pr)

                # ---- a Work Order is only for the vendor who installs. A quantity cancelled there keeps the Installation Person & PPT
                ch('d3','j3',[('L1',8)]);ins('k1',qty=8,vendor_id='v1',ppt_vendor='v2',dispatch_id='d3',job_id='j3',by=E)
                vf=lambda cmd,data,v='v1',status=200:c.call('workorder',dict({'command':cmd,'vendor_id':v,'firm_id':'f1','date':D,'advance_ok':True,'request_id':uuid.uuid4().hex},**data),expected=status);order={'status':'Issued','tax_mode':'None','round_off':'0','lines':[{'kind':'installations','source_id':'k1','rate':'100','gst_pct':'0'}]}
                vf('save_order',order,'v2',400);w=vf('save_order',order)['id'];vf('cancel_qty',{'id':w,'reason':'Vendor can not do it','lines':[{'key':'installations:k1:v1','qty':3}]})
                K=sorted((a['qty'],a['vendor_id'],a['ppt_vendor'],a.get('from') or '') for a in rows('installations') if a['dispatch_id']=='d3');assert K==[(3,'v1','v2','k1'),(5,'v1','v2','')],K
                print('Installation Person & PPT passed: beside who installs and not compulsory, seen with Own only, the update and the PPT without Add or Edit and nothing else, the one chosen in Fabrication, and a Work Order only for who installs.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
