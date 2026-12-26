// A job needs an approved quotation: Projects Pending Quotation, Pending Job Creation, Add Job and the server.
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


 await page.evaluate(async D=>{const a=(p,id,o)=>U.db.collection(p).doc(id).set(o);await a(U.m('items'),'i1',{name:'Glow Sign Board',status:'Active'});await a(U.m('uom'),'n1',{name:'Nos',status:'Active'});
  const P=(id,n,o)=>a('projects',id,Object.assign({no:'26-27/'+n,seq:n,fy:'26-27',date:D,due:'2027-12-30',customer_id:'c1',firm_id:'f1',owner:'u1',controller:'u1',status:'In Progress'},o));await P('p1',1);await P('p2',2);await P('p3',3,{status:'Completed'});},D);await fresh(page);
 const wait=ms=>page.waitForTimeout(ms),text=()=>page.innerText('#mod-live'),has=async(r,n)=>{await go(r);await wait(250);return(await text()).includes(n);},shot=async n=>{if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/'+n+'.png'});};
 const offered=async id=>{await go('projects.add-job');await wait(300);return page.evaluate(id=>[...document.querySelectorAll('#up_project_id option')].some(o=>o.value===id),id);};
 const add=o=>page.evaluate(async o=>{try{await U.add('jobs',o);return '';}catch(e){return e.msg||e.message;}},Object.assign({project_id:'p1',customer_id:'c1',status:'Pending',items:[],date:D},o));
 assert.equal(await has('projects.pending-quotation','26-27/1'),true);assert.equal((await text()).includes('26-27/3'),false,'not a finished project');assert((await text()).includes('Not made'));
 assert.equal(await has('projects.pending-jobs','26-27/1'),false);assert.equal(await has('projects.in-progress','26-27/1'),true,'every open project');assert.deepEqual(await page.evaluate(()=>U.PJ.workOf(U.get('projects','p1'))),['Pending Sheet','Pending Quotation','Assign Designer'],'all three are still open');assert.equal(await offered('p1'),false);
 // An open Add Job form for such a project says why; the server refuses too.
 await go('projects.pending-quotation');await page.evaluate(()=>U.P.acts['p-job']('p1|'));await wait(500);assert((await text()).includes('no approved quotation yet'));assert.equal(await page.locator('.ji-table').count(),0);assert((await add({})).includes('no approved quotation'));
 // Add Quotation from the view opens the quotation for this project.
 await go('projects.pending-quotation');await page.locator('[data-a="p-quote"][data-id="p1"]').click();await wait(500);assert.equal(await page.evaluate(()=>location.hash),'#quotations.add');assert.equal(await page.evaluate(()=>U.P.forms['quotations.add'].v.src),'P:p1');await page.evaluate(()=>{U.P.forms={};});
 // Quotations > Pending Prepare Quotation holds the projects without a quotation too, and the menu counts them. The same list under Leads is for leads only.
 const prep=async()=>{await go('quotations.prepare');await wait(300);return page.evaluate(()=>({rows:[...document.querySelectorAll('#mod-live .mv-table tbody tr')].filter(r=>r.cells.length>1).map(r=>[...r.cells].map(c=>c.innerText.trim())),menu:(document.querySelector('#side-nav a[href="#quotations.prepare"] .nav-count')||{}).textContent,foot:(document.querySelector('#mod-live .mv-count')||{}).textContent}));};
 {const r=await prep();assert.deepEqual(r.rows.map(x=>x[1]),['26-27/2','26-27/1'],'open projects only');assert.equal(r.menu,'2');assert.equal(r.foot,'2 quotations to prepare');assert.deepEqual([r.rows[1][0],r.rows[1][2],r.rows[1][3],r.rows[1][5],r.rows[1][9]],['—','ABC Ltd','Ravi (Project Owner)','Project created, quotation not made yet','Add Quotation']);await shot('prepare-projects');}
 await page.locator('[data-a="p-quote"][data-id="p1"]').click();await wait(500);assert.equal(await page.evaluate(()=>location.hash+' '+U.P.forms['quotations.add'].v.src),'#quotations.add P:p1');await page.evaluate(()=>{U.P.forms={};});
 await go('leads.prepare-quotation');assert.equal(await page.locator('#mod-live [data-a="p-quote"]').count(),0);
 // The quotation form offers only leads and projects without a quotation; a rejected one does not count.
 const srcs=async()=>{await go('leads.dashboard');await page.evaluate(()=>{U.P.forms={};});await go('quotations.add');await wait(300);return page.evaluate(()=>[...document.querySelectorAll('#up_src option')].map(o=>o.value));};
 let o=await srcs();assert(o.includes('P:p1')&&o.includes('P:p2'));
 // Choosing the project fills its firm; a firm chosen after that stays.
 await page.evaluate(()=>{const e=document.querySelector('#up_src');e.value='P:p1';e.dispatchEvent(new Event('change',{bubbles:true}));});await wait(400);assert.equal(await page.evaluate(()=>document.querySelector('#up_firm_id').value),'f1');await page.evaluate(()=>{const e=document.querySelector('#up_firm_id');e.value='';e.dispatchEvent(new Event('change',{bubbles:true}));});await wait(300);assert.equal(await page.evaluate(()=>document.querySelector('#up_firm_id').value),'');await page.evaluate(()=>{U.P.forms={};});
 // The quotation moves on; only the approval makes the project ready for a job.
 await page.evaluate(async D=>{await U.db.collection('quotations').doc('q1').set({no:'UM-1',firm_id:'f1',customer_id:'c1',project_id:'p1',mode:'app',status:'Pending Checking',date:D,total:1180,line_seq:1,items:[{lk:'0',item_id:'i1',description:'',width:'',height:'',qty:'10',uom:'Nos',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180}]});},D);await fresh(page);
 assert.equal(await has('projects.pending-quotation','Pending Checking'),true);assert.equal(await page.locator('[data-a="p-quote"][data-id="p1"]').count(),0);await shot('pq-view');
 {let r=await prep();assert.deepEqual(r.rows.map(x=>x[1]),['26-27/2'],'gone once a quotation is made');assert.equal(r.menu,'1');assert.equal(r.foot,'1 quotation to prepare');
  // One given from a lead stands in the same list, with its own buttons; a canceled quotation does not count for the project.
  await page.evaluate(async D=>{await U.db.collection('quotations').doc('qx').set({customer_id:'c1',project_id:'p2',firm_id:'f1',status:'Canceled',date:D,items:[]});await U.db.collection('quotations').doc('ql').set({customer_id:'c1',lead_id:'l1',lead_no:'26-27/1',firm_id:'f1',assigned_to:'u1',status:'Pending Prepare Quotation',assigned_date:D,assigned_at:U.now(),assign_remarks:'Urgent'});},D);await fresh(page);
  r=await prep();assert.deepEqual(r.rows.map(x=>[x[0],x[1],x[5],x[9].replace(/\s+/g,' ')]).sort(),[['26-27/1','—','Quotation assigned from lead: Urgent','Prepare Cancel'],['—','26-27/2','Project created, quotation not made yet','Add Quotation']].sort());assert.equal(r.menu,'2');assert.equal(r.rows[0][0],'26-27/1','of one day the latest stands first, a lead or a project');
  await page.fill('#uf-q','26-27/2');await wait(500);assert.equal(await page.locator('#mod-live .mv-table tbody tr').count(),1);await page.evaluate(()=>{U.P.st={};});
  await go('leads.prepare-quotation');assert.equal(await page.locator('#mod-live [data-a="q-prepare"]').count(),1);assert.equal(await page.locator('#mod-live [data-a="p-quote"]').count(),0);}
 assert.equal(await offered('p1'),false);assert((await add({quotation_id:'q1'})).includes('not approved yet'));
 await page.evaluate(async()=>{await U.upd('quotations','q1',{status:'Approved',approved_once:true});});await fresh(page);
 assert.equal(await has('projects.pending-quotation','26-27/1'),false);assert.equal(await has('projects.pending-jobs','26-27/1'),true);assert.equal(await offered('p1'),true);assert.equal(await add({quotation_id:'q1'}),'');
 o=await srcs();assert(!o.includes('P:p1')&&o.includes('P:p2'));await page.evaluate(()=>U.upd('quotations','q1',{status:'Rejected'}).catch(()=>{}));await fresh(page);if(await page.evaluate(()=>U.get('quotations','q1').status==='Rejected')){o=await srcs();assert(o.includes('P:p1'));}
 // A free rework job needs no quotation.
 assert.equal(await add({project_id:'p2',rework:{ref:'x'}}),'');
 await go('projects.dashboard');assert.deepEqual(errors,[]);console.log('Pending quotation checks passed.');
}finally{if(browser)await browser.close();php.kill();}})().catch(e=>{console.error(e);process.exit(1);});
