"""Operational validation against an isolated SQLite store; never accesses production."""
import json, os, shutil, socket, subprocess, tempfile, time, sqlite3
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-operations-') as tmp:
        root=Path(tmp); web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log)
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
                def put(path,id,data,status=200):return c.call('set',{'path':path,'id':id,'data':data},expected=status)
                def more(path,id,data): # one more project of the same lead, as several approved quotations make them
                    d=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);d.execute('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',[path,id,json.dumps(data)]);d.execute('INSERT INTO umang_changes(path,id) VALUES(?,?)',[path,id]);d.commit();d.close()
                def update(path,id,data,status=200):return c.call('update',{'path':path,'id':id,'data':data},expected=status)
                def delete(path,id,status=200):return c.call('delete',{'path':path,'id':id},expected=status)
                put('masters/state/rows','s1',{'name':'Assam'})
                put('masters/city/rows','city1',{'name':'Guwahati','state_id':'s1'})
                put('masters/customer-category/rows','cc1',{'name':'Retail'})
                put('masters/customer-subcategory/rows','cs1',{'name':'Shop'})
                customer={'name':'Acme','state_id':'s1','city_id':'city1','category_id':'cc1','subcategory_ids':['cs1'],'mobile':'9876543210'}
                for k in ['name','category_id','subcategory_ids','city_id','mobile']:
                    bad=dict(customer);bad.pop(k);put('masters/customers/rows','bad',bad,400)
                put('masters/customers/rows','c1',customer)
                delete('masters/city/rows','city1',400)
                put('masters/items/rows','unused',{'name':'Unused'});delete('masters/items/rows','unused')
                put('masters/uom/rows','fixed',{'name':'Foot','protected':True});delete('masters/uom/rows','fixed',400)
                put('leads','l1',{'customer_id':'c1','firm_id':'f1','owner_id':'u1'})
                put('leads/l1/followups','bad',{'status':'Follow Up Again','remarks':''},400)
                put('leads/l1/followups','ok',{'status':'Follow Up Again','remarks':'Call tomorrow'})
                put('quote_followups','bad',{'status':'Quotation Rejected','remarks':''},400)
                put('quotations','q1',{'status':'Pending Sending','lead_id':'l1','customer_id':'c1'})
                update('quotations','q1',{'status':'Pending Approval'},400)
                update('quotations','q1',{'sent':{'proof':{'id':'fake'}}},400)
                import base64
                photo=c.upload(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j4o0AAAAASUVORK5CYII='),'screen.png','image/png')
                proof={'id':photo['id'],'type':photo['contentType'],'name':'screen.png'}
                update('quotations','q1',{'status':'Pending Approval','sent':{'proof':proof}})
                put('quote_followups','sent',{'status':'Quotation Sent','doc':proof})
                put('designs','d1',{'source_locked':True,'lead_id':'l1','customer_id':'wrong'})
                assert c.call('get&path=designs&id=d1')['data']['customer_id']=='c1'
                update('designs','d1',{'lead_id':'other'},400)
                update('designs','d1',{'source_locked':False,'customer_id':'other'},400)
                update('quotations','q1',{'status':'Approved'})
                put('projects','p1',{'quotation_id':'q1','status':'In Progress'})
                put('projects','p2',{'quotation_id':'q1','status':'In Progress'},400)
                # The project number is written on the locked quotation in the same save; client and lead stay locked.
                put('quotations','qk',{'status':'Approved','lead_id':'l1','customer_id':'c1','source_locked':True})
                update('quotations','qk',{'project_id':'zz'},400)
                put('projects','pk',{'quotation_id':'qk','status':'In Progress'})
                qk=c.call('get&path=quotations&id=qk')['data'];assert qk['project_id']=='pk' and qk['source_locked'] and qk['customer_id']=='c1'
                update('quotations','qk',{'project_id':'pk','remarks':'ok'});update('quotations','qk',{'project_id':'p1'},400);update('quotations','qk',{'lead_id':'other'},400)
                put('projects','pk2',{'quotation_id':'qk','status':'In Progress'},400)
                # A project saved before this fix gets its number on the quotation once, by itself.
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);old=json.loads(db.execute("SELECT body FROM umang_documents WHERE collection_path='quotations' AND id='qk'").fetchone()[0]);old['project_id']=''
                db.execute("UPDATE umang_documents SET body=? WHERE collection_path='quotations' AND id='qk'",[json.dumps(old)]);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='quotation-link-v1'");db.commit();db.close()
                qk=c.call('get&path=quotations&id=qk')['data'];assert qk['project_id']=='pk' and qk['remarks']=='ok'
                # A job made before 26/12/2026 from the items of a quotation: written straight into the store, because the server makes no such job any more.
                def older(path,id,data):
                    db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',[path,id,json.dumps(data)]);db.commit();db.close()
                # An approved quotation changes only by going back to checking; lines in such an older job are protected. A new job has nothing to do with the quotation (owner, 26/12/2026).
                line=lambda i,q,**k:dict({'item_id':i,'qty':q,'uom':'Nos','width':'','height':''},**k)
                put('quotations','qr',{'status':'Approved','customer_id':'c1','total':100,'items':[line('a','5'),line('b','10')]})
                older('jobs','jr',{'quotation_id':'qr','status':'Pending','no':'26/27 - 900','items':[{'lid':'L1','src':'qr:1','qty':6}]})
                update('quotations','qr',{'total':200},400)
                update('quotations','qr',{'items':[line('b','12',lk='1')]},400)
                back={'status':'Pending Checking','approved_once':True,'sent':None,'versions':[{'rev':0,'status':'Approved','sent':{'date':'2026-10-01'}}]}
                update('quotations','qr',dict(back,items=[line('a','5',lk='0')]),400)
                update('quotations','qr',dict(back,items=[line('b','5',lk='1')]),400)
                update('quotations','qr',dict(back,items=[line('c','10',lk='1')]),400)
                update('quotations','qr',dict(back,items=[line('b','12',lk='1')]))
                typed=lambda **k:dict({'lid':'L1','type':'Readymade','item_id':'b','qty':1,'uom':'Nos','src':''},**k);newjob=lambda id,**k:(put('jobs',id,{'quotation_id':'qr','status':'Pending','items':[typed(**k)]}),c.call('get&path=jobs&id='+id)['data'])[1]
                j=newjob('jr2',src='qr:1');assert 'quotation_id' not in j and j['items'][0]['src'].startswith('J:'),j   # also while the quotation is being revised, and from a page opened before the change
                update('quotations','qr',{'sent':{'date':'2026-12-01'}},400)
                update('quotations','qr',{'status':'Approved','sent':{'date':'2026-10-01'}})
                # The older job keeps its item when it is edited; its quotation line still can't go below it. What only new jobs hold can be taken out of the quotation.
                update('jobs','jr',{'items':[{'lid':'L1','src':'qr:1','qty':7}]});assert c.call('get&path=jobs&id=jr')['data']['items'][0]['src']=='qr:1'
                put('quotations','qf',{'status':'Approved','customer_id':'c1','total':100,'items':[line('b','10',lk='0')]});newjob('jr3',src='qf:0')
                update('quotations','qf',dict(back,items=[line('a','1',lk='1')]))
                # Approved designs in a job: only approvals of a design of this project or its lead, each in one live job; the designer is taken from the design.
                put('quotations','qd',{'status':'Approved','customer_id':'c1','items':[{'lk':'0','qty':'50'}]});more('projects','pd',{'status':'In Progress','lead_id':'l1','sheet_status':'Submitted'});put('projects','pe',{'status':'In Progress','sheet_status':'Submitted'})
                put('designs','dd',{'project_id':'pd','count':50,'designer':'u7','done':{'completed':21,'approved':21}});put('designs','dl',{'lead_id':'l1','count':1,'vendor_id':'v1','designer':''});put('designs','de',{'project_id':'pe','count':1,'designer':'u8'})
                put('design_updates','w1',{'design_id':'dd','kind':'work','completed':10});put('design_updates','a1',{'design_id':'dd','kind':'approval','approved':10,'update_id':'w1'});put('design_updates','a2',{'design_id':'dd','kind':'approval','approved':11})
                put('design_updates','a3',{'design_id':'dl','kind':'approval','approved':1});put('design_updates','a4',{'design_id':'de','kind':'approval','approved':1})
                dline=lambda **o:dict({'project_id':'pd','quotation_id':'qd','status':'Pending','items':[]},**o);djob=lambda id:c.call('get&path=jobs&id='+id)['data']
                put('jobs','jd1',dline(design_lines=['a1','w1']),400)      # work that the client has not approved
                put('jobs','jd1',dline(design_lines=['a4']),400)           # another project
                put('jobs','jd1',dline(design_lines=['nothing']),400)
                put('jobs','jd1',dline(design_lines=['a1','a1'],designer='u1'));assert djob('jd1')['design_lines']==['a1'] and djob('jd1')['designer']=='u7'
                r=put('jobs','jd2',dline(design_lines=['a1','a2']),400);assert 'already in Job '+djob('jd1')['no'] in json.dumps(r).replace('\\/','/'),r
                put('jobs','jd2',dline(design_lines=['a2']))
                update('jobs','jd1',{'designer':'u1'});assert djob('jd1')['designer']=='u7'      # stays the designer of the design
                update('jobs','jd1',{'design_lines':['a1','a2']},400);update('jobs','jd1',{'design_lines':['a1','a3']})   # a design given on the lead of the project
                update('jobs','jd2',{'status':'Canceled'});update('jobs','jd1',{'design_lines':['a1','a3','a2']});assert djob('jd1')['design_lines']==['a1','a3','a2']
                update('jobs','jd1',{'design_lines':[]});update('jobs','jd1',{'designer':'u1'});assert djob('jd1')['designer']=='u1'   # without a design it is chosen by hand
                put('jobs','jd3',dline(design_lines=['a3']));assert djob('jd3')['designer']==''   # made by a vendor
                put('jobs','jd4',dline(design_lines=['a2'],rework={'ref':'x'}),400)
                # A charge may be added to an approved quotation at once, waiting to be checked; goods and other changes may not.
                items=[line('b','12',lk='1')];chg={'kind':'charge','item_id':'h','qty':'1','rate':'2000','lk':'2','chk':'pending'}
                update('quotations','qr',{'total':300,'items':items+[line('z','1',lk='2')]},400)
                update('quotations','qr',{'total':300,'items':items+[dict(chg,chk='ok')]},400)
                update('quotations','qr',{'total':300,'items':[line('b','13',lk='1'),chg]},400)
                update('quotations','qr',{'total':300,'items':items+[chg]})
                update('quotations','qr',{'items':items+[dict(chg,rate='1',chk='ok')]},400)
                update('quotations','qr',{'items':items+[dict(chg,chk='ok',chk_by='u1')]})
                update('quotations','qr',{'total':100,'items':items},400)
                # The steps nobody asked for go away once: unused ones are removed, a used one stays inactive.
                steps=lambda:{r['id']:r['data'].get('status') for r in c.call('list&path=masters/job-steps/rows')['docs']}
                assert set(steps())=={'step-printing','step-laser','step-fabrication','step-cutting'}
                for n in ['Lamination','Painting','LED Wiring']:put('masters/job-steps/rows','step-'+n.lower().replace(' ','-'),{'name':n,'status':'Active'})
                put('job_assign','ap',{'job_id':'jr','stage':'Painting'})
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='job-steps-v2'");db.commit();db.close()
                left=steps();assert len(left)==5 and left['step-painting']=='Inactive' and left['step-printing']=='Active',left
                # The quotations team creates projects without Projects department access.
                import hashlib
                salt='0123456789abcdef0123456789abcdef';password='EmployeePassword123'
                user={'name':'Quotation Team','email':'q@example.invalid','pw_salt':salt,'pw_hash':hashlib.pbkdf2_hmac('sha256',password.encode(),salt.encode(),120000).hex(),'allowed_views':['quotations.pending-create']}
                put('masters/users/rows','quser',user)
                put('quotations','q2',{'status':'Approved','customer_id':'c1'})
                employee=Client(c.base);employee.login('Quotation Team',password)
                employee.call('set',{'path':'projects','id':'p3','data':{'quotation_id':'q2','status':'In Progress'}})
                # Recce documents: PPT, Excel, Word, CSV and ZIP are accepted when the content matches the name; web pages and programs are not.
                import io, zipfile, urllib.request
                def ooxml(kind):
                    b=io.BytesIO();z=zipfile.ZipFile(b,'w');z.writestr('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/%s" ContentType="x"/></Types>'%kind);z.writestr('_rels/.rels','<r/>');z.writestr(kind,'<x/>');z.close();return b.getvalue()
                ole=bytes.fromhex('d0cf11e0a1b11ae1')+b'\0'*1024
                for name,data,typ in [('site.pptx',ooxml('ppt/presentation.xml'),'presentationml'),('sizes.xlsx',ooxml('xl/workbook.xml'),'spreadsheetml'),('old.ppt',ole,'ms-powerpoint'),('old.xls',ole,'ms-excel'),('list.csv',b'a,b\n1,2\n','text/csv'),('photos.zip',ooxml('a.txt'),'application/zip')]:
                    up=c.upload(data,name,'application/octet-stream');assert typ in up['contentType'],(name,up)
                    req=urllib.request.Request(c.base+'?action=blob&id='+up['id']);resp=c.opener.open(req);assert 'attachment' in resp.headers['Content-Disposition'] and resp.headers['X-Content-Type-Options']=='nosniff',resp.headers
                for name,data in [('evil.xlsx',b'<html><script>alert(1)</script></html>'),('run.ppt',b'MZ'+b'\0'*600),('page.html',b'<html></html>'),('x.svg',b'<svg xmlns="http://www.w3.org/2000/svg"/>')]:c.upload(data,name,'application/octet-stream',expected=400)
                pdf=c.upload(b'%PDF-1.4\n%test\n','a.pdf');resp=c.opener.open(urllib.request.Request(c.base+'?action=blob&id='+pdf['id']));assert resp.headers['Content-Disposition'].startswith('inline')
                # Delete a recce: only an Admin; not while a Work Order has it; everything against it goes and no copy is kept.
                photo2=c.upload(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j4o0AAAAASUVORK5CYII='),'doc.png','image/png')
                put('recce','rx',{'no':'REC-77','units':2,'lead_id':'l1','ppt':{'id':photo2['id'],'name':'doc.png'}});put('recce_updates','ux1',{'recce_id':'rx'});put('recce_updates','ux2',{'recce_id':'rx'});put('recce_updates','uy',{'recce_id':'ry'})
                put('leads/l1/followups','fw',{'status':'Assign Work','remarks':'x','work_nos':['REC-77','DSN-1']})
                put('masters/users/rows','rs',dict(user,name='Recce Staff',email='rs@example.invalid',allowed_views=['recce.master','recce.in-progress']))
                rstaff=Client(c.base);rstaff.login('Recce Staff',password);r=rstaff.call('delete',{'path':'recce','id':'rx'},expected=400);assert 'Only an Admin' in json.dumps(r),r
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10)
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('work_orders','wx',?)",[json.dumps({'no':'WO-7','status':'Issued','lines':[{'kind':'recce','source_id':'rx'}]})])
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('work_orders','wz',?)",[json.dumps({'no':'WO-8','status':'Cancelled','lines':[{'kind':'recce','source_id':'rx'},{'kind':'designs','source_id':'dz'}]})])
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('message_log','m1',?)",[json.dumps({'event':'recce_assigned','ref':'recce/rx','status':'sent'})])
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('message_log','m2',?)",[json.dumps({'event':'recce_assigned','ref':'recce/ry','status':'sent'})]);db.commit()
                r=c.call('delete',{'path':'recce','id':'rx'},expected=400);assert 'WO-7' in json.dumps(r),r
                db.execute("UPDATE umang_documents SET body=? WHERE collection_path='work_orders' AND id='wx'",[json.dumps({'no':'WO-7','status':'Cancelled','lines':[{'kind':'recce','source_id':'rx'}]})]);db.commit()
                update('recce','rx',{'delete_reason':'Entered twice'});delete('recce','rx')
                assert c.call('get&path=recce&id=rx')['data'] is None and c.call('get&path=recce_updates&id=ux1')['data'] is None and c.call('get&path=recce_updates&id=uy')['data']
                rows=lambda p:{i:json.loads(b) for i,b in db.execute("SELECT id,body FROM umang_documents WHERE collection_path=?",[p])}
                assert not rows('deleted_records') and 'm1' not in rows('message_log') and 'm2' in rows('message_log')
                assert 'wx' not in rows('work_orders') and rows('work_orders')['wz']['lines']==[{'kind':'designs','source_id':'dz'}]
                assert rows('leads/l1/followups')['fw']['work_nos']==['DSN-1']
                assert not db.execute("SELECT 1 FROM umang_files WHERE id=?",[photo2['id']]).fetchone() and not (root/'config/umang-uploads'/photo2['id']).exists()
                # A recce deleted before this change: its kept copy and everything against it go once, by themselves.
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('deleted_records','old',?)",[json.dumps({'path':'recce','id':'rold','body':{'no':'REC-5','lead_id':'l1'},'children':[]})])
                db.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('message_log','m3',?)",[json.dumps({'ref':'recce/rold'})]);db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='recce-purge-v1'");db.commit()
                c.call('get&path=recce&id=x');assert not rows('deleted_records') and 'm3' not in rows('message_log');db.close()
                # Only the checker of a quotation, or an Admin, marks it checked.
                put('quotations','qc1',{'status':'Pending Checking','customer_id':'c1','checker':'zz'})
                r=employee.call('update',{'path':'quotations','id':'qc1','data':{'status':'Pending Sending'}},expected=400);assert 'or an Admin' in json.dumps(r),r
                update('masters/users/rows','quser',{'name':'Quotation Team'});update('quotations','qc1',{'checker':'quser'})
                employee.call('update',{'path':'quotations','id':'qc1','data':{'status':'Pending Sending'}})
                put('quotations','qc2',{'status':'Pending Checking','customer_id':'c1','checker':'zz'});update('quotations','qc2',{'status':'Pending Sending'})
                # Job numbers are given by the server in the same save: next of the year, none twice, none lost by a failed save.
                import threading
                put('projects','pj',{'status':'In Progress','customer_id':'c1'})
                jn=lambda i:c.call('get&path=jobs&id='+i)['data']
                job=lambda i,status=200,**k:put('jobs',i,dict({'rework':{'ref':'test'},'project_id':'pj','date':'2026-12-24','items':[]},**k),status)
                job('ja');base=jn('ja')['seq'];assert jn('ja')['no']=='26/27 - %d'%base and jn('ja')['fy']=='26-27'
                job('jbad',items=[{'lid':'L1','src':'q:1','qty':1}],status=400)
                job('jb');assert jn('jb')['seq']==base+1,'a failed save takes no number'
                job('jc',no='26/27 - %d'%(base+1),status=400)
                cs=[];[cs.append(Client(c.base)) for _ in range(4)];[x.login() for x in cs]
                th=[threading.Thread(target=lambda x=x,i=i:x.call('set',{'path':'jobs','id':'jt%d'%i,'data':{'rework':{'ref':'t'},'project_id':'pj','date':'2026-12-24','items':[]}})) for i,x in enumerate(cs)];[t.start() for t in th];[t.join() for t in th]
                got=sorted(jn('jt%d'%i)['seq'] for i in range(4));assert got==[base+2,base+3,base+4,base+5],got
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);db.execute("UPDATE umang_documents SET body=? WHERE collection_path='counters' AND id='job-26-27'",[json.dumps({'next':900})]);db.commit();db.close()
                job('jd');assert jn('jd')['seq']==900,'a starting number set for the year is kept'
                job('jf',date='2027-04-01');assert jn('jf')['no']=='27/28 - 1'
                # DC numbers the same way; the highest number of the year, typed by hand before, is followed.
                dn=lambda i:c.call('get&path=dispatches&id='+i)['data'];dc=lambda i,status=200,**k:put('dispatches',i,dict({'project_id':'pj','date':'2026-12-25','items':[]},**k),status)
                dc('dq0',no='26/27 - 456',seq=456,fy='26-27');dc('dq1');assert (dn('dq1')['no'],dn('dq1')['seq'],dn('dq1')['fy'])==('26/27 - 457',457,'26-27')
                dc('dqx',no='26/27 - 457',status=400);th=[threading.Thread(target=lambda x=x,i=i:x.call('set',{'path':'dispatches','id':'dt%d'%i,'data':{'project_id':'pj','date':'2026-12-25','items':[]}})) for i,x in enumerate(cs)];[t.start() for t in th];[t.join() for t in th]
                assert sorted(dn('dt%d'%i)['seq'] for i in range(4))==[458,459,460,461];update('dispatches','dq1',{'remarks':'x'});assert dn('dq1')['no']=='26/27 - 457'
                dc('dq2',date='2027-04-01');assert dn('dq2')['no']=='27/28 - 1'
                # Rights table: View only, Add, Edit; masters exactly; Data Own only for chosen sections.
                def mk(uid,name,**k):
                    put('masters/users/rows',uid,dict(user,name=name,email=uid+'@example.invalid',**k));cl=Client(c.base);cl.login(name,password);return cl
                # Staff get the mark is_admin on the users with an active role Admin, and no role, mail or rights of anybody (Checker box of a quotation, owner 26/12/2026).
                put('masters/user-roles/rows','radm',{'name':' admin ','status':'Active'});put('masters/user-roles/rows','rman',{'name':'Admin Assistant','status':'Active'})
                put('masters/users/rows','uadm',dict(user,name='Boss One',role_id='radm',email='boss@example.invalid'));put('masters/users/rows','uman',dict(user,name='Helper Two',role_id='rman',email='helper@example.invalid'))
                staff=mk('stf','Checker Staff',allowed_views=['quotations.add'],perm_add=['quotations.add']);US='masters/users/rows';MA='masters/firm/rows'
                def poll(cl,vers=''):
                    r=cl.call('batch&paths=%s,%s&vers=%s'%(US,MA,vers));return r,','.join([r['vers'][US],r['vers'][MA]])
                r,tok=poll(staff);by={x['id']:x['data'] for x in r['lists'][US]};assert by['uadm'].get('is_admin') is True and 'is_admin' not in by['uman'] and 'is_admin' not in by['stf'],by
                assert set(by['uadm'])<={'name','status','designation_id','signature','is_admin'} and 'boss@example.invalid' not in json.dumps(r),by['uadm']
                r,tok2=poll(staff,tok);assert not r['lists'] and not r['delta'] and tok2.split(':')[0]==tok.split(':')[0],'nothing is sent twice'
                # a device that kept its lists from before gets the user list new, the other lists not
                old='v:'+tok.split(':')[-1];r,_=poll(staff,old+','+old);assert list(r['lists'])==[US],list(r['lists'])
                assert {x['id']:x['data'] for x in staff.call('list&path='+US)['docs']}['uadm'].get('is_admin') is True and staff.call('get&path=%s&id=uadm'%US)['data'].get('is_admin') is True
                # the role is taken away from the name: the list comes again without the mark
                update('masters/user-roles/rows','radm',{'status':'Inactive'});r,tok3=poll(staff,tok);assert US in r['lists'] and not any(x['data'].get('is_admin') for x in r['lists'][US]) and MA not in r['lists'];update('masters/user-roles/rows','radm',{'status':'Active'})
                a_=c.call('batch&paths=%s&vers='%US);assert a_['vers'][US].startswith('m:') and not any('is_admin' in x['data'] for x in a_['lists'][US]),'an Admin has the roles themselves'
                vo=mk('pv','View Only',allowed_views=['leads.in-progress','master:m-customers'],perm_add=[],perm_edit=[])
                vo.call('set',{'path':'leads','id':'lv1','data':{'customer_id':'c1','firm_id':'f1'}},expected=403);vo.call('update',{'path':'masters/customers/rows','id':'c1','data':{'address':'x'}},expected=403)
                ad=mk('pa','Adder',allowed_views=['leads.add','master:m-customers'],perm_add=['leads.add','master:m-customers'],perm_edit=[])
                ad.call('set',{'path':'masters/customers/rows','id':'cn1','data':dict(customer,name='New Co')});ad.call('update',{'path':'masters/customers/rows','id':'cn1','data':{'address':'y'}},expected=403)
                ad.call('set',{'path':'leads','id':'la1','data':{'customer_id':'c1','firm_id':'f1','owner_id':'pa'}})
                ed=mk('pe','Editor',allowed_views=['leads.in-progress','master:m-customers'],perm_add=[],perm_edit=['leads.in-progress','master:m-customers'])
                ed.call('set',{'path':'leads','id':'le1','data':{'customer_id':'c1','firm_id':'f1'}},expected=403);ed.call('update',{'path':'leads','id':'la1','data':{'remarks':'ok'}});ed.call('update',{'path':'masters/customers/rows','id':'cn1','data':{'address':'z'}})
                ed.call('set',{'path':'masters/customers/rows','id':'cn2','data':dict(customer,name='Other Co')},expected=403)
                put('masters/users/rows','pv',dict(user,name='View Only',email='pv@example.invalid',allowed_views=['x.y'],perm_add=7),400)
                # The person a recce is given to updates it and its document with View only; nothing else on it, and not the recce of others.
                rv=mk('pr','Recce Person',allowed_views=['recce.in-progress'],perm_add=[],perm_edit=[],data_own=['recce']);ra=mk('pq','Recce Adder',allowed_views=['recce.in-progress'],perm_add=['recce.in-progress'],perm_edit=[])
                for i,k in [('rm1',{'ppt_by':'pr','vendor_id':'v1'}),('rm2',{'assigned_to':'pr'}),('rm3',{'assigned_to':'zz'})]:put('recce',i,dict({'no':i,'units':2,'lead_id':'l1','customer_id':'c1','status':'In Progress'},**k))
                for i in ['rm1','rm2']:
                    rv.call('set',{'path':'recce_updates','id':'u'+i,'data':{'recce_id':i,'completed':1,'by':'pr'}});rv.call('update',{'path':'recce','id':i,'data':{'done':{'completed':1},'status':'In Progress'}});assert c.call('get&path=recce&id='+i)['data']['done']['completed']==1
                    rv.call('update',{'path':'recce','id':i,'data':{'assigned_to':'zz'}},expected=403);rv.call('update',{'path':'recce','id':i,'data':{'status':'Canceled'}},expected=403);rv.call('update',{'path':'recce_updates','id':'u'+i,'data':{'recce_id':'rm3'}},expected=403)
                for who in (rv,):who.call('set',{'path':'recce_updates','id':'uz9','data':{'recce_id':'rm3','completed':1}},expected=403);who.call('update',{'path':'recce','id':'rm3','data':{'status':'Completed'}},expected=403)
                assert c.call('get&path=recce_updates&id=uz9')['data'] is None,'no entry without its recce'
                # What a screen lets a person enter is saved: Add or Edit on a screen where work is done is enough for that work, also where it writes in another section.
                ra.call('set',{'path':'recce_updates','id':'uz8','data':{'recce_id':'rm3','completed':1}});ra.call('update',{'path':'recce','id':'rm3','data':{'done':{'completed':1}}})
                fu={'status':'Pending Follow Up','remarks':'1st Follow-up','auto':True};lead=lambda i:put('leads',i,{'customer_id':'c1','firm_id':'f1','status':'In Progress'})
                for n,(a,e) in enumerate([(1,0),(0,1),(1,1)]):
                    k=['leads.pending-assignee'];w=mk('wk%d'%n,'Worker %d'%n,allowed_views=k,perm_add=k if a else [],perm_edit=k if e else []);l='lw%d'%n;lead(l)
                    w.call('update',{'path':'leads','id':l,'data':{'assigned_to':'pr','last_fu':fu}});w.call('set',{'path':'leads/'+l+'/followups','id':'f1','data':fu})
                    w.call('set',{'path':'recce','id':'rw%d'%n,'data':{'lead_id':l,'source_locked':True,'units':1,'customer_id':'c1'}});w.call('set',{'path':'recce','id':'rx%d'%n,'data':{'units':1,'customer_id':'c1'}},expected=403);w.call('update',{'path':'recce','id':'rw%d'%n,'data':{'units':2}},expected=403)
                    w.call('set',{'path':'masters/part-names/rows','id':'pw%d'%n,'data':{'name':'Lead Name %d'%n,'status':'Active'}},expected=403)
                qf=mk('qf','Quote Follower',allowed_views=['quotations.follow-ups'],perm_add=[],perm_edit=['quotations.follow-ups']);put('quotations','qfu',{'customer_id':'c1','lead_id':'lw0','status':'Pending Checking'})
                qf.call('set',{'path':'leads/lw0/followups','id':'f2','data':{'status':'Follow Up Again','remarks':'x','quotation_id':'qfu'}});qf.call('update',{'path':'leads','id':'lw0','data':{'last_fu':fu}})
                qf.call('set',{'path':'leads/lw1/followups','id':'f2','data':{'status':'Follow Up Again','remarks':'x','quotation_id':'qfu'}},expected=403);qf.call('update',{'path':'leads','id':'lw1','data':{'last_fu':fu}},expected=403);qf.call('update',{'path':'leads','id':'lw0','data':{'last_fu':fu,'owner_id':'qf'}},expected=403)
                nm={'name':'Brand New Item','status':'Active'};qf.call('set',{'path':'masters/part-names/rows','id':'pn1','data':nm},expected=403)   # the + is not shown to this person
                # View only never saves any of it, and Add on the form for a new entry does not change old ones.
                vk=['leads.pending-assignee','quotations.follow-ups','invoices.add-receipt','invoices.pending-tally'];vv=mk('vv','Views Only',allowed_views=vk,perm_add=[],perm_edit=[])
                for p,i,d in [('leads','lw0',{'last_fu':fu}),('quotations','qfu',{'remarks':'x'})]:vv.call('update',{'path':p,'id':i,'data':d},expected=403)
                for p in ['leads/lw0/followups','masters/part-names/rows','masters/uom/rows','recce']:vv.call('set',{'path':p,'id':'vvx','data':dict(nm,name='Never',lead_id='lw0',source_locked=True,quotation_id='qfu')},expected=403)
                ad.call('update',{'path':'leads','id':'lw0','data':{'remarks':'x'}},expected=403)
                # A money button on another screen of Invoices: the view of its own screen and a right to save in Invoices. Not from another section.
                rc={'cmd':'save','customer_id':'','firm_id':''}
                m1=mk('mo1','Money One',allowed_views=['invoices.add-receipt','invoices.client-ledger'],perm_add=[],perm_edit=['invoices.client-ledger']);m2=mk('mo2','Money Two',allowed_views=['invoices.add-receipt','leads.in-progress'],perm_add=[],perm_edit=['leads.in-progress']);m3=mk('mo3','Money Three',allowed_views=['invoices.client-ledger'],perm_add=[],perm_edit=['invoices.client-ledger'])
                assert 'Choose a client' in json.dumps(m1.call('receipt',rc,expected=400))
                for x in (vv,m2,m3):x.call('receipt',rc,expected=403)
                # Data: Own only for leads, All for recce, whatever the role; role Employee with nothing Own sees all.
                put('masters/user-roles/rows','emp',{'name':'Employee'})
                ow=mk('po','Own Leads',allowed_views=['leads.in-progress','recce.in-progress'],data_own=['leads'])
                b=ow.call('batch&paths=leads,recce&vers=');ids=lambda p:{r['id'] for r in b['lists'][p] if not r['data'].get('_p')}
                put('leads','lown',{'customer_id':'c1','firm_id':'f1','owner_id':'po'});b=ow.call('batch&paths=leads,recce&vers=');assert ids('leads')=={'lown'},ids('leads')
                assert all(r['data'].get('owner_id')=='po' or r['data'].get('assigned_to')=='po' or r['data'].get('_p') for r in b['lists']['leads'])
                allr={r['id'] for r in c.call('batch&paths=recce&vers=')['lists']['recce']};assert ids('recce')==allr,(ids('recce'),allr)
                ea=mk('pz','Emp All',allowed_views=['leads.in-progress'],role_id='emp',data_own=[])
                assert {r['id'] for r in ea.call('batch&paths=leads&vers=')['lists']['leads'] if not r['data'].get('_p')}=={r['id'] for r in c.call('batch&paths=leads&vers=')['lists']['leads']}
                el=mk('py','Emp Legacy',allowed_views=['leads.in-progress'],role_id='emp')
                assert not any(r['id']=='la1' and not r['data'].get('_p') for r in el.call('batch&paths=leads&vers=')['lists']['leads'])
                # A lead and its project are one file: lead owner, lead assigned person, project owner and project controller see all of it; a person with one task sees that task.
                screens=['leads.in-progress','recce.in-progress','design.in-progress','quotations.master','projects.in-progress','complaints.all']
                everything=['leads','recce','design','quotations','projects','invoices','complaints','outsource']
                P={n:mk('f'+n,'File '+n,allowed_views=screens,data_own=everything) for n in ['lowner','lassign','powner','pctrl','recce','other']}
                put('leads','fl',{'lead_no':'F5','customer_id':'c1','firm_id':'f1','owner_id':'flowner','assigned_to':'flassign'});put('leads/fl/followups','ff1',{'status':'Follow Up Again','remarks':'call'})
                put('leads','fz',{'lead_no':'Z','customer_id':'c1','firm_id':'f1','owner_id':'zz'})
                put('projects','fp',{'status':'In Progress','customer_id':'c1','lead_id':'fl','owner':'fpowner','controller':'fpctrl'});more('projects','fp2',{'status':'In Progress','customer_id':'c1','lead_id':'fl','owner':'zz','controller':'zz'});put('projects','fpz',{'status':'In Progress','customer_id':'c1','lead_id':'fz','owner':'zz'})
                put('recce','frl',{'units':1,'lead_id':'fl','assigned_to':'frecce'});put('recce','frp',{'units':1,'lead_id':'fl','project_id':'fp','assigned_to':'zz'});put('recce','frz',{'units':1,'lead_id':'fz','assigned_to':'zz'})
                put('designs','fdl',{'count':1,'lead_id':'fl','designer':'zz'});put('quotations','fq',{'status':'Pending Checking','customer_id':'c1','lead_id':'fl','made_by':'zz','sales_person':'zz'});put('quotations','fqz',{'status':'Approved','customer_id':'c1','lead_id':'fz','made_by':'zz'})
                put('complaints','fc',{'project_id':'fp','status':'Open','assigned_to':'zz'});put('jobs','fj',{'rework':{'ref':'t'},'project_id':'fp','date':'2026-12-24','items':[]});put('job_assign','fa',{'job_id':'fj','stage':'Printing','assignee':'zz'})
                allp='leads,recce,designs,quotations,projects,jobs,job_assign,complaints'
                def shown(cl,top=1):
                    r=cl.call('batch&paths='+allp+'&vers=')['lists'];return {p:sorted(x['id'] for x in r[p] if x['data'].get('_p',0)<=(0 if p in ('leads','recce','designs','quotations','projects','complaints') else top) and x['id'].startswith('f')) for p in allp.split(',')}
                full={'leads':['fl'],'recce':['frl','frp'],'designs':['fdl'],'quotations':['fq'],'projects':['fp'],'jobs':['fj'],'job_assign':['fa'],'complaints':['fc']}
                for n in ['powner','pctrl']:v=shown(P[n]);assert v==full,(n,v)
                for n in ['lowner','lassign']:v=shown(P[n]);assert v==dict(full,projects=['fp','fp2']),(n,v)
                v=shown(P['recce']);assert v==dict({k:[] for k in full},recce=['frl']),v
                v=shown(P['other']);assert v=={k:[] for k in full},v
                assert P['pctrl'].call('list&path=leads/fl/followups')['docs'] and not P['recce'].call('list&path=leads/fl/followups')['docs']
                # Data: All in one section does not open the sections set to Own only.
                mixed=mk('fmix','File mixed',allowed_views=screens,data_own=['recce','quotations','complaints']);v=shown(mixed)
                assert v['leads']==['fl','fz'] and v['projects']==['fp','fp2','fpz'] and v['recce']==[] and v['quotations']==[] and v['complaints']==[],v
                # Pending Prepare Quotation (owner, 25/12/2026): who may open it gets every open project that has no quotation yet, marked _nq; of a project that is not their own only the short form, which can't be saved.
                # With Own only for Quotations: only their own projects (owner, 26/12/2026). So the others below have Data: All for Quotations and Own only for the rest.
                NP=lambda i,**k:put('projects',i,dict({'status':'In Progress','no':'N/'+i,'customer_id':'c1','firm_id':'f1','owner':'zz','date':'2026-12-25','remarks':'HIDDEN','po_no':'HIDDEN','billing_name':'HIDDEN','sheet_contact_number':'9000000009'},**k))
                for i in ['n1','n2','n3','n4','n5']:NP(i,**{'n4':{'status':'Completed'},'n5':{'order_canceled':{'by':'zz','date':'2026-12-25','reason':'x'}}}.get(i,{}))
                put('quotations','nq6',{'status':'Approved','customer_id':'c1','made_by':'zz'});NP('n6',quotation_id='nq6');NP('n7',owner='qp')
                put('quotations','nq2',{'status':'Pending Checking','customer_id':'c1','project_id':'n2','made_by':'zz'});put('quotations','nq3',{'status':'Canceled','customer_id':'c1','project_id':'n3','made_by':'zz'})
                qv=['quotations.prepare','quotations.add'];qp=mk('qp','Quote Preparer',allowed_views=qv,perm_add=['quotations.add'],perm_edit=['quotations.prepare'],data_own=[x for x in everything if x!='quotations'])
                def noq(cl):
                    r=cl.call('batch&paths=projects&vers=')['lists']['projects'];return {x['id']:x['data'] for x in r if x['data'].get('_nq') and x['id'].startswith('n')},json.dumps([x for x in r if x['id'].startswith('n') and x['id']!='n7'])
                got,raw=noq(qp);assert sorted(got)==['n1','n3','n7'],sorted(got)
                assert 'HIDDEN' not in raw and '9000000009' not in raw and got['n1']['_p']==2 and got['n1']['_np']==1 and (got['n1']['no'],got['n1']['customer_id'],got['n1']['owner'],got['n1']['date'],got['n1']['firm_id'])==('N/n1','c1','zz','2026-12-25','f1') and got['n1']['rec_at'],got['n1']
                assert got['n7']['remarks']=='HIDDEN' and '_p' not in got['n7'] and '_np' not in got['n7'],'their own project in full'
                # A Demo project waits for a quotation too, the others that are free of cost do not (owner, 30/12/2026).
                put('masters/users/rows','naj',dict(user,name='Amit Jain',email='naj@example.invalid'));NP('nd',purpose='Demo',approved_by='naj');NP('ns',purpose='Sample',approved_by='naj');NP('nw',purpose='Warranty',approved_by='naj');NP('nc',purpose='Charity',approved_by='naj');g1,_=noq(qp);assert sorted(g1)==['n1','n3','n7','nd'] and g1['nd']['_np']==1,sorted(g1)
                for i in ['nd','ns','nw','nc']:update('projects',i,{'status':'Completed'})
                # Without the view right nothing more is sent; a person who sees all projects but only their own quotations is told the truth too.
                g2,raw2=noq(mk('qn','Not Allowed',allowed_views=['quotations.master'],data_own=everything));assert g2=={} and raw2=='[]',raw2
                g3,_=noq(mk('qa','All Projects',allowed_views=qv,data_own=['quotations']));assert g3=={},sorted(g3)
                NP('n8',controller='qo');put('leads','nl',{'customer_id':'c1','firm_id':'f1','owner_id':'qo'});NP('n9',lead_id='nl');qo=mk('qo','Own Quotes',allowed_views=qv,data_own=everything);g4,raw4=noq(qo);assert sorted(g4)==['n8','n9'] and '_np' not in raw4,sorted(g4)
                for i in ['n8','n9']:update('projects',i,{'status':'Completed'})
                assert not any(x['data'].get('_nq') for x in c.call('batch&paths=projects&vers=')['lists']['projects']),'the owner app works it out itself'
                # The short form is never saved over the project, also by a person who may edit projects.
                qe=mk('qe','Quote Editor',allowed_views=qv+['projects.in-progress'],perm_add=['quotations.add'],perm_edit=['projects.in-progress'],data_own=[x for x in everything if x!='quotations'])
                for act,d in [('update',{'remarks':'x'}),('set',{'status':'In Progress','no':'N/n1','customer_id':'c1'}),('delete',None)]:
                    e=qe.call(act,dict({'path':'projects','id':'n1'},**({'data':d} if d else {})),expected=403);assert 'not in your part' in json.dumps(e),e
                assert c.call('get&path=projects&id=n1')['data']['remarks']=='HIDDEN'
                # They make its quotation; then it leaves the list, for everybody.
                qp.call('set',{'path':'quotations','id':'nq1','data':{'status':'Approved','made_for':'project','customer_id':'c1','firm_id':'f1','project_id':'n1','made_by':'qp','date':'2026-12-25','total':118,'items':[]}})
                assert sorted(noq(qp)[0])==['n3','n7'] and sorted(noq(qe)[0])==['n3','n7'];assert '_nq' not in c.call('get&path=projects&id=n1')['data']
                c.call('update',{'path':'projects','id':'n3','data':{'remarks':'y','_nq':1,'_np':1}});r=c.call('get&path=projects&id=n3')['data'];assert '_nq' not in r and '_np' not in r,'the marks are never stored'
                # Own only in Quotations: Pending Prepare, Checking and Sending too. Checking also brings what the person is the Checker of, only while it waits, and only with the view right.
                QS=['quotations.prepare','quotations.checking','quotations.sending','quotations.master'];put('leads','ol',{'customer_id':'c1','firm_id':'f1','owner_id':'own1'});put('projects','op',{'status':'In Progress','customer_id':'c1','owner':'zz','controller':'own1'})
                for i,s,k in [('w1','Pending Prepare Quotation',{}),('w2','Pending Prepare Quotation',{'assigned_to':'own1'}),('w3','Pending Checking',{'checker':'zz'}),('w4','Pending Checking',{'checker':'own1'}),('w5','Pending Checking',{'made_by':'own1','checker':'zz'}),('w6','Pending Sending',{'checker':'own1'}),('w7','Pending Sending',{'sales_person':'own1'}),('w8','Pending Sending',{'lead_id':'ol'}),('w9','Pending Checking',{'project_id':'op'})]:put('quotations','o'+i,dict({'status':s,'customer_id':'c1','made_by':'zz','assigned_to':'zz','sales_person':'zz','remarks':'HIDE '+i},**k))
                def qs(cl):
                    r=cl.call('batch&paths=quotations&vers=')['lists']['quotations'];return {x['id'][1:]:x['data'].get('_p',0) for x in r if x['id'].startswith('ow')}
                o1=mk('own1','Own One',allowed_views=QS,data_own=['quotations']);want={'w2':0,'w4':2,'w5':0,'w7':0,'w8':0,'w9':0};assert qs(o1)==want,qs(o1)
                assert qs(mk('own1','Own One',allowed_views=QS,role_id='emp'))==want,'the role Employee without the table'
                assert qs(mk('own1','Own One',allowed_views=['quotations.master'],data_own=['quotations']))=={k:v for k,v in want.items() if k!='w4'}
                assert set(qs(mk('own1','Own One',allowed_views=QS,data_own=['leads'])))=={'w%d'%n for n in range(1,10)},'Data: All shows all'
                o1=mk('own1','Own One',allowed_views=QS,perm_add=[],perm_edit=QS,data_own=['quotations']);o1.call('update',{'path':'quotations','id':'ow3','data':{'remarks':'x'}},expected=403);o1.call('update',{'path':'quotations','id':'ow6','data':{'remarks':'x'}},expected=403)
                o1.call('update',{'path':'quotations','id':'ow4','data':{'status':'Pending Sending'}});assert 'w4' not in qs(o1)
                # A browser that still holds the lists of the older rule gets them again, although no record has changed.
                t=o1.call('batch&paths=quotations&vers=')['vers']['quotations'];assert 'r6-' in t and not o1.call('batch&paths=quotations&vers='+t)['lists'];old=t.split('r6-')[0]+'-'+'0'*16;assert o1.call('batch&paths=quotations&vers='+old)['lists'].get('quotations')
                # Installation became a section of its own (owner, 26/12/2026). The rights given while its screens stood in Recce go with them, and so does the Data choice of Recce; nobody gets more or less.
                IT=['assign-installation','pending-installation','installation-pending','installation-master'];RO=['recce.'+x for x in IT];IN=['installation.'+x for x in IT]
                shapes={'i1':dict(allowed_views=RO+['recce.in-progress'],perm_add=RO[:2],perm_edit=[RO[1],'recce.in-progress'],data_own=['recce','design','projects']),'i2':dict(allowed_views=RO,perm_add=[],perm_edit=[RO[1]],data_own=[]),'i3':dict(allowed_views=None,data_own=['recce']),'i4':dict(allowed_views=['recce.in-progress'],data_own=['recce','projects']),'i5':dict(allowed_views=[RO[1]],role_id='emp'),'i6':dict(allowed_views=['design.master'],data_own=['design','projects'])}
                for k,v in shapes.items():put('masters/users/rows',k,dict(user,name='Moved '+k,email=k+'@example.invalid',status='Active'))
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);raw={}
                for k,v in shapes.items():
                    b=json.loads(db.execute("SELECT body FROM umang_documents WHERE collection_path='masters/users/rows' AND id=?",[k]).fetchone()[0]);[b.pop(x,None) for x in ('allowed_views','perm_add','perm_edit','data_own','role_id')];b.update(v);raw[k]=b;db.execute("UPDATE umang_documents SET body=? WHERE collection_path='masters/users/rows' AND id=?",[json.dumps(b),k])
                db.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='installation-section-v1'");db.commit();db.close()
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10);R=lambda p,i,b:db.execute('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',[p,i,json.dumps(b)])
                N=[('in1','i1'),('in5','i5'),('inz','zz')] # each on a job of its own: with their own job a person also gets its other installations, so that the quantities are right
                R('dispatches','idc',{'no':'IDC','project_id':'pj','date':'2026-12-26','installation':True,'items':[{'job_id':'j'+i,'lid':'L','qty':3} for i,w in N]})
                for i,w in N:
                    R('jobs','j'+i,{'no':'J'+i,'project_id':'pj','date':'2026-12-24','status':'In Progress','items':[{'lid':'L','item_id':'x','qty':3,'steps':[]}]})
                    R('installations',i,{'dispatch_id':'idc','job_id':'j'+i,'lid':'L','project_id':'pj','qty':3,'done':0,'closed':False,'assignee':w,'date':'2026-12-26','target':'2026-12-30','log':[]})
                db.execute("INSERT INTO umang_changes(path,id) VALUES('*','*')");db.commit();db.close()
                got={k:c.call('get&path=masters/users/rows&id='+k)['data'] for k in shapes};V=lambda k:(got[k].get('allowed_views'),got[k].get('perm_add'),got[k].get('perm_edit'),got[k].get('data_own'))
                assert V('i1')==(IN+['recce.in-progress'],IN[:2],[IN[1],'recce.in-progress'],['recce','design','projects','installation']),V('i1');assert V('i2')==(IN,[],[IN[1]],[]),V('i2')
                assert V('i3')==(None,None,None,['recce','installation']) and V('i4')==(['recce.in-progress'],None,None,['recce','projects','installation']),(V('i3'),V('i4'));assert V('i5')==([IN[1]],None,None,None) and V('i6')==(['design.master'],None,None,['design','projects']),(V('i5'),V('i6'))
                keep=lambda b:{k:v for k,v in b.items() if k not in ('allowed_views','perm_add','perm_edit','data_own','pw_hash','pw_salt','has_password')};assert all(keep(got[k])==keep(raw[k]) for k in shapes),'nothing else of a user changes'
                def login(k):
                    x=Client(c.base);x.login('Moved '+k,password);return x
                def seen(k):
                    x=login(k);return sorted(r['id'] for r in x.call('batch&paths=installations&vers=')['lists']['installations'] if r['id'] in ('in1','in5','inz')),x
                s1,x1=seen('i1');assert s1==['in1'],s1;s2,x2=seen('i2');assert s2==['in1','in5','inz'],s2;s5,x5=seen('i5');assert s5==['in5'],s5;assert seen('i4')[0]==[] and seen('i6')[0]==[]
                U1=lambda x,i,e=200:x.call('update',{'path':'installations','id':i,'data':{'done':1}},expected=e);U1(x1,'in1');U1(x1,'inz',403);U1(x2,'inz');U1(x5,'in5');U1(login('i6'),'in1',403)
                x2.call('set',{'path':'recce','id':'ri2','data':{'units':1,'lead_id':'l1','customer_id':'c1'}},expected=403);x1.call('update',{'path':'recce','id':'rm1','data':{'units':3}},expected=403)
                # A page opened before the change still sends the older names: saved under the new ones. The choice made in the new table stays as it is.
                put('masters/users/rows','i7',dict(user,name='Moved i7',email='i7@example.invalid',allowed_views=RO,perm_add=RO,perm_edit=RO,data_own=['recce']));z=c.call('get&path=masters/users/rows&id=i7')['data'];assert (z['allowed_views'],z['perm_add'],z['data_own'])==(IN,IN,['recce','installation']),z
                put('masters/users/rows','i7',dict(user,name='Moved i7',email='i7@example.invalid',allowed_views=IN+['recce.in-progress'],perm_add=IN,perm_edit=IN,data_own=['recce']));c.call('batch&paths=leads&vers=');z=c.call('get&path=masters/users/rows&id=i7')['data'];assert z['data_own']==['recce'],z['data_own'];assert seen('i7')[0]==['in1','in5','inz']
                print('Operational backend checks passed: required fields, references, protected masters, follow-up remarks, real screenshot proof, inherited locks, duplicate prevention and quotation-team access.')
            finally:proc.terminate();proc.wait(timeout=10)
if __name__=='__main__':main()
