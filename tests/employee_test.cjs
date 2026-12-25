// User Role Employee: only their own part, on every screen and in what the server sends.
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=root?require(root+'/playwright'):require('playwright');
const fresh=require('./fresh.cjs');
const fs=require('fs'),path=require('path'),os=require('os'),http=require('http'),assert=require('assert'),{spawn}=require('child_process');
(async()=>{const temp=fs.mkdtempSync(path.join(os.tmpdir(),'umang-fix-ui-')),web=path.join(temp,'public_html');fs.mkdirSync(web);fs.mkdirSync(path.join(temp,'config'));fs.cpSync('api',path.join(web,'api'),{recursive:true});fs.copyFileSync('index.html',path.join(web,'index.html'));fs.cpSync('assets',path.join(web,'assets'),{recursive:true});
const pass='UI-test-only-password-123';fs.writeFileSync(path.join(temp,'config/database.php'),"<?php return json_decode('"+JSON.stringify({driver:'sqlite',host:'localhost',database:'umang_test',username:'test',password:'REPLACE_UNUSED',admin_username:'admin',admin_password:pass})+"',true);");
const srv=http.createServer();await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;await new Promise(r=>srv.close(r));const url='http://127.0.0.1:'+port;let logs='';const php=spawn(process.env.UMANG_PHP||'php',['-S','127.0.0.1:'+port,'-t',web]);php.stdout.on('data',b=>logs+=b);php.stderr.on('data',b=>logs+=b);
let browser;try{for(let i=0;i<100;i++){try{await fetch(url+'/api/index.php?action=session');break;}catch(e){await new Promise(r=>setTimeout(r,50));}}
 browser=await chromium.launch({executablePath:process.env.UMANG_CHROMIUM,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1600,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));await page.route('**/pdf-lib.min.js',r=>r.fulfill({path:root+'/pdf-lib/dist/pdf-lib.min.js',contentType:'application/javascript'}));await page.goto(url);await page.fill('#login-email','admin');await page.fill('#login-password',pass);await page.click('#login-form button[type=submit]');await page.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await page.waitForTimeout(400);

 const D=await page.evaluate(()=>U.today());
 await page.evaluate(async D=>{const a=(p,id,o)=>U.db.collection(p).doc(id).set(o),m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o));
  await m('firm','f1',{name:'Umang Communications',short_name:'UC'});await m('state','s1',{name:'Assam'});await m('city','ct',{name:'Guwahati',state_id:'s1'});await m('customer-category','cc',{name:'Retail'});await m('customer-category','cg',{name:'Government'});
  await m('customer-subcategory','cs',{name:'Shop',category_ids:['cc']});await m('customer-subcategory','cd',{name:'Department',category_ids:['cg']});await m('customer-subcategory','cx',{name:'Other'});
  await m('customers','c1',{name:'ABC Ltd',state_id:'s1',city_id:'ct',category_id:'cc',subcategory_ids:['cs'],mobile:'9876543210'});await m('users','u1',{name:'Ravi',email:'r@x.in',pw_hash:'a'.repeat(64),pw_salt:'b'.repeat(32)});
  await m('uom','n1',{name:'Nos'});await m('items','i1',{name:'Glow Sign Board'});await m('items','i9',{name:'UV BACKLIT FLEX WITH IRON FRAME & ACP BORDER 4 WITH ACRYLIC GLOW BOX'});await m('uom','n2',{name:'Foot'});await m('lead-category','lc',{name:'Signage'});await m('lead-subcategory','ls',{name:'Board',lead_category_id:'lc'});await m('lead-sources','lr',{name:'Walk in'});await m('send-mode','sm',{name:'By Hand'});
  const L=(id,n,fu)=>a('leads',id,{lead_no:'26-27/'+n,seq:n,fy:'26-27',date:D,firm_id:'f1',customer_id:'c1',lead_category_id:'lc',lead_subcategory_id:'ls',lead_source_id:'lr',owner_id:'u1',assigned_to:'u1',priority:'High',status:'Active',last_fu:fu});
  const auto={status:'Pending Follow Up',date:'',next_date:'',remarks:'1st Follow-up',auto:true};await L('l1',1,auto);await L('l2',2,auto);await L('l3',3,{status:'Follow Up Again',date:'2026-01-01',next_date:'2026-01-02',remarks:'Call'});
  },D);await fresh(page);
 const go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForTimeout(600);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),r);};



 const pw='Employee-test-1',salt='c'.repeat(32),hash=require('crypto').pbkdf2Sync(pw,salt,120000,32,'sha256').toString('hex');
 const VIEWS=['leads.in-progress','leads.pending-tasks','leads.first-follow-ups','leads.repeat-follow-ups','leads.pending-follow-ups','leads.master','leads.dashboard','leads.add','recce.dashboard','recce.in-progress','recce.worked','recce.master','recce.add','design.dashboard','design.in-progress','design.master','design.add','quotations.dashboard','quotations.prepare','quotations.checking','quotations.master','quotations.add','projects.dashboard','projects.master','projects.in-progress','projects.pending-quotation','projects.pending-jobs','projects.add-job','projects.jobs-master','projects.pending-printing','projects.printing-master','complaints.all','complaints.in-progress'];
 await page.evaluate(async({D,hash,salt,VIEWS})=>{const a=async(p,id,o)=>{try{return await U.db.collection(p).doc(id).set(o);}catch(e){throw new Error(p+'/'+id+': '+(e.msg||e.message));}},m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o));
  await m('user-roles','emp',{name:'Employee'});await m('user-roles','mgr',{name:'Manager'});
  await m('users','me',{name:'Employee One',email:'e1@x.in',role_id:'emp',pw_hash:hash,pw_salt:salt,allowed_views:VIEWS});await m('users','mg',{name:'Manager One',email:'m1@x.in',role_id:'mgr',pw_hash:hash,pw_salt:salt,allowed_views:VIEWS});
  const L=(id,n,o)=>a('leads',id,Object.assign({lead_no:'26-27/'+n,seq:n,fy:'26-27',date:D,firm_id:'f1',customer_id:'c1',lead_category_id:'lc',lead_subcategory_id:'ls',lead_source_id:'lr',owner_id:'u1',assigned_to:'u1',entered_by:'u1',priority:'High',status:'Active',remarks:'SECRET lead '+n,last_fu:{status:'Pending Follow Up',date:'',next_date:'',remarks:'x',auto:true}},o));
  await L('m1',11,{assigned_to:'me',remarks:'mine'});await L('o1',12);await L('o2',13);await L('o3',14);
  const R=(id,n,o)=>a('recce',id,Object.assign({no:'REC-'+n,seq:n,fy:'26-27',date:D,customer_id:'c1',units:3,target:D,assigned_to:'u1',ppt_by:'u1',status:'In Progress',done:{},site_contact:'9876500000',site_address:'SECRET address '+n},o));
  await R('r1',1,{lead_id:'o1',assigned_to:'me',site_address:'my site'});await R('r2',2,{lead_id:'o1'});await R('r3',3,{lead_id:'m1',site_address:'under my lead'});await R('r9',9,{lead_id:'o3',assigned_to:'',vendor_id:'v1',ppt_by:'me',site_address:'vendor site'});
  const G=(id,n,o)=>a('designs',id,Object.assign({no:'DSN-'+n,seq:n,fy:'26-27',date:D,customer_id:'c1',count:2,due:D,designer:'u1',status:'In Progress',done:{},remarks:'SECRET design '+n},o));
  await G('d1',1,{lead_id:'o2',designer:'me',remarks:'my design'});await G('d2',2,{lead_id:'o2'});
  const Q=(id,o)=>a('quotations',id,Object.assign({firm_id:'f1',customer_id:'c1',mode:'app',date:D,total:7777,line_seq:1,assigned_to:'u1',made_by:id==='q1'?undefined:'u1',sales_person:'u1',remarks:'SECRET quote '+id,items:[{lk:'0',item_id:'i1',qty:'10',uom:'Nos',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180}]},o));
  await Q('q1',{lead_id:'o1',lead_no:'26-27/12',status:'Pending Prepare Quotation',remarks:'open to all'});await Q('q2',{lead_id:'o2',lead_no:'26-27/13',no:'UM-2',status:'Pending Sending'});await Q('q3',{lead_id:'o3',lead_no:'26-27/14',no:'UM-3',made_by:'me',status:'Rejected',remarks:'my quote'});
  const P=(id,n,o)=>a('projects',id,Object.assign({no:'26-27/P'+n,seq:n,fy:'26-27',date:D,due:'2027-12-30',customer_id:'c1',firm_id:'f1',owner:'u1',controller:'u1',status:'In Progress',sheet_status:'Submitted',remarks:'SECRET project '+n},o));
  await P('p1',1,{controller:'me',remarks:'mine'});await P('p2',2);await P('p3',3);
  await Q('q4',{project_id:'p1',no:'UM-4',status:'Approved',approved_once:true,remarks:'for my project'});await Q('q5',{project_id:'p2',no:'UM-5',status:'Approved',approved_once:true});await Q('q6',{project_id:'p3',no:'UM-6',status:'Approved',approved_once:true});
  const J=(id,n,o)=>a('jobs',id,Object.assign({no:'26/27 - '+n,seq:n,fy:'26-27',date:D,customer_id:'c1',status:'In Progress',items:[{lid:'L1',item_id:'i1',name:'Glow Sign Board',qty:10,uom:'Nos',steps:['Printing'],stages:['Printing'],q_line:'0'}],remarks:'SECRET job '+n},o));
  await J('j1',1,{project_id:'p1',quotation_id:'q4',remarks:'job of my project'});await J('j2',2,{project_id:'p2',quotation_id:'q5',remarks:'stage job'});await J('j3',3,{project_id:'p3',quotation_id:'q6'});
  const A=(id,o)=>a('job_assign',id,Object.assign({lid:'L1',stage:'Printing',qty:4,date:D,target:D,completed:0,closed:false,log:[],assignee:'u1',remarks:'SECRET stage '+id},o));
  await A('a1',{job_id:'j2',assignee:'me',remarks:'my stage'});await A('a2',{job_id:'j2',remarks:'same job, other person'});await A('a3',{job_id:'j3'});await A('a4',{job_id:'j1',remarks:'my project'});
  const K=(id,o)=>a('complaints',id,Object.assign({no:id,seq:1,ym:'2612',date:D,customer_id:'c1',status:'Assigned',priority:'High',assigned_to:'u1',details:'SECRET complaint'},o));await K('k1',{assigned_to:'me',details:'mine'});await K('k2');await K('k3',{assigned_to:'',status:'New'});
 },{D,hash,salt,VIEWS});await fresh(page);
 const open=async mail=>{const ctx=await browser.newContext({viewport:{width:1600,height:1000}}),g=await ctx.newPage();g.on('pageerror',e=>errors.push(e.message));g.raw='';g.on('response',async r=>{if(/action=(batch|list|get)/.test(r.url()))try{g.raw+=await r.text();}catch(e){}});await g.goto(url);await g.fill('#login-email',mail);await g.fill('#login-password',pw);await g.click('#login-form button[type=submit]');await g.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await g.waitForTimeout(600);return g;};
 const E=await open('e1@x.in');const wait=ms=>E.waitForTimeout(ms);
 const at=async(g,r)=>{await g.evaluate(r=>{location.hash='';location.hash=r;},r);await g.waitForTimeout(700);await fresh(g);await g.waitForTimeout(350);const t=await g.locator('body').innerText();assert(!t.includes('Something went wrong showing'),r);return g.locator('body').innerText();};
 const count=k=>E.evaluate(k=>{const a=document.querySelector('a.nav-item[href="#'+k+'"] .nav-count');return a?a.textContent:null;},k);
 const shot=async n=>{if(process.env.SHOT)await E.screenshot({path:process.env.SHOT+'/'+n+'.png'});};
 const see=async(r,yes,no)=>{const t=await at(E,r);for(const x of yes)assert(t.includes(x),r+' must show '+x+'\n'+t.slice(0,900));for(const x of no)assert(!t.includes(x),r+' must not show '+x+'\n'+t.slice(0,900));return t;};
 await see('leads.in-progress',['26-27/11'],['26-27/12','26-27/13','26-27/14','26-27/1\n']);await shot('emp-leads');
 await see('recce.in-progress',['26-27/12','my site','vendor site','under my lead'],['SECRET']);assert.equal(await count('recce.in-progress'),'3');await shot('emp-recce');
 await see('design.in-progress',['26-27/13','my design'],['SECRET']);assert.equal(await count('design.in-progress'),'1');
 await see('quotations.prepare',['26-27/12'],['26-27/13']);assert.equal(await count('quotations.prepare'),'1');await shot('emp-prepare');
 // UM-4 is the quotation of their own project (they are its controller): one file.
 await see('quotations.master',['UM-3','UM-4'],['UM-2','UM-5','UM-6']);
 await see('projects.master',['26-27/P1'],['26-27/P2','26-27/P3']);await see('projects.in-progress',['26-27/P1'],['26-27/P2']);await see('projects.pending-quotation',[],['26-27/P']);
 await see('projects.jobs-master',['26/27 - 1'],['26/27 - 2','26/27 - 3']);
 {const t=await see('projects.printing-master',['26/27 - 2','26/27 - 1'],['26/27 - 3']);assert.equal((t.match(/26\/27 - 2/g)||[]).length,1,'the other person\'s part of the same job is not listed');}
 await see('projects.pending-printing',['26/27 - 2'],['26/27 - 3']);
 await see('complaints.all',[],['SECRET']);assert.equal(await count('complaints.all'),'1');
 for(const r of['leads.dashboard','recce.dashboard','design.dashboard','quotations.dashboard','projects.dashboard','leads.pending-tasks','leads.repeat-follow-ups'])await at(E,r);
 // Forms offer only their own leads and projects; preparing a quotation given to someone else works and then it is theirs.
 await at(E,'recce.add');assert.deepEqual(await E.evaluate(()=>[...document.querySelectorAll('#up_src option')].map(o=>o.value).filter(Boolean).sort()),['L:m1','P:p1']);
 // The server never sent what is not theirs.
 assert(!E.raw.includes('SECRET'),(E.raw.match(/.{120}SECRET.{40}/)||[''])[0]);assert(E.raw.replace(/\\\//g,'/').includes('26-27/12'),'the lead number of their recce is there');
 const api=await E.evaluate(async()=>{const t=async f=>{try{await f();return 'saved';}catch(e){return e.msg||e.message;}},g=async(p,id)=>{const s=await U.db.doc(p+'/'+id).get();return s.exists?s.data():null;};return{o1:await g('leads','o1'),r2:await g('recce','r2'),chg:await t(()=>U.upd('recce','r2',{units:9})),own:await t(()=>U.upd('recce','r1',{units:4})),del:await t(()=>U.del('leads','o1')),num:(await g('counters','recce-26-27')).next};});
 assert.equal(api.o1.remarks,undefined);assert.equal(api.r2,null);assert(api.chg.includes('not in your part'));assert.equal(api.own,'saved');assert(api.del.includes('not in your part'));assert.equal(api.num,10,'the next number passes records they do not see');
 // Prepare: a quotation given to another person opens, and is theirs once saved.
 await at(E,'quotations.prepare');await E.locator('[data-a="q-prepare"]').first().click();await wait(700);assert((await E.innerText('#mod-live')).includes('Prepare Quotation for Lead 26-27/12'));assert.equal(await E.evaluate(()=>document.querySelector('#up_made_by').value),'me');assert.equal(await E.evaluate(()=>document.querySelector('#up_firm_id').value),'f1');
 await E.evaluate(()=>{for(const[k,v]of[['sales_person','u1'],['made_by','me'],['checker','u1']]){const e=document.querySelector('#up_'+k);e.value=v;e.dispatchEvent(new Event('change',{bubbles:true}));}});await wait(300);await E.click('#u-pform button[type=submit]');await wait(1500);await fresh(E);
 {const q=await page.evaluate(()=>U.db.doc('quotations/q1').get().then(s=>s.data()));assert.equal(q.status,'Pending Checking',await E.evaluate(()=>document.querySelector('.mv-form-err')?document.querySelector('.mv-form-err').textContent:''));assert.equal(q.made_by,'me');assert.equal(q._p,undefined);assert(/^UC/.test(q.no));}
 await see('quotations.checking',['26-27/12'],[]);await see('quotations.master',['26-27/12','UM-3'],['UM-2','UM-5']);
 // Shared screens: with the view right for Quality Check, Delivery or Invoices they show everybody's, but the person's own lists stay their own.
 await page.evaluate(V=>U.upd(U.m('users'),'me',{allowed_views:V}),VIEWS.concat(['projects.quality-check-due','projects.pending-delivery','invoices.dashboard','invoices.pending-billing','invoices.invoice-master','outsource.dashboard']));await E.reload();await E.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await wait(500);
 for(const r of['projects.quality-check-due','projects.pending-delivery','invoices.dashboard','invoices.pending-billing','invoices.invoice-master','outsource.dashboard'])await at(E,r);
 assert.deepEqual(await E.evaluate(()=>[U.onScreen('projects.quality-check-due',()=>U.rows('jobs').length),U.onScreen('projects.jobs-master',()=>U.rows('jobs').length),U.onScreen('projects.master',()=>U.rows('projects').length)]),[3,1,1]);
 await see('projects.master',['26-27/P1'],['26-27/P2','26-27/P3']);await see('projects.pending-quotation',[],['26-27/P2']);await see('projects.printing-master',['26/27 - 2'],['26/27 - 3']);
 // Given to someone else: it leaves their list. Given to them: it comes.
 await page.evaluate(async()=>{await U.upd('recce','r1',{assigned_to:'u1'});await U.upd('recce','r2',{assigned_to:'me',site_address:'now mine'});});await see('recce.in-progress',['now mine'],['my site']);
 assert(!(await E.evaluate(()=>JSON.stringify(U.data.recce))).includes('"_p":0'));assert.equal((await page.evaluate(()=>U.db.doc('recce/r1').get().then(s=>s.data())))._p,undefined);
 // Any other role sees everything, as before; and a change of role works at the next refresh.
 const M=await open('m1@x.in');await at(M,'recce.in-progress');assert.equal(await M.evaluate(()=>U.rows('recce').length),4);assert.equal(await M.evaluate(()=>U.rows('recce').some(r=>r._p)),false);
 await page.evaluate(()=>U.upd(U.m('users'),'me',{role_id:'mgr'}));await at(E,'recce.in-progress');assert.equal(await E.evaluate(()=>U.rows('recce').length),4);
 await page.evaluate(()=>U.upd(U.m('users'),'me',{role_id:'emp'}));await at(E,'recce.in-progress');assert.equal(await E.evaluate(()=>U.onScreen('recce.in-progress',()=>U.rows('recce').length)),3);
 // View as: an Admin sees the app as the Employee, with their View Permissions, and can save nothing. Others don't get it.
 await page.evaluate(async V=>{await U.upd(U.m('users'),'me',{allowed_views:V});await U.db.collection(U.m('user-roles')).doc('adm').set({name:'Admin',status:'Active'});await U.upd(U.m('users'),'mg',{role_id:'adm',allowed_views:null});},VIEWS);
 const V=await open('m1@x.in');const home=async g=>{await g.evaluate(()=>{location.hash='';});await g.waitForTimeout(900);};await home(V);
 assert((await V.evaluate(()=>[...document.querySelectorAll('#va-sel option')].map(o=>o.textContent))).includes('Employee One · Employee'));if(process.env.SHOT)await V.screenshot({path:process.env.SHOT+'/va-home.png'});
 await E.reload();await E.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed); await home(E);assert.equal(await E.locator('#va-pick').count(),0,'not for an Employee');
 const sees=()=>V.evaluate(()=>['recce.in-progress'].map(k=>U.onScreen(k,()=>U.rows('recce').map(r=>r.id).sort().join())).concat(document.querySelectorAll('#home-view .tile:not([hidden])').length));
 const back=async f=>{await Promise.all([V.waitForNavigation(),f()]);await V.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await V.waitForTimeout(600);};
 await back(()=>V.evaluate(()=>{const e=document.querySelector('#va-sel');e.value='me';e.dispatchEvent(new Event('change',{bubbles:true}));}));assert((await V.innerText('#va-bar')).includes('You are viewing as Employee One'));assert.equal(await V.locator('#va-pick').count(),0);if(process.env.SHOT)await V.screenshot({path:process.env.SHOT+'/va-on.png'});
 // Modules that can't be opened leave no gap: the tiles that show follow each other, four in a row.
 for(const g of[V,E]){const t=await g.evaluate(()=>[...document.querySelectorAll('#home-view .tile')].filter(t=>!t.hidden).map(t=>{const b=t.getBoundingClientRect();return[Math.round(b.left),Math.round(b.top)];}));assert.equal(t.length,6);assert.deepEqual(t.map(x=>x[0]),[0,1,2,3,0,1].map(i=>t[i][0]),JSON.stringify(t));assert.deepEqual(t.map(x=>x[1]),[0,0,0,0,4,4].map(i=>t[i][1]),JSON.stringify(t));assert(t[4][1]>t[0][1]);}
 const tiles=g=>g.evaluate(()=>[...document.querySelectorAll('#home-view .tile')].filter(t=>!t.hidden).length);assert.equal(await tiles(V),await tiles(E));
 await at(V,'recce.in-progress');await at(E,'recce.in-progress');if(process.env.SHOT)await V.screenshot({path:process.env.SHOT+'/va-recce.png'});assert.equal(await V.evaluate(()=>JSON.stringify(U.data.recce)),await E.evaluate(()=>JSON.stringify(U.data.recce)),'exactly what the Employee gets');
 assert.deepEqual(await V.evaluate(()=>[...document.querySelectorAll('a.nav-item')].map(a=>a.getAttribute('href')).join()),await E.evaluate(()=>[...document.querySelectorAll('a.nav-item')].map(a=>a.getAttribute('href')).join()));
 const no=await V.evaluate(async()=>{const t=async f=>{try{await f();return 'saved';}catch(e){return e.msg||e.message;}};return[await t(()=>U.upd('recce','r2',{units:50})),await t(()=>U.add('recce',{no:'x'})),await t(()=>U.del('recce','r2'))];});for(const x of no)assert(x.includes('Nothing can be saved'),x);
 await V.reload();await V.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await V.waitForTimeout(500);assert.equal(await V.locator('#va-bar').count(),1,'stays after a refresh of the page');
 await back(()=>V.click('#va-bar button'));assert.equal(await V.locator('#va-bar').count(),0);await at(V,'recce.in-progress');assert.equal(await V.evaluate(()=>U.rows('recce').length),4);assert.equal(await V.evaluate(async()=>{await U.upd('recce','r2',{units:5});return 'saved';}),'saved');
 // An Employee can't get it by asking the server directly.
 assert.equal(await E.evaluate(async()=>{const r=await fetch('api/index.php?action=batch&paths=recce&vers=',{headers:{'X-View-As':'mg'}});return r.status;}),409);
 // Password box of a user: the eye shows what is typed; nothing typed is lost when the form is drawn again; the new password works.
 const pwBox=()=>page.evaluate(()=>{const p=document.querySelector('#mf-password'),b=p.parentNode.querySelector('.pw-toggle'),x=p.getBoundingClientRect(),y=b.getBoundingClientRect();return{v:p.value,t:p.type,l:b.getAttribute('aria-label'),room:parseFloat(getComputedStyle(p).paddingRight)>=y.width&&y.left>x.left&&y.right<=x.right+1&&y.top>=x.top-1&&y.bottom<=x.bottom+1,wide:Math.abs(x.width-document.querySelector('#mf-email').getBoundingClientRect().width)<2};});
 const edit=async()=>{await go('masters.m-users');await page.click('[data-act="edit"][data-id="u1"]');await page.waitForTimeout(300);};
 await edit();assert.deepEqual(await pwBox(),{v:'',t:'password',l:'Show password',room:true,wide:true});
 await page.fill('#mf-password','New-pass-77');await page.click('[data-act="pw-eye"]');assert.deepEqual(await pwBox(),{v:'New-pass-77',t:'text',l:'Hide password',room:true,wide:true});if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pw-eye.png'});
 await page.click('[data-act="pw-eye"]');assert.equal((await pwBox()).t,'password');await page.click('[data-act="pw-eye"]');
 await page.fill('#mf-email','');await page.click('#mv-form button[type=submit]');await page.waitForTimeout(400);assert((await page.innerText('#mf-email-err')).includes('Enter'));{const b=await pwBox();assert.equal(b.v,'New-pass-77','kept when something else is missing');assert.equal(b.t,'text');}
 await page.evaluate(()=>U.db.collection(U.m('users')).doc('zz').set({name:'Another',email:'z@x.in',status:'Active',pw_hash:'a'.repeat(64),pw_salt:'b'.repeat(32)}));await fresh(page);await page.waitForTimeout(400);assert.equal((await pwBox()).v,'New-pass-77','kept when new data arrives');
 await page.fill('#mf-email','admin');await page.click('#mv-form button[type=submit]');await page.waitForTimeout(900);if(await page.locator('#mv-form').count())assert.equal((await pwBox()).v,'New-pass-77','kept when the save is refused');
 await page.fill('#mf-email','r@x.in');await page.click('#mv-form button[type=submit]');await page.waitForTimeout(1500);assert.equal(await page.locator('#mv-form').count(),0,'saved');
 const signs=async p=>{const c=await browser.newContext(),g=await c.newPage();await g.goto(url);await g.fill('#login-email','r@x.in');await g.fill('#login-password',p);await g.click('#login-form button[type=submit]');await g.waitForTimeout(1500);const ok=await g.evaluate(()=>!!(window.UmangAuth&&window.UmangAuth.signed));await c.close();return ok;};
 assert.equal(await signs('New-pass-77'),true,'the new password works');assert.equal(await signs('wrong'),false);
 await edit();assert.equal((await pwBox()).v,'','a saved password is never shown');assert.equal((await pwBox()).t,'password');await page.click('#mv-form button[type=submit]');await page.waitForTimeout(1500);assert.equal(await signs('New-pass-77'),true,'left blank keeps the password');
 assert(!(await page.evaluate(()=>JSON.stringify(U.data[U.m('users')]))).includes('New-pass-77'));
 assert.deepEqual(errors,[]);console.log('Employee checks passed.');
}finally{if(browser)await browser.close();php.kill();if(process.env.LOGS)console.log(logs.split('\n').filter(x=>/PHP|rror/.test(x)).slice(-8).join('\n'));}})().catch(e=>{console.error(e);process.exit(1);});
