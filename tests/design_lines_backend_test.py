"""Designs in rows on the server (api/index.php designLines / designStep), against an isolated SQLite store; never accesses production."""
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
                put('masters/part-names/rows','i1',{'name':'Front Sign Board'});put('masters/part-names/rows','i2',{'name':'Flex Banner'});put('masters/items/rows','it',{'name':'Glow'})
                put('leads','l1',{'customer_id':'c1','firm_id':'f1','owner_id':'u1'});put('quotations','qd',{'status':'Approved','customer_id':'c1','items':[{'lk':'0','qty':'50'}]});put('projects','p1',{'customer_id':'c1','lead_id':'l1','status':'In Progress','sheet_status':'Submitted'})
                base={'no':'DSN-26-27/1','project_id':'p1','customer_id':'c1','designer':'u7','due':'2027-01-10','approval_required':True}
                # Every row is checked; what is worked out is never taken from the browser.
                put('designs','bad',dict(base,lines=[]))                                       # no rows at all: the older kind
                assert 'lines' not in get('designs','bad');r=update('designs','bad',{'lines':[row()]},400);assert says(r,'before designs were kept in rows'),r
                for k,t in [('item_id','choose an item'),('width','enter the width'),('height','enter the height'),('qty','enter the quantity'),('uom','choose the unit')]:
                    for v in ['',None,0] if k!='uom' else ['','mm','Nos']:r=put('designs','x',dict(base,lines=[row(),row(**{k:v})]),400);assert says(r,'Row 2: '+t),(k,v,r)
                put('designs','ns',dict(base,lines=[row(width='',height=None,uom='Foot'),row(width=0,height='',uom='')]));assert [(l['width'],l['height'],l['uom'],l['qty']) for l in get('designs','ns')['lines']]==[('','','',2)]*2   # no size, and then no unit
                r=put('designs','x',dict(base,lines=[row(item_id='it')]),400);assert says(r,'choose an item'),r   # an item of the Items master is not taken any more
                put('designs','x',dict(base,lines=[row(width=-1)]),400);put('designs','x',dict(base,lines=[row(width='1e999')]),400);put('designs','x',dict(base,lines=['a']),400);put('designs','x',dict(base,lines=[row()]*1001),400);assert get('designs','x') is None
                put('designs','d1',dict(base,status='Completed',count=99,done={'approved':99},job_qty=5000,lines=[row(description=' Main  Board ',st='approved',ok='zz',rv=7,junk='x'),row(item_id='i2',location='',description='',width='12.3456',qty='1'),row(sh=True)]))
                d=get('designs','d1');assert nums('d1')==(3,0,0,0,5,'In Progress') and d['line_seq']==3 and d['item_id']=='' ,d
                assert d['lines']==[{'k':'1','item_id':'i1','item':'Front Sign Board','description':'Main  Board','location':'Tezpur','width':10,'height':3,'qty':2,'uom':'Foot'},{'k':'2','item_id':'i2','item':'Flex Banner','description':'','location':'','width':12.346,'height':3,'qty':1,'uom':'Foot'},{'k':'3','item_id':'i1','item':'Front Sign Board','description':'Main Board','location':'Tezpur','width':10,'height':3,'qty':2,'uom':'Foot','sh':1}],d['lines']
                # Steps: each only from its own status; a reason for Revise and Cancel; the numbers follow.
                seq=[0]
                def step(what,ks,status=200,did='d1',who=c,**k):
                    seq[0]+=1;i='s%d'%seq[0];r=put('design_updates',i,dict(dict(design_id=did,step=what,lines=ks,by='u7',remarks=''),**k),status,who);return r if status!=200 else i
                step('completed',[],400);step('done',['1'],400);step('completed',['9'],400);step('approved',['1'],400);r=step('completed',['1','9'],400);assert says(r,'not there any more'),r
                r=put('design_updates','old',{'design_id':'d1','kind':'work','completed':1,'by':'u7'},400);assert says(r,'Refresh the page first'),r
                w=step('completed',['1','2','2'],completed=50,kind='approval');u=get('design_updates',w);assert (u['kind'],u['completed'],u['lines'])==('work',2,['1','2']) and nums('d1')==(3,2,0,0,5,'In Progress'),u
                r=step('completed',['2','3'],400);assert says(r,'Design 2 is completed now') and st('d1')=={'1':'completed','2':'completed','3':''},r
                a=step('approved',['1','2'],remarks='ok by mail');d=get('designs','d1');assert nums('d1')==(3,2,0,2,5,'In Progress') and [l.get('ok') for l in d['lines']]==[a,a,None] and d['lines'][0]['note']=='ok by mail' and get('design_updates',a)['approved']==2,d
                r=step('revised',['2'],400);assert says(r,'Write what the client wants changed'),r
                v=step('revised',['2'],remarks='Logo bigger');d=get('designs','d1');assert nums('d1')==(3,1,0,1,5,'In Progress') and d['lines'][1]['rv']==1 and 'ok' not in d['lines'][1] and 'st' not in d['lines'][1] and get('design_updates',v)['kind']=='revise',d
                step('completed',['2','3']);assert nums('d1')[5]=='Pending Approval';b=step('approved',['3']);r=step('canceled',['2'],400);assert says(r,'Write why'),r
                # A job takes the approved ones; then they can not be revised or canceled, until the job is canceled.
                job=lambda i,l,status=200:put('jobs',i,{'project_id':'p1','quotation_id':'qd','date':'2026-12-24','status':'Pending','items':[],'design_lines':l},status)
                job('j0',[w],400);job('j0',[v],400);job('j1',[a]);no=get('jobs','j1')['no'];assert get('jobs','j1')['designer']=='u7'
                r=step('revised',['1'],400,remarks='x');assert says(r,'in Job '+no),r;step('canceled',['1'],400,remarks='x');step('revised',['3'],remarks='again')
                r=job('j2',[b],400);assert says(r,'being revised'),r                     # nothing of this approval is left
                update('jobs','j1',{'status':'Canceled'});step('revised',['1'],remarks='after the job was canceled');assert nums('d1')==(3,1,0,0,5,'In Progress')
                step('canceled',['1'],remarks='Not needed');assert nums('d1')==(3,1,1,0,3,'In Progress') and st('d1')=={'1':'canceled','2':'completed','3':''}
                step('completed',['1'],400);step('revised',['1'],400,remarks='x')
                # The rows of a saved entry stay; only its remarks can change.
                update('design_updates',a,{'lines':['3'],'step':'canceled','approved':9,'remarks':'ok by phone'});u=get('design_updates',a);assert (u['lines'],u['step'],u['approved'],u['remarks'])==(['1','2'],'approved',2,'ok by phone')
                # Editing: a pending row changes, finished rows stay as they are, new rows get the next numbers.
                L=get('designs','d1')['lines'];E=lambda rows,b=3,status=200,**k:update('designs','d1',dict(lines=rows,line_base=b,**k),status)
                r=E([L[0],dict(L[1],width=99),L[2]],status=400);assert says(r,'Design 2 is completed now, so it can\\u0027t be changed') or says(r,"Design 2 is completed now, so it can't be changed"),r
                r=E([L[0],L[2]],status=400);assert says(r,'so it can') and says(r,'be removed'),r
                E([L[0],L[1],dict(L[2],width=11,st='approved',ok=a),row(qty=4)],done={'approved':50});d=get('designs','d1');assert [l['k'] for l in d['lines']]==['1','2','3','4'] and d['lines'][2]['width']==11 and 'st' not in d['lines'][2] and d['lines'][2]['rv']==1 and 'line_base' not in d and nums('d1')==(4,1,1,0,7,'In Progress'),d
                # Someone else opened the form before number 4 was added: their new row does not take its place, and 4 stays.
                E([L[0],L[1],L[2],dict(row(description='Other person'),k='4')],b=3);d=get('designs','d1');assert sorted((l['k'],l['description'],l['qty']) for l in d['lines'])[3:]==[('4','Main Board',4),('5','Other person',2)],d['lines']
                E([l for l in d['lines'] if l['k']!='4'],b=5);assert sorted(st('d1'))==['1','2','3','5'];E([l for l in get('designs','d1')['lines']]+[row()],b=5);assert sorted(st('d1'))==['1','2','3','5','6'],'a removed number is not used again'
                update('designs','d1',{'lines':[]},400);update('designs','d1',{'remarks':'x','done':{'approved':3},'count':1,'status':'Completed'});assert nums('d1')==(5,1,1,0,7,'In Progress')
                # Two people complete the same design at the same moment: one save, the other is told.
                put('designs','d2',dict(base,no='DSN-26-27/2',lines=[row() for _ in range(300)]))
                cs=[Client(c.base) for _ in range(4)];[x.login() for x in cs];out=[]
                def go(i,x):
                    try:x.call('set',{'path':'design_updates','id':'t%d'%i,'data':{'design_id':'d2','step':'completed','lines':['1',str(i+10)],'by':'u7'}});out.append('ok')
                    except AssertionError as e:out.append('Design 1 is completed now' in str(e))
                th=[threading.Thread(target=go,args=x) for x in enumerate(cs)];[t.start() for t in th];[t.join() for t in th]
                assert sorted(map(str,out))==['True','True','True','ok'] and nums('d2')[1]==2,out
                # Different rows at the same moment: nobody's work is lost.
                th=[threading.Thread(target=lambda i=i,x=x:x.call('set',{'path':'design_updates','id':'z%d'%i,'data':{'design_id':'d2','step':'completed','lines':[str(k) for k in range(20+i*50,70+i*50)],'by':'u7'}})) for i,x in enumerate(cs)];[t.start() for t in th];[t.join() for t in th]
                assert nums('d2')[1]==202,nums('d2');t=time.time();step('approved',[k for k,v in st('d2').items() if v],did='d2');assert nums('d2')[3]==202;print('approve 202 of 300 rows: %.0f ms'%((time.time()-t)*1000))
                # A canceled design takes no step. A design of the lead can go in a job of its project.
                put('designs','d3',dict(base,no='DSN-26-27/3',lines=[row()]));update('designs','d3',{'status':'Canceled'});assert nums('d3')[5]=='Canceled';r=step('completed',['1'],400,did='d3');assert says(r,'canceled'),r
                put('designs','d4',{'no':'DSN-26-27/4','lead_id':'l1','source_locked':True,'designer':'u8','lines':[row()]});step('completed',['1'],did='d4');x=step('approved',['1'],did='d4');job('j4',[x]);assert get('jobs','j4')['designer']=='u8'
                # Edit after the client's approval, while the design is in no job (owner, 28/12/2026). ed: 1 changed in the form, 0 not touched there.
                put('designs','da',dict(base,no='DSN-26-27/7',lines=[row(location=''),row(item_id='i2',description='B'),row(description='C'),row(description='D'),row(description='E')]));step('completed',['1','2','3','4'],did='da');ap=step('approved',['1','3'],did='da',remarks='by mail');step('canceled',['4'],did='da',remarks='no')
                A=lambda:get('designs','da');keep=lambda *ch,**k:[dict(l,ed=0) if l['k'] not in k else dict(l,ed=1,**k[l['k']]) for l in A()['lines']];sv=lambda rows,status=200,who=c:update('designs','da',dict(lines=rows,line_base=9,edits=[{'by':'x'}]),status,who)
                sv(keep(**{'1':dict(item_id='i2',width=20,qty=6,location='2nd Floor',st='',ok='zz')}));d=A();l=d['lines'][0];assert (l['item_id'],l['item'],l['width'],l['height'],l['qty'],l['location'],l['st'],l['ok'],l['note'])==('i2','Flex Banner',20,3,6,'2nd Floor','approved',ap,'by mail') and 'ed' not in l,l
                assert nums('da')==(5,3,1,2,12,'In Progress') and len(d['edits'])==1 and d['edits'][0]['st']=='approved' and d['edits'][0]['lines']==['1'] and d['edits'][0]['what']==[['1','Item Front Sign Board → Flex Banner','Width 10 → 20 Foot','Quantity 2 → 6','Location: 2nd Floor']] and d['edits'][0]['by']=='server-owner',d['edits']
                # One that waits for the approval too; the size can go, or come. A canceled one stays, a wrong value is refused, and a finished row is not removed.
                sv(keep(**{'2':dict(width='',height='',uom='')}));l=A()['lines'][1];assert (l['width'],l['height'],l['uom'],l['st'])==('','','','completed') and A()['edits'][1]['st']=='completed' and A()['edits'][1]['what']==[['2','Width 10 → empty','Height 3 → empty','Unit Foot → empty']],A()['edits']
                r=sv(keep(**{'4':dict(qty=9)}),400);assert says(r,'canceled now'),r;r=sv(keep(**{'1':dict(qty=0)}),400);assert says(r,'Row 1: enter the quantity'),r;r=sv(keep(**{'1':dict(width='')}),400);assert says(r,'enter the width'),r;r=sv([l for l in keep() if l['k']!='1'],400);assert says(r,'be removed'),r
                # Saved without a change: no entry. A page of before the change (no ed) can't change it. A form opened earlier does not undo what somebody else changed.
                n=len(A()['edits']);old=keep();sv(old);sv(keep(**{'1':{}}));assert len(A()['edits'])==n;r=sv([{k:v for k,v in dict(l,qty=99).items() if k!='ed'} if l['k']=='3' else l for l in old],400);assert says(r,'approved by the client now'),r
                sv(keep(**{'3':dict(qty=7)}));sv(old);assert A()['lines'][2]['qty']==7;sv(keep(**{'5':dict(qty=3)}));assert A()['lines'][4]['qty']==3 and len(A()['edits'])==n+1,'a pending row is changed without an entry, as before'
                # In a job it is locked, whether the job names the design or the approval; after the job is canceled it opens again. The job takes the values as they are now.
                part=lambda lid,q,*s:[{'lid':lid,'name':'','per':1,'qty':q,'steps':list(s)}]
                it=lambda k,q:{'lid':'L1','type':'Production','src':'D:da:'+k,'qty':q,'uom':'Foot','item_id':'i1','parts':part('L1.1',q,'Printing'),'steps':['Printing']}
                put('jobs','ja',{'project_id':'p1','date':'2026-12-28','status':'Pending','items':[it('1',6)]});j=get('jobs','ja');assert (j['items'][0]['qty'],j['items'][0]['item_id'],float(j['items'][0]['width']))==(6,'i2',20),j['items']
                r=sv(keep(**{'1':dict(qty=8)}),400);assert says(r,'Design 1 is in Job '+j['no']+' already') and says(r,'Edit Job'),r;sv(keep(**{'3':dict(qty=8)}));assert [l['qty'] for l in A()['lines']][:3]==[6,2,8]
                update('jobs','ja',{'status':'Canceled'});sv(keep(**{'1':dict(qty=8)}));assert A()['lines'][0]['qty']==8
                job('jb',[ap]);r=sv(keep(**{'3':dict(qty=1)}),400);assert says(r,'is in Job '),r;update('jobs','jb',{'status':'Canceled'})
                # The quantity is changed at the moment the job is made: the job and the design never differ.
                for i in range(6):
                    cs2=[Client(c.base) for _ in range(2)];[x.login() for x in cs2];q0=A()['lines'][0]['qty'];rows=keep(**{'1':dict(qty=q0+1)});res={}
                    def a1():
                        try:cs2[0].call('update',{'path':'designs','id':'da','data':{'lines':rows,'line_base':9}});res['e']=1
                        except AssertionError as x:assert 'is in Job' in str(x),x
                    def a2():
                        try:cs2[1].call('set',{'path':'jobs','id':'jr%d'%i,'data':{'project_id':'p1','date':'2026-12-28','status':'Pending','items':[it('1',q0)]}});res['j']=1
                        except AssertionError as x:res['x']=str(x)
                    th=[threading.Thread(target=f) for f in ([a1,a2] if i%2 else [a2,a1])];[t.start() for t in th];[t.join() for t in th]
                    if 'j' in res:assert get('jobs','jr%d'%i)['items'][0]['qty']==A()['lines'][0]['qty'],(res,q0);update('jobs','jr%d'%i,{'status':'Canceled'})
                # Many rows in one save: one entry, at most 60 rows named in it.
                put('designs','db',dict(base,no='DSN-26-27/8',lines=[row() for _ in range(300)]));al=[str(k) for k in range(1,301)];step('completed',al,did='db');step('approved',al,did='db');t=time.time();update('designs','db',{'line_base':300,'lines':[dict(l,ed=1,qty=5) for l in get('designs','db')['lines']]});ms=(time.time()-t)*1000
                d=get('designs','db');assert nums('db')[3:]==(300,1500,'Completed') and len(d['edits'])==1 and len(d['edits'][0]['lines'])==300 and len(d['edits'][0]['what'])==61;print('edit 300 approved rows: %.0f ms'%ms)
                # A designer (role Employee) works on their own designs only, with the views they are given.
                salt='0123456789abcdef0123456789abcdef';pw='EmployeePassword123'
                put('masters/user-roles/rows','emp',{'name':'Employee'})
                put('masters/users/rows','u7',{'name':'Ravi','email':'r@example.invalid','role_id':'emp','status':'Active','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',pw.encode(),salt.encode(),120000).hex(),'allowed_views':['design.in-progress']})
                put('designs','d5',dict(base,no='DSN-26-27/5',lines=[row(),row()]));put('designs','d6',dict(base,no='DSN-26-27/6',designer='u8',lines=[row()]))
                e=Client(c.base);e.login('Ravi',pw);ids=[x['id'] for x in e.call('list&path=designs')['docs']];assert 'd5' in ids and 'd6' not in ids,ids
                step('completed',['1'],did='d5',who=e);D5=lambda **k:{'path':'designs','id':'d5','data':{'line_base':2,'lines':[dict(l,ed=1,**k) if l['k']=='1' else dict(l,ed=0) for l in get('designs','d5')['lines']]}}
                e.call('update',D5(qty=4));assert get('designs','d5')['lines'][0]['qty']==4 and get('designs','d5')['edits'][0]['by']=='u7';u7=get('masters/users/rows','u7')
                update('masters/users/rows','u7',{'perm_add':[],'perm_edit':[],'data_own':['design']});e.call('update',D5(qty=5),expected=403);update('masters/users/rows','u7',{'perm_add':None,'perm_edit':None});assert st('d5')=={'1':'completed','2':''};i='nope';r=e.call('set',{'path':'design_updates','id':i,'data':{'design_id':'d6','step':'completed','lines':['1'],'by':'u7'}},expected=403);assert st('d6')=={'1':''},r
                # A designer may add an item by its name, and nothing else in the Part Names master.
                I=lambda i,d,status:e.call('set',{'path':'masters/part-names/rows','id':i,'data':d},expected=status)
                I('n1',{'name':'Convex Mirror','status':'Active'},403);put('masters/designation/rows','dg',{'name':'Designer'});update('masters/users/rows','u7',{'designation_id':'dg'})
                I('n1',{'name':'Convex Mirror','status':'Active'},200);assert get('masters/part-names/rows','n1')['name']=='Convex Mirror'
                I('n1',{'name':'Changed','status':'Active'},403);I('n2',{'name':' convex  MIRROR','status':'Active'},403);I('n2',{'name':'Transport X','photo':'x','status':'Active'},403);I('n2',{'name':'','status':'Active'},403)
                e.call('update',{'path':'masters/part-names/rows','id':'i1','data':{'name':'z'}},expected=403);e.call('delete',{'path':'masters/part-names/rows','id':'n1'},expected=403);e.call('set',{'path':'masters/uom/rows','id':'q','data':{'name':'Q','status':'Active'}},expected=403)
                print('Design rows on the server passed: checks, steps, reasons, revisions, jobs, edits, two people at once and the designer.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
