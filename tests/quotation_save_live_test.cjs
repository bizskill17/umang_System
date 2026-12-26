// Changing an APPROVED quotation, with the real server (the other tests of it use a mock that accepts everything):
// one made against a project is approved again at once as R1, R2 …; one made against a lead goes back to checking. Nothing else changes it, also not its item type, description or location (that was the pencil of Add Job until 26/12/2026).
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=root?require(root+'/playwright'):require('playwright');
const fresh=require('./fresh.cjs');
const fs=require('fs'),path=require('path'),os=require('os'),http=require('http'),assert=require('assert/strict'),{spawn}=require('child_process');
(async()=>{const temp=fs.mkdtempSync(path.join(os.tmpdir(),'umang-qs-ui-')),web=path.join(temp,'public_html');fs.mkdirSync(web);fs.mkdirSync(path.join(temp,'config'));fs.cpSync('api',path.join(web,'api'),{recursive:true});fs.copyFileSync('index.html',path.join(web,'index.html'));fs.cpSync('assets',path.join(web,'assets'),{recursive:true});
const pass='UI-test-only-password-123';fs.writeFileSync(path.join(temp,'config/database.php'),"<?php return json_decode('"+JSON.stringify({driver:'sqlite',host:'localhost',database:'umang_test',username:'test',password:'REPLACE_UNUSED',admin_username:'admin',admin_password:pass})+"',true);");
const srv=http.createServer();await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;await new Promise(r=>srv.close(r));const url='http://127.0.0.1:'+port;const php=spawn(process.env.UMANG_PHP||'php',['-S','127.0.0.1:'+port,'-t',web],{env:Object.assign({},process.env,{PHP_CLI_SERVER_WORKERS:'3'}),stdio:'ignore'});
let browser;try{for(let i=0;i<100;i++){try{await fetch(url+'/api/index.php?action=session');break;}catch(e){await new Promise(r=>setTimeout(r,50));}}
 browser=await chromium.launch({executablePath:process.env.UMANG_CHROMIUM,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});const errors=[];
 const open=async(user,pw,vp)=>{const ctx=await browser.newContext({viewport:vp||{width:1366,height:768}}),g=await ctx.newPage();g.on('pageerror',e=>errors.push(e.message));await g.goto(url);await g.fill('#login-email',user);await g.fill('#login-password',pw);await g.click('#login-form button[type=submit]');await g.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await g.waitForTimeout(500);return g;};
 const page=await open('admin',pass);const pw='Employee-test-1',salt='c'.repeat(32),hash=require('crypto').pbkdf2Sync(pw,salt,120000,32,'sha256').toString('hex');
 await page.evaluate(async({hash,salt})=>{const a=(p,id,o)=>U.db.collection(p).doc(id).set(o),m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o)),D=U.today(),V=['quotations.dashboard','quotations.prepare','quotations.checking','quotations.sending','quotations.master','quotations.add','projects.dashboard','projects.in-progress','projects.master','projects.add-job','projects.pending-jobs','projects.jobs-master'];
  await m('firm','f1',{name:'Umang Communications',short_name:'UC'});await m('state','s1',{name:'Assam'});await m('city','ct',{name:'Guwahati',state_id:'s1'});await m('customer-category','cc',{name:'Retail'});await m('customer-subcategory','cs',{name:'Shop',category_ids:['cc']});await m('customers','c1',{name:'Sample Client',state_id:'s1',city_id:'ct',category_id:'cc',subcategory_ids:['cs'],mobile:'9876543210'});
  await m('user-roles','emp',{name:'Employee'});await m('user-roles','adm',{name:'Admin'});await m('users','me',{name:'Employee One',email:'e1@x.in',role_id:'emp',pw_hash:hash,pw_salt:salt,allowed_views:V});await m('users','ad',{name:'Admin One',email:'a1@x.in',role_id:'adm',pw_hash:hash,pw_salt:salt,allowed_views:null});
  await m('uom','n1',{name:'Nos'});await m('gst','g1',{name:'18'});await m('part-names','i1',{name:'Glow Sign Board'});await m('part-names','i2',{name:'Flex Banner'});
  await a('leads','l1',{lead_no:'26-27/1',seq:1,fy:'26-27',date:D,firm_id:'f1',customer_id:'c1',owner_id:'me',assigned_to:'me',status:'Active'});
  const P=(id,n,o)=>a('projects',id,Object.assign({no:'26-27/'+n,seq:n,fy:'26-27',date:D,due:'2027-12-30',customer_id:'c1',firm_id:'f1',owner:'me',controller:'me',status:'In Progress',sheet_status:'Submitted'},o));await P('p1',1);await P('p2',2);
  const it=[{lk:'0',item_id:'i1',make:'Production',description:'Main board',width:'',height:'',qty:'10',uom:'Nos',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180}];
  await a('quotations','ql',{no:'UC-26/27-3224',seq:3224,fy:'26-27',date:D,expiry:'2027-12-30',lead_id:'l1',lead_no:'26-27/1',firm_id:'f1',customer_id:'c1',sales_person:'me',made_by:'me',checker:'me',mode:'app',status:'Approved',approved_at:D,approved_once:true,line_seq:1,items:it,subtotal:1000,discount:0,gst:180,round_off:0,total:1180});
 },{hash,salt});await fresh(page);
 const go=async(g,r)=>{await g.evaluate(r=>{location.hash='';location.hash=r;},r);await g.waitForTimeout(700);await fresh.shown(g);assert(!(await g.innerText('body')).includes('Something went wrong showing'),r);};
 const set=(g,k,v)=>g.evaluate(([k,v])=>{const f=document.querySelector('#u-pform'),e=f.elements[k];if(!e)throw new Error('no box '+k+' in '+[...f.elements].map(x=>x.name).filter(Boolean).join(' '));e.value=v;e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));},[k,v]);
 const err=g=>g.evaluate(()=>[...document.querySelectorAll('.mv-form-err')].filter(e=>e.offsetParent).map(e=>e.innerText).join(' '));
 const save=async g=>{await g.click('#u-pform button[type=submit]');await g.waitForTimeout(1100);return err(g);};
 const quote=(g,id)=>g.evaluate(async id=>(await U.db.collection('quotations').doc(id).get()).data(),id);
 const revise=async(g,id,why)=>{await go(g,'quotations.master');await fresh(g);await g.evaluate(id=>U.P.acts['q-revise'](id),id);await g.waitForTimeout(300);await g.evaluate(()=>{const e=document.querySelector('#um_by');if(e&&!e.value){e.value='me';e.dispatchEvent(new Event('change',{bubbles:true}));}});await g.fill('#um_reason',why);await g.click('#u-mform button[type=submit]');await g.waitForTimeout(700);assert((await g.innerText('#u-pform h2')).includes('Revise Quotation'));};
 const shot=async(g,n)=>{if(process.env.SHOT)await g.screenshot({path:process.env.SHOT+'/qr-'+n+'.png'});};

 // The Employee makes a quotation against the project: approved when it is saved.
 const E=await open('e1@x.in',pw,{width:756,height:1210});await go(E,'quotations.add');await set(E,'src','P:p1');await E.waitForTimeout(400);
 for(const [k,v] of [['firm_id','f1'],['sales_person','me'],['made_by','me'],['qi_type_0','Item'],['qi_item_id_0','i1'],['qi_qty_0','5'],['qi_uom_0','Nos'],['qi_rate_0','200'],['qi_gst_pct_0','18']]){await set(E,k,v);await E.waitForTimeout(60);}
 assert.equal(await save(E),'');const id=await E.evaluate(()=>U.rows('quotations').find(q=>q.project_id==='p1').id);let q=await quote(E,id);assert.equal(q.status,'Approved');assert.equal(q.made_for,'project');assert.equal(q.total,1180);
 const no=q.no;
 // R1 by the Employee: approved again at once, the version before is kept.
 await revise(E,id,'Client wants 8');await set(E,'qi_qty_0','8');assert.equal(await save(E),'');assert(/saved and approved, as it is made against a project/.test(await E.innerText('body')));await shot(E,'revised');q=await quote(E,id);
 assert.deepEqual([q.status,q.revision,q.total,q.no,q.made_for,q.approved_by,q.upd_by],['Approved',1,1888,no,'project','me','me']);assert.deepEqual(q.versions.map(v=>[v.rev,v.total,v.items[0].qty,v.reason]),[[0,1180,'5','Client wants 8']]);assert.equal(q.history.slice(-1)[0].status,'Approved');

 // R2 by an Admin in "View as" on a phone: the same, in the name of the Employee, and the server keeps who did it.
 const V=await open('a1@x.in',pw,{width:412,height:900});await V.evaluate(()=>{location.hash='';});await V.waitForSelector('#va-sel',{state:'attached'});
 await Promise.all([V.waitForNavigation(),V.evaluate(()=>{const e=document.querySelector('#va-sel');e.value='me';e.dispatchEvent(new Event('change',{bubbles:true}));})]);await V.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await V.waitForTimeout(600);assert((await V.innerText('#va-bar')).includes('Employee One'));
 await revise(V,id,'One more item');await V.evaluate(()=>U.P.acts['q-add-row']());await V.waitForTimeout(300);for(const [k,v] of [['qi_type_1','Item'],['qi_item_id_1','i2'],['qi_qty_1','2'],['qi_uom_1','Nos'],['qi_rate_1','100'],['qi_gst_pct_1','18']]){await set(V,k,v);await V.waitForTimeout(60);}
 assert.equal(await save(V),'');await shot(V,'view-as');q=await quote(V,id);assert.deepEqual([q.status,q.revision,q.total,q.items.length,q.upd_by,q.versions.length],['Approved',2,2124,2,'me',2]);
 {const log=require('child_process').execFileSync('python3',['-c',"import sqlite3,sys,pathlib;s=[p for p in pathlib.Path(sys.argv[1]).rglob('*') if p.is_file() and p.read_bytes()[:15]==b'SQLite format 3'][0];print(sqlite3.connect(s,timeout=10).execute('SELECT DISTINCT admin_id,person_id,path,id FROM umang_view_as').fetchall())",temp],{encoding:'utf8'}).trim();assert.equal(log,"[('ad', 'me', 'quotations', '"+id+"')]");}

 // R3 by the owner login in its own view: only the round off.
 await revise(page,id,'Round figure');await set(page,'qt_round_off','-24');assert.equal(await save(page),'');q=await quote(page,id);assert.deepEqual([q.status,q.revision,q.total,q.versions.map(v=>v.total).join()],['Approved',3,2100,'1180,1888,2124']);

 assert.equal(await E.evaluate(()=>typeof U.P.acts['jq-edit']),'undefined','no pencil in Add Job any more');
 // Asking the server directly: what is not one of these is still refused.
 const ask=(g,qid,how)=>g.evaluate(async([qid,how])=>{const q=(await U.db.collection('quotations').doc(qid).get()).data(),c=JSON.parse(JSON.stringify(q)),v=n=>Object.assign({rev:q.revision||0,total:q.total,items:q.items},n);
  const up={price:()=>{c.items[0].rate='1';return{items:c.items};},total:()=>({total:1}),words:()=>{Object.assign(c.items[0],{location:'Main Gate',description:'Board at the gate',make:'Readymade'});return{items:c.items};},both:()=>{c.items[0].location='X';return{items:c.items,total:1};},drop:()=>({items:c.items.slice(1)}),
   noVersion:()=>{c.items[0].rate='1';return{items:c.items,revision:(q.revision||0)+1};},stale:()=>{c.items[0].rate='1';return{items:c.items,revision:q.revision||0,versions:(q.versions||[]).concat([v()])};},wrongKept:()=>{c.items[0].rate='1';return{items:c.items,revision:(q.revision||0)+1,versions:(q.versions||[]).concat([v({total:5})])};},
   asProject:()=>{c.items[0].rate='1';return{items:c.items,made_for:'project',revision:(q.revision||0)+1,versions:(q.versions||[]).concat([v()])};},mark:()=>({made_for:'project',remarks:'note'}),below:()=>{c.items[0].qty='2';return{items:c.items,revision:(q.revision||0)+1,versions:(q.versions||[]).concat([v()])};}}[how]();
  try{await U.db.collection('quotations').doc(qid).update(up);return'saved';}catch(e){return e.msg||e.message;}},[qid,how]);
 const lead0=JSON.stringify((await quote(page,'ql')).items),proj0=JSON.stringify((await quote(page,id)).items);
 for(const how of ['price','total','words','both','drop','noVersion','asProject'])assert.equal(await ask(page,'ql',how),'An approved quotation goes back to checking when it is changed.','lead: '+how);
 for(const how of ['price','total','words','both','drop','noVersion','stale','wrongKept'])assert.equal(await ask(page,id,how),'This quotation has changed since you opened it. Open it again to edit.','project: '+how);
 assert.equal(await ask(page,'ql','mark'),'saved');q=await quote(page,'ql');assert.equal(q.remarks,'note');assert.equal(q.made_for,undefined,'a quotation against a lead can’t become one against a project');assert.equal(await ask(page,'ql','asProject'),'An approved quotation goes back to checking when it is changed.');
 assert.equal(JSON.stringify((await quote(page,'ql')).items),lead0);assert.equal(JSON.stringify((await quote(page,id)).items),proj0);
 // What an older job was made from (before 26/12/2026) stays protected in a revision. A job made now takes nothing from the quotation: it holds nothing back, also when it still names a line of it.
 const job=(n,src)=>({no:'26/27 - '+n,seq:n,fy:'26-27',date:D,customer_id:'c1',project_id:'p1',status:'In Progress',items:[{lid:'L1',src,type:'Readymade',item_id:'i1',qty:5,uom:'Nos',steps:[],parts:[]}]}),D=await page.evaluate(()=>U.today());
 fresh.older(temp,'jobs',{j1:Object.assign(job(1,id+':0'),{quotation_id:id})});const pf=st=>({p9:{type:'Bill',no:'PI-9',project_id:'p1',customer_id:'c1',status:st,lines:[{src:id+':0',base:10}],subtotal:10,total:11.8}});
 // On a proforma: the line stays as it is. When that is canceled the quotation can be changed, and the job gets its own item, billed from the job.
 fresh.older(temp,'proformas',pf('Sent'));assert.equal(await ask(page,id,'below'),'The quantity can\'t be less than what is in the billed job. Cancel its proforma first.');fresh.older(temp,'proformas',pf('Canceled'));assert.equal(await ask(page,id,'below'),'saved');
 {const j=await page.evaluate(async()=>(await U.db.collection('jobs').doc('j1').get()).data());assert(/^J:[a-f0-9]{16}$/.test(j.items[0].src));assert.deepEqual([j.items[0].qty,j.unlinked.map(u=>[u.lid,u.was,u.now])],[5,[['L1',id+':0',j.items[0].src]]]);}
 await page.evaluate(async([j2,id])=>{await U.db.collection('jobs').doc('j1').update({status:'Canceled'});await U.db.collection('jobs').doc('j2').set(Object.assign(j2,{quotation_id:id}));},[job(2,id+':0'),id]);
 {const j=await page.evaluate(async()=>(await U.db.collection('jobs').doc('j2').get()).data());assert(/^J:[a-f0-9]{16}$/.test(j.items[0].src),j.items[0].src);assert.equal('quotation_id' in j,false);}

 // Against a lead: a change goes back to checking, as before. Checker offers only Admins (owner, 26/12/2026), in a login that gets no roles of other users too. The checker of before is not one, so an Admin has to be chosen.
 const checkers=g=>g.evaluate(()=>[...document.querySelector('#u-pform').elements.checker.options].filter(o=>o.value).map(o=>o.textContent.trim()));
 await revise(E,'ql','Client wants 12');await set(E,'qi_qty_0','12');assert.deepEqual(await checkers(E),['Admin One']);assert.equal(await E.evaluate(()=>U.get(U.m('users'),'ad').role_id),undefined);await save(E);assert.equal((await quote(E,'ql')).status,'Approved','not saved without a checker');await shot(E,'checker');
 await go(page,'quotations.add');await page.waitForTimeout(400);assert.deepEqual(await checkers(page),['Admin One']);assert((await page.evaluate(()=>[...document.querySelector('#u-pform').elements.made_by.options].filter(o=>o.value).length))>1,'Prepared By still offers everybody');
 await set(E,'checker','ad');assert.equal(await save(E),'');q=await quote(E,'ql');assert.equal(q.checker,'ad');assert.deepEqual([q.status,q.revision,q.total,q.versions.length,q.approved_once],['Pending Checking',1,1416,1,true]);
 assert.deepEqual(errors,[]);console.log('Changing an approved quotation passed: project R1 to R3 (own login, View as, owner), refusals, older jobs protected, lead goes back to checking.');
}finally{if(browser)await browser.close();php.kill();fs.rmSync(temp,{recursive:true,force:true});}})().catch(e=>{console.error(e);process.exit(1);});
