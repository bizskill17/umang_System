"""One serial of quotation numbers for all firms (api/quote_numbers.php): the one-time renaming and new numbers, against an isolated SQLite store; never accesses production."""
import json, os, shutil, socket, sqlite3, subprocess, tempfile, threading, time
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-quotes-') as tmp:
        root=Path(tmp); web=root/'public_html';web.mkdir();(root/'config').mkdir();shutil.copytree(ROOT/'api',web/'api')
        config={'driver':'sqlite','host':'localhost','database':'umang_test','username':'test','password':'REPLACE_UNUSED','admin_username':'admin','admin_password':ADMIN_PASSWORD}
        (root/'config/database.php').write_text('<?php return json_decode('+repr(json.dumps(config))+',true);')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        with open(root/'server.log','wb') as log:
            proc=subprocess.Popen([os.environ.get('UMANG_PHP','php'),'-d','opcache.enable=0','-S',f'127.0.0.1:{port}','-t',str(web)],stdout=log,stderr=log,env=dict(os.environ,PHP_CLI_SERVER_WORKERS='4'))
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.2):break
                    except OSError:time.sleep(.05)
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login()
                put=lambda path,id,data,status=200,who=c:who.call('set',{'path':path,'id':id,'data':data},expected=status)
                update=lambda id,data:c.call('update',{'path':'quotations','id':id,'data':data})
                get=lambda id,path='quotations':c.call('get&path='+path+'&id='+id)['data'];no=lambda id:get(id).get('no')
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'});put('masters/firm/rows','f2',{'name':'Umang Unit 2','short_name':'UC2'});put('masters/firm/rows','f3',{'name':'JB Communications','short_name':'JB'})
                q=lambda firm,**k:dict({'firm_id':firm,'customer_id':'c1','date':'2026-12-25','status':'Pending Checking','items':[],'total':10},**k)
                store=[p for p in root.rglob('*') if p.is_file() and p.read_bytes()[:15]==b'SQLite format 3'][0]
                def sql(f):
                    d=sqlite3.connect(store,timeout=10);r=f(d);d.commit();d.close();return r
                raw=lambda path,id,b:sql(lambda d:d.execute('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',[path,id,json.dumps(b)]).rowcount)
                # The entries as they are before the change: two firms, each from 0001, one canceled, one not prepared yet, one of an older year.
                Q=lambda id,firm,n,at,**k:raw('quotations',id,q(firm,no='%s-26/27-%04d'%({'f1':'UC','f2':'UC2','f3':'JB'}[firm],n),seq=n,fy='26-27',history=[{'status':'Pending Checking','at':at}],prepared_at='2026-12-25T09:00:00Z',**k))
                Q('a1','f1',1,'2026-12-24T06:00:00Z',project_id='p1');Q('b1','f2',1,'2026-12-24T05:00:00Z');Q('a2','f1',2,'2026-12-24T08:00:00Z',versions=[{'rev':0}],revision=1);Q('b2','f2',2,'2026-12-24T07:00:00Z');Q('a3','f1',3,'2026-12-24T07:30:00Z');Q('k1','f3',1,'2026-12-24T04:00:00Z');Q('k2','f3',2,'2026-12-24T07:10:00Z');sql(lambda d:d.execute("UPDATE umang_documents SET body=json_set(body,'$.status','Canceled') WHERE id='b2'"))
                raw('quotations','w1',{'firm_id':'f1','status':'Pending Prepare Quotation','customer_id':'c1'});raw('quotations','y1',q('f1',no='UC-25/26-0007',seq=7,fy='25-26'))
                raw('proformas','pf',{'no':'PI-UC-26/27-0001','lines':[{'src':'a1:0','qno':'UC-26/27-0001'},{'src':'b1:0','qno':'UC2-26/27-0001'},{'src':'D:d1:1','qno':'UC-26/27-0002'},{'src':'x','qno':''}]});raw('jobs','j1',{'no':'26/27 - 1','quotation_id':'a1','items':[{'src':'a1:0'}]})
                before={i:get(i) for i in ['a1','a2','a3','b1','b2','k1','k2','w1','y1']};job=get('j1','jobs');sql(lambda d:d.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='quote-serial-v1'"))
                keep=root/"config"
                th=[threading.Thread(target=lambda:c2.call('get&path=quotations&id=a1')) for c2 in [Client(c.base) for _ in range(3)] if c2.login() or True];[t.start() for t in th];[t.join() for t in th]
                now={i:get(i) for i in before}
                assert [now[i]['no'] for i in ['a1','b1','b2','a2','a3']]==['UC-26/27-3224','UC2-26/27-3225','UC2-26/27-3226','UC-26/27-3227','UC-26/27-3228'],now
                assert [now[i]['seq'] for i in ['a1','b1','b2','a2','a3']]==[3224,3225,3226,3227,3228]
                assert [(now[i]['no'],now[i]['seq']) for i in ['k1','k2']]==[('JB-26/27-0014',14),('JB-26/27-0015',15)]   # JB: its own serial
                for i in before:assert {k:v for k,v in now[i].items() if k not in('no','seq')}=={k:v for k,v in before[i].items() if k not in('no','seq')},i
                assert now['w1']==before['w1'] and now['y1']==before['y1'] and get('j1','jobs')==job
                assert [l['qno'] for l in get('pf','proformas')['lines']]==['UC-26/27-3224','UC2-26/27-3225','UC-26/27-3227',''] and get('pf','proformas')['no']=='PI-UC-26/27-0001'
                b=list(keep.glob('umang-quote-numbers-backup-*.json'));assert len(b)==1,b;rows={(r['path'],r['id']):r['body'] for r in map(json.loads,b[0].read_text().splitlines())};assert len(rows)==8 and rows['quotations','a1']==before['a1'] and oct(b[0].stat().st_mode)[-3:]=='600'
                c.call('get&path=quotations&id=a1');assert no('a1')=='UC-26/27-3224' and len(list(keep.glob('umang-quote-numbers-backup-*.json')))==1   # only once
                # New ones: last + 1, whatever the firm.
                put('quotations','n1',q('f2',need_no=1));put('quotations','n2',q('f1',need_no=1));assert (no('n1'),no('n2'))==('UC2-26/27-3229','UC-26/27-3230') and 'need_no' not in get('n1') and get('n2')['fy']=='26-27'
                update('w1',{'need_no':1,'date':'2026-12-25','status':'Pending Checking'});assert no('w1')=='UC-26/27-3231'
                put('quotations','n3',q('f2',no='UC2-26/27-0003',seq=3,fy='26-27'));assert (no('n3'),get('n3')['seq'])==('UC2-26/27-3232',3232)   # a page that was open since before
                update('n3',{'total':20,'revision':1,'need_no':1});assert no('n3')=='UC2-26/27-3232'
                update('n3',{'firm_id':'f1'});assert (no('n3'),get('n3')['seq'])==('UC-26/27-3232',3232);update('n3',{'no':'UC-26/27-0009','seq':9});assert (no('n3'),get('n3')['seq'])==('UC-26/27-3232',3232)
                put('quotations','j2',q('f3',need_no=1));put('quotations','j3',q('f1',need_no=1));put('quotations','j4',q('f3',need_no=1));assert (no('j2'),no('j3'),no('j4'))==('JB-26/27-0016','UC-26/27-3233','JB-26/27-0017')
                update('j3',{'firm_id':'f3'});assert (no('j3'),get('j3')['seq'])==('JB-26/27-0018',18);update('j3',{'total':5});assert no('j3')=='JB-26/27-0018'
                put('quotations','n4',{'firm_id':'f1','status':'Pending Prepare Quotation','customer_id':'c1'});assert no('n4') is None
                c.call('delete',{'path':'quotations','id':'n3'})
                cs=[Client(c.base) for _ in range(4)];[x.login() for x in cs];th=[threading.Thread(target=lambda x=x,i=i:put('quotations','t%d'%i,q('f%d'%(1+i%2),need_no=1),200,x)) for i,x in enumerate(cs)];[t.start() for t in th];[t.join() for t in th]
                assert sorted(get('t%d'%i)['seq'] for i in range(4))==[3234,3235,3236,3237]   # none twice, and the number of a deleted one is not used again
                put('quotations','z1',q('f2',date='2027-04-01',need_no=1));put('quotations','z2',q('f1',date='2027-04-02',need_no=1));assert (no('z1'),no('z2'))==('UC2-27/28-0001','UC-27/28-0002');put('quotations','z3',q('f3',date='2027-04-02',need_no=1));assert no('z3')=='JB-27/28-0001'
                # The backup can't be saved: nothing is changed, and no number is given until it can.
                sql(lambda d:d.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='quote-serial-v1'"));f=web/'api/quote_numbers.php';src=f.read_text();f.write_text(src.replace("$dir . '/umang-quote","$dir . '/missing/umang-quote"));time.sleep(2.5)
                put('quotations','e1',q('f1',need_no=1),400);assert no('a1')=='UC-26/27-3224' and get('t0')['seq']>=3233
                print('Quotation numbers passed: one serial, renaming with backup, proforma lines, firm change, no number twice, new year.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
