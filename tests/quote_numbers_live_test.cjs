// One serial of quotation numbers for all firms, with the real server: quotations of before get their place in it, and the form gives last + 1 whatever the firm.
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=root?require(root+'/playwright'):require('playwright');
const fresh=require('./fresh.cjs');
const fs=require('fs'),path=require('path'),os=require('os'),http=require('http'),assert=require('assert/strict'),{spawn,execFileSync}=require('child_process');
(async()=>{const temp=fs.mkdtempSync(path.join(os.tmpdir(),'umang-qn-ui-')),web=path.join(temp,'public_html');fs.mkdirSync(web);fs.mkdirSync(path.join(temp,'config'));fs.cpSync('api',path.join(web,'api'),{recursive:true});fs.copyFileSync('index.html',path.join(web,'index.html'));fs.cpSync('assets',path.join(web,'assets'),{recursive:true});
const pass='UI-test-only-password-123';fs.writeFileSync(path.join(temp,'config/database.php'),"<?php return json_decode('"+JSON.stringify({driver:'sqlite',host:'localhost',database:'umang_test',username:'test',password:'REPLACE_UNUSED',admin_username:'admin',admin_password:pass})+"',true);");
const srv=http.createServer();await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;await new Promise(r=>srv.close(r));const url='http://127.0.0.1:'+port;const php=spawn(process.env.UMANG_PHP||'php',['-S','127.0.0.1:'+port,'-t',web],{env:Object.assign({},process.env,{PHP_CLI_SERVER_WORKERS:'3'}),stdio:'ignore'});
let browser;try{for(let i=0;i<100;i++){try{await fetch(url+'/api/index.php?action=session');break;}catch(e){await new Promise(r=>setTimeout(r,50));}}
 browser=await chromium.launch({executablePath:process.env.UMANG_CHROMIUM,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});const errors=[],page=await browser.newPage({viewport:{width:1366,height:768}});page.on('pageerror',e=>errors.push(e.message));
 const shot=async n=>{if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/qn-'+n+'.png'});},wait=ms=>page.waitForTimeout(ms||400),go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await wait(700);},ready=()=>page.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);
 await page.goto(url);await page.fill('#login-email','admin');await page.fill('#login-password',pass);await page.click('#login-form button[type=submit]');await ready();await wait();
 await page.evaluate(async()=>{const a=(p,id,o)=>U.db.collection(p).doc(id).set(o),m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o)),D='2026-12-25';
  await m('firm','f1',{name:'Umang Communications',short_name:'UC'});await m('firm','f2',{name:'Umang Communications Unit 2',short_name:'UC2'});await m('firm','f3',{name:'JB Communications',short_name:'JB'});await m('state','s1',{name:'Assam'});await m('city','ct',{name:'Guwahati',state_id:'s1'});await m('customer-category','cc',{name:'Retail'});await m('customer-subcategory','cs',{name:'Shop',category_ids:['cc']});
  for(const [i,n] of [['c1','Sample Client'],['c2','Second Client'],['c3','Third Client']])await m('customers',i,{name:n,state_id:'s1',city_id:'ct',category_id:'cc',subcategory_ids:['cs'],mobile:'9876543210'});
  await m('users','u1',{name:'Asha',email:'a@example.invalid',pw_salt:'c'.repeat(32),pw_hash:'a'.repeat(64)});await m('uom','n1',{name:'Nos'});await m('gst','g1',{name:'18'});await m('part-names','i1',{name:'Flex Banner'});
  for(const [i,c,f,n] of [['l1','c1','f1',1],['l2','c2','f2',2],['l3','c3','f1',3]])await a('leads',i,{lead_no:'26-27/'+n,seq:n,fy:'26-27',date:D,firm_id:f,customer_id:c,owner_id:'u1',assigned_to:'u1',status:'Active'});
  const P=(id,n,c,f)=>a('projects',id,{no:'26-27/'+n,seq:n,fy:'26-27',date:D,due:'2027-03-01',customer_id:c,firm_id:f,owner:'u1',controller:'u1',status:'In Progress',sheet_status:'Submitted'});await P('p1',1,'c2','f2');await P('p2',2,'c3','f1');await P('p3',3,'c1','f3');await P('p4',4,'c2','f1');
 });
 // three quotations as they were numbered before: each firm from 0001
 execFileSync('python3',['-c',`import sqlite3,json,sys,pathlib
s=[p for p in pathlib.Path(sys.argv[1]).rglob('*') if p.is_file() and p.read_bytes()[:15]==b'SQLite format 3'][0]
d=sqlite3.connect(s,timeout=10)
for i,f,c,l,n,no,at in [('q1','f1','c1','l1',1,'UC-26/27-0001','05'),('q2','f2','c2','l2',1,'UC2-26/27-0001','06'),('q3','f1','c3','l3',2,'UC-26/27-0002','07')]:
  d.execute("INSERT INTO umang_documents(collection_path,id,body) VALUES('quotations',?,?)",[i,json.dumps(dict(no=no,seq=n,fy='26-27',firm_id=f,customer_id=c,lead_id=l,lead_no='26-27/'+l[1],mode='app',date='2026-12-25',status='Pending Checking',made_by='u1',sales_person='u1',prepared_at='2026-12-25T%s:00:00Z'%at,line_seq=1,items=[dict(lk='0',item_id='i1',qty='10',uom='Nos',rate='100',gst_pct='18',base=1000,gst=180,amount=1180)],subtotal=1000,gst=180,total=1180))])
d.execute("DELETE FROM umang_documents WHERE collection_path='_migrations' AND id='quote-serial-v1'")
d.commit()`,temp,'x']);
 await page.reload();await ready();await wait(600);await go('quotations.master');await fresh.shown?.(page);await wait(500);
 const nos=()=>page.evaluate(()=>(document.querySelector('#mod-live tbody').innerText.match(/(?:UC2?|JB)-\d\d\/\d\d-\d{4}/g)||[]).sort((a,b)=>a.slice(-4)-b.slice(-4)));
 assert.deepEqual(await nos(),['UC-26/27-3224','UC2-26/27-3225','UC-26/27-3226']);await shot('renamed');
 const add=async pr=>{await go('quotations.add');const set=(k,v)=>page.evaluate(([k,v])=>{const e=document.querySelector('#u-pform').elements[k];e.value=v;e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));},[k,v]);
  await set('src','P:'+pr);await wait();await set('date','2026-12-25');await set('sales_person','u1');await set('made_by','u1');await set('expiry','2027-01-10');
  const names=await page.evaluate(()=>[...document.querySelector('#u-pform').elements].map(e=>e.name+'|'+e.tagName).filter(x=>x.length>6));if(process.env.DBG)console.log(names.join(' '));
  for(const [re,v] of [[/item_id/,'i1'],[/make/,'Readymade'],[/qty/,'5'],[/uom/,'Nos'],[/rate/,'200'],[/gst_pct/,'18']]){const n=names.map(x=>x.split('|')[0]).find(x=>re.test(x));if(n)await set(n,v);await wait(80);}
  await page.click('#u-pform button[type=submit]');await wait(1200);const t=(await page.innerText('body')).replace(/\s+/g,' ');const m=/Quotation ((?:UC2?|JB)-\S+) saved/.exec(t);assert(m,'saved: '+t.slice(0,300)+' … '+await page.evaluate(()=>(document.querySelector('.mv-form-err')||{}).innerText||''));return m[1];};
 assert.equal(await add('p1'),'UC2-26/27-3227');await shot('saved');assert.equal(await add('p2'),'UC-26/27-3228');
 assert.equal(await add('p3'),'JB-26/27-0014');assert.equal(await add('p4'),'UC-26/27-3229');
 await go('quotations.master');await wait(600);assert.deepEqual(await nos(),['JB-26/27-0014','UC-26/27-3224','UC2-26/27-3225','UC-26/27-3226','UC2-26/27-3227','UC-26/27-3228','UC-26/27-3229']);await shot('list');
 assert.deepEqual(errors,[]);console.log('Quotation numbers in the app passed.');
}finally{if(browser)await browser.close();php.kill();fs.rmSync(temp,{recursive:true,force:true});}})().catch(e=>{console.error(e);process.exit(1);});
