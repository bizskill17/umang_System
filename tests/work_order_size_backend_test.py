"""Size and unit of a row edited in a Work Order (owner, 28/12/2026): it counts only there, area and amount follow, a revision keeps it, and the job keeps its own size.
Works on an isolated SQLite store; never accesses production."""
import json, os, shutil, socket, subprocess, tempfile, time, uuid
from pathlib import Path
from backend_test import Client, ADMIN_PASSWORD
ROOT=Path(__file__).resolve().parents[1]

def main():
    with tempfile.TemporaryDirectory(prefix='umang-wo-size-') as tmp:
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
                c=Client(f'http://127.0.0.1:{port}/api/index.php');c.login();D='2026-12-28'
                put=lambda path,id,data,status=200:c.call('set',{'path':path,'id':id,'data':data},expected=status);get=lambda path,id:c.call('get&path='+path+'&id='+id)['data'];rows=lambda path:[dict(x['data'],id=x['id']) for x in c.call('list&path='+path)['docs']]
                put('masters/firm/rows','f1',{'name':'Umang','short_name':'UC'});[put('masters/vendors/rows',v,{'name':v,'mobile':'9876543210','status':'Active'}) for v in ('v1','v2')];[put('masters/part-names/rows',i,{'name':n,'status':'Active'}) for i,n in (('i1','Glow Sign Board'),('i2','MS Pipe'))]
                put('projects','p1',{'no':'26-27/7','date':D,'due':'2027-02-01','customer_id':'c1','firm_id':'f1','owner':'admin','status':'In Progress','sheet_status':'Submitted'})
                # L1 has a size; L2 has none, counted in Foot; L3 has two parts, one with a size of its own; L4 for an installation
                it=lambda n,item,q,w='',h='',u='Nos',parts=None:{'lid':'L%d'%n,'type':'Production','src':'','item_id':item,'qty':q,'uom':u,'width':w,'height':h,'description':'','location':'','steps':['Fabrication'],'part_seq':2,'parts':parts or [{'lid':'L%d.1'%n,'name':'','per':1,'qty':q,'steps':['Fabrication']}]}
                items=[it(1,'i1',4,'10','3','Foot'),it(2,'i2',5,u='Foot'),it(3,'i1',2,'8','4','Foot',[{'lid':'L3.1','name':'Frame','per':1,'qty':2,'width':'96','height':'48','unit':'Inch','steps':['Fabrication']},{'lid':'L3.2','name':'Letters','per':1,'qty':2,'steps':['Fabrication']}]),it(4,'i1',3,'6','2','Foot')]
                put('jobs','j1',{'project_id':'p1','customer_id':'c1','date':D,'status':'In Progress','items':items});job=get('jobs','j1')
                for a,l,q in (('a1','L1.1',4),('a2','L2.1',5),('a3','L3.1',2),('a4','L3.2',2)):put('job_assign',a,{'job_id':'j1','lid':l,'stage':'Fabrication','qty':q,'vendor_id':'v1','machine_id':'','assignee':'','date':D,'target':'2027-01-05','completed':0,'closed':False,'log':[]})
                put('dispatches','d1',{'project_id':'p1','customer_id':'c1','date':D,'installation':True,'mode_type':'In House','items':[{'job_id':'j1','lid':'L4','qty':3}]});put('installations','n1',{'dispatch_id':'d1','job_id':'j1','lid':'L4','project_id':'p1','customer_id':'c1','qty':3,'done':0,'closed':False,'assignee':'','vendor_id':'v1','date':D,'target':'2027-01-05','remarks':'','log':[]})
                put('recce','r1',{'no':'REC-1','project_id':'p1','customer_id':'c1','vendor_id':'v1','units':2,'date':D,'target':'2027-01-05','status':'In Progress','done':{},'site_address':'Site','site_contact':'9876543210'})
                NO=object();size=lambda w,h,u='Foot':{'width':w,'height':h,'unit':u}
                line=lambda id,s=NO,rate='10',basis='sqft',gst='0',kind='job_assign':dict({'kind':kind,'source_id':id,'rate':rate,'gst_pct':gst,'basis':basis},**({} if s is NO else {'size':s}))
                def save(lines,status=200,**k):return c.call('workorder',dict({'command':'save_order','vendor_id':'v1','firm_id':'f1','date':D,'status':'Issued','tax_mode':'None','round_off':'0','advance_ok':True,'request_id':uuid.uuid4().hex,'lines':lines},**k),expected=status)
                def one(id,n=0):return get('work_orders',id)['lines'][n]
                show=lambda l:(l.get('width'),l.get('height'),l.get('size_unit'),l.get('area'),l['uom'],l['base_cents'],l.get('own_size'),l.get('job_size'))
                says=lambda r,t:t in json.dumps(r,ensure_ascii=False).replace('\\/','/')

                # ---- as before without a size, and with the size of the job sent back: nothing of its own
                w=save([line('a1')])['id'];assert show(one(w))==(10,3,'Foot',120,'Nos',120000,None,None),show(one(w))
                for s in (None,size('10','3'),size('10.000','3','foot')):save([line('a1',s)],id=w);assert show(one(w))==(10,3,'Foot',120,'Nos',120000,None,None),s
                # ---- another size: area and amount follow, a rate per piece stays; the job says 10 x 3
                save([line('a1',size('10.5','3.5'))],id=w);J={'width':10,'height':3,'size_unit':'Foot'};assert show(one(w))==(10.5,3.5,'Foot',147,'Nos',147000,True,J),show(one(w));assert get('work_orders',w)['total_cents']==147000
                save([line('a1',size('120','36','INCH'))],id=w);assert show(one(w))==(120,36,'Inch',120,'Nos',120000,True,J);save([line('a1',size('300','90','cm'))],id=w);assert one(w)['area']==120;save([line('a1',size('3','1','Metre'))],id=w);assert one(w)['area']==129.17,one(w)['area']
                save([line('a1',size('20','5'),basis='unit',rate='250')],id=w);assert one(w)['base_cents']==100000 and one(w)['area']==400;save([line('a1',size('20','5'),basis='lump',rate='999')],id=w);assert one(w)['base_cents']==99900
                save([line('a1',size('10.12345','3'),gst='18')],id=w,tax_mode='IGST');x=one(w);assert (x['width'],x['area'],x['base_cents'],x['gst_cents'])==(10.123,121.48,121480,21866),x   # three decimals
                # ---- what can't be right
                for s,t in ((size('10',''),'Enter both Width and Height of'),(size('','3'),'Enter both Width and Height of'),(size('0','3'),'Enter both Width and Height of'),(size('10','3',''),'Choose the unit of the size of'),(size('10','3','Mile'),'Choose the unit of the size of'),(size('-1','3'),'Enter a valid width'),(size('10','abc'),'Enter a valid height'),(size('10','1e99'),'Enter a valid height'),('10x3','can\'t be changed here'),(size('',''),'because it has no size')):
                    r=save([line('a1',s)],400,id=w);assert says(r,t),(s,r)
                assert one(w)['width']==10.123,'nothing of that was saved'
                assert says(save([line('r1',size('10','3'),basis='unit',kind='recce')],400),'can\'t be changed here')
                # ---- both sides empty: no size in this Work Order
                save([line('a1',size('',''),basis='unit')],id=w);assert show(one(w))==(None,None,None,None,'Nos',4000,True,J)
                # ---- a revision from a form that was opened before (nothing sent) keeps it; with null the size of the job comes back
                save([line('a1',size('11','3'))],id=w);save([line('a1',rate='12')],id=w);assert show(one(w))==(11,3,'Foot',132,'Nos',158400,True,J);save([line('a1',None)],id=w);assert show(one(w))==(10,3,'Foot',120,'Nos',120000,None,None)
                # ---- the job gets another size: a revision takes it, but not where a size was typed; there the line says what the job has now
                save([line('a1',size('11','3')),line('a3',None)],id=w);j=get('jobs','j1');j['items'][0]['width']='12';j['items'][2]['parts'][0]['width']='90';put('jobs','j1',j);save([line('a1',size('11','3')),line('a3',None)],id=w);assert show(one(w))[:3]==(11,3,'Foot') and one(w)['job_size']['width']==12;assert (one(w,1)['width'],one(w,1)['size_unit'],one(w,1)['area'])==(90,'Inch',60),one(w,1)
                assert get('jobs','j1')['items'][0]['width']=='12' and get('job_assign','a1')['qty']==4,'the job and its task stay as they are'
                # ---- a row without a size gets one: then Per sq. ft. is possible, and its quantity (5 Foot in the job) counts pieces
                w2=save([line('a2',None,basis='unit',rate='40')])['id'];assert show(one(w2))==(None,None,None,None,'Foot',20000,None,None);assert says(save([line('a2',None)],400,id=w2),'because it has no size')
                save([line('a2',size('2','6'))],id=w2);assert show(one(w2))==(2,6,'Foot',60,'Nos',60000,True,None),show(one(w2));save([line('a2',size('',''),basis='unit',rate='40')],id=w2);assert show(one(w2))==(None,None,None,None,'Foot',20000,None,None)
                # ---- a part without a size, and an installation
                w3=save([line('a4',size('24','12','Inch')),line('n1',size('7','2'),kind='installations')])['id'];assert show(one(w3))==(24,12,'Inch',4,'Nos',4000,True,None) and show(one(w3,1))==(7,2,'Foot',42,'Nos',42000,True,{'width':6,'height':2,'size_unit':'Foot'}),(show(one(w3)),show(one(w3,1)))
                # ---- part of the quantity is cancelled: area and amount of what is left, with the typed size. The rest waits again, with the size of the job
                c.call('workorder',{'command':'cancel_qty','vendor_id':'v1','firm_id':'f1','date':D,'id':w,'reason':'Less','request_id':uuid.uuid4().hex,'lines':[{'key':'job_assign:a1:v1','qty':1}]});x=one(w);assert (x['quantity'],x['cancelled'],x['width'],x['area'],x['base_cents'],x['own_size'])==(3,1,11,99,99000,True),x
                rest=[a for a in rows('job_assign') if a.get('from')=='a1'];assert len(rest)==1;w4=save([line(rest[0]['id'],None)])['id'];assert show(one(w4))==(12,3,'Foot',36,'Nos',36000,None,None),show(one(w4))
                v=[x for x in rows('work_order_versions') if x['work_order_id']==w];assert any(x['lines'][0].get('width')==10.5 for x in v) and any(x['lines'][0].get('width')==11 for x in v),'every revision keeps what was printed on it'
                print('Size and unit in a Work Order passed: area and amount follow, four units, a row without a size, no size, wrong sizes, revisions, an old form, a new size of the job, a cancelled quantity; the job stays as it is.')
            finally:
                proc.terminate();proc.wait(timeout=10)
                if os.environ.get('SHOWLOG'):print((root/'server.log').read_text()[-3000:])
if __name__=='__main__':main()
