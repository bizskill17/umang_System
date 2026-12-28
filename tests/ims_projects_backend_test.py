"""A project made here is made in the Inventory system by itself (owner, 28/12/2026). A made-up Inventory system on a port of its own; isolated SQLite store."""
import json, os, shutil, socket, sqlite3, subprocess, tempfile, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]
FIRMS=[{'id':'fj','name':'JB Communications'},{'id':'fu','name':'Umang Communications Pvt Ltd'},{'id':'f2','name':'Umang Communications Pvt Ltd Unit 2'}]
P=[{'id':'old','firmId':'fu','name':'26/27 - 1 - (Signage Work of Old Client)','clientName':'Old Client','startDate':'2026-04-01','endDate':'2026-04-05','status':'Complete'},
   {'id':'hand','firmId':'fj','name':'26-27/2 made by the store','clientName':'','startDate':None,'endDate':None,'status':'Active'}]
S={'down':False,'log':[],'n':0}
class H(BaseHTTPRequestHandler):
    def log_message(self,*a):pass
    def out(self,d,c=200):
        b=json.dumps(d).encode();self.send_response(c);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(b)));self.end_headers();self.wfile.write(b)
    def do_GET(self):
        S['log'].append('GET');return self.out({'error':'stopped'},500) if S['down'] else self.out({'firms':FIRMS} if self.path.endswith('/firms') else {'projects':P})
    def body(self):return json.loads(self.rfile.read(int(self.headers['Content-Length'])))
    def do_POST(self):
        b=self.body();S['log'].append('POST '+b['name'])
        if S['down']:return self.out({'error':'stopped'},500)
        if any(x['firmId']==b['firmId'] and x['name']==b['name'] for x in P):return self.out({'error':'Project already exists for this firm'},400)
        S['n']+=1;x=dict(b,id='n%d'%S['n']);P.append(x);self.out({'project':x},201)
    def do_PUT(self):
        b=self.body();i=self.path.split('/')[-1];S['log'].append('PUT '+i);x=next(x for x in P if x['id']==i);x.update(b);self.out({'project':x})
    def do_DELETE(self):S['log'].append('DELETE');self.out({'ok':True})

def main():
    ims=ThreadingHTTPServer(('127.0.0.1',0),H);threading.Thread(target=ims.serve_forever,daemon=True).start()
    with tempfile.TemporaryDirectory(prefix='umang-imsp-') as tmp:
        root=Path(tmp);web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        conf=lambda **k:(root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(dict(config,**k)))+',true);')
        conf()
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            env=dict(os.environ,PHP_CLI_SERVER_WORKERS='2',no_proxy='127.0.0.1',NO_PROXY='127.0.0.1')
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-d','opcache.enable=0','-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log,env=env)
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
                put=lambda path,id,data:c.call('set',{'path':path,'id':id,'data':data});upd=lambda path,id,data:c.call('update',{'path':path,'id':id,'data':data})
                def wait(f,t=8):
                    e=time.time()+t
                    while time.time()<e:
                        if f():return True
                        time.sleep(.05)
                    return False
                def quiet():   # no writing for a moment
                    n=len(S['log']);time.sleep(.7);return len(S['log'])==n
                there=lambda no:[x for x in P if x['name'].startswith(no)]
                for i,n,s in [('uc','Umang Communications Private Limited','UC'),('u2','Umang Unit Two','UC2'),('jb','JB Communications','JB')]:put('masters/firm/rows',i,{'name':n,'short_name':s,'status':'Active'})
                db=sqlite3.connect(root/'config/umang-data.sqlite',timeout=10)
                for i,n in [('c1','First Client'),('c2','Second  Client')]:db.execute('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',['masters/customers/rows',i,json.dumps({'name':n,'status':'Active'})])
                db.commit();db.close()
                pr=lambda n,f,cu='c1',**k:dict({'no':'26-27/%d'%n,'seq':n,'fy':'26-27','date':'2026-12-28','due':'2027-01-10','customer_id':cu,'firm_id':f,'status':'In Progress'},**k)
                # ---- without the address of a test IMS in the config nothing is sent: only the live site writes to the real one
                put('projects','p1',pr(1,'uc'));time.sleep(.5);assert S['log']==[] and not (root/'config/umang-ims-projects.tick').exists()
                conf(ims_url=f'http://127.0.0.1:{ims.server_port}')
                # ---- the ones made before are sent once; an old project with the same bare number is another one and stays
                put('projects','p3',pr(3,'jb',status='Completed'));put('projects','p10',pr(10,'u2','c2'))
                assert wait(lambda:there('26-27/10') and there('26-27/1 '));quiet();x=there('26-27/1 - ')[0]
                assert (x['name'],x['firmId'],x['clientName'],x['startDate'],x['endDate'],x['status'])==('26-27/1 - (First Client)','fu','First Client','2026-12-28','2027-01-10','Active'),x
                assert there('26-27/10')[0]['firmId']=='f2' and there('26-27/10')[0]['clientName']=='Second Client' and not there('26-27/3') and P[0]['name']=='26/27 - 1 - (Signage Work of Old Client)' and P[0]['status']=='Complete',P
                # ---- one the store made by hand is taken, with its name and firm; none is made twice
                put('projects','p2',pr(2,'uc'));assert wait(lambda:'PUT hand' in S['log']);quiet();assert len(there('26-27/2'))==1 and there('26-27/2')[0]['name']=='26-27/2 made by the store' and there('26-27/2')[0]['firmId']=='fj' and there('26-27/2')[0]['clientName']=='First Client'
                # ---- nothing changed: nothing is asked
                n=len(S['log']);upd('projects','p1',{'remarks':'x'});time.sleep(.6);assert len(S['log'])==n,S['log'][n:]
                # ---- customer, date and status follow; canceled only changes the status
                upd('projects','p1',{'customer_id':'c2','due':'2027-02-01'});assert wait(lambda:there('26-27/1 - ')[0]['endDate']=='2027-02-01');quiet();assert there('26-27/1 - ')[0]['name']=='26-27/1 - (Second Client)' and len(there('26-27/1 '))==1
                upd('projects','p10',{'status':'Canceled','cancel':{'date':'2026-12-28','by':'u','reason':'x'}});assert wait(lambda:there('26-27/10')[0]['status']=='Canceled');quiet()
                # ---- the IMS is down: the project is saved here, and sent by a later request
                S['down']=True;put('projects','p4',pr(4,''));quiet();assert c.call('get&path=projects&id=p4')['data']['no']=='26-27/4' and not there('26-27/4')
                S['down']=False;c.call('session');time.sleep(.4);assert not there('26-27/4')   # not before five minutes
                os.utime(root/'config/umang-ims-projects.tick',(time.time()-400,)*2);c.call('get&path=projects&id=p4');assert wait(lambda:there('26-27/4'));quiet();assert there('26-27/4')[0]['firmId']=='fu' and len(there('26-27/4'))==1
                # ---- a project can't be deleted there from here, and the old ones were never written
                assert not [x for x in S['log'] if x=='DELETE' or x=='PUT old'],S['log'];assert len(P)==2+3,P
                print('Projects in the Inventory system passed: made by themselves, once, right firm, changes follow, down and sent later, old ones untouched, nothing from a test to the real one.')
            except Exception:
                log.flush();print((root/'server.log').read_text()[-1500:]);raise
            finally:proc.terminate();proc.wait();ims.shutdown()
if __name__=='__main__':main()
