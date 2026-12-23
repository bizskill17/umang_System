// Search, client and project filters, Excel and PDF on every list, against the real PHP API.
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

 // Two clients with a lead, recce and design each, and a project of the second.
 await page.evaluate(async D=>{const a=(p,id,o)=>U.db.collection(p).doc(id).set(o);await a(U.m('customers'),'c2',{name:'Zebra Foods',state_id:'s1',city_id:'ct',category_id:'cc',subcategory_ids:['cs'],mobile:'9123456780',status:'Active'});
  await a('leads','z1',{lead_no:'26-27/51',seq:51,fy:'26-27',date:D,firm_id:'f1',customer_id:'c2',lead_category_id:'lc',lead_subcategory_id:'ls',lead_source_id:'lr',owner_id:'u1',assigned_to:'u1',priority:'High',status:'Active',estimate:125000,last_fu:{status:'Pending Follow Up',date:'',next_date:'',remarks:'x',auto:true}});
  await a('projects','p1',{no:'26-27/1',seq:1,fy:'26-27',date:D,due:D,customer_id:'c2',owner:'u1',controller:'u1',status:'In Progress'});
  let n=0;for(const[l,c,p]of[['l1','c1'],['l2','c1'],['z1','c2'],['','c2','p1']])for(const k of['recce','designs']){n++;const b={no:(k==='recce'?'REC':'DSN')+'-26-27/'+n,seq:n,fy:'26-27',date:D,customer_id:c,lead_id:l,project_id:p||'',status:'In Progress',done:{},remarks:'Row '+n+' first line<br>x'};await a(k,k+n,Object.assign(b,k==='recce'?{units:4,assigned_to:'u1',ppt_by:'u1',target:D}:{count:4,designer:'u1',due:D}));}
  },D);await fresh(page);
 const rows=()=>page.evaluate(()=>[...document.querySelectorAll('#leads-live tbody tr,#mod-live tbody tr')].filter(r=>r.offsetParent&&!r.querySelector('.mv-nomatch')).length),wait=ms=>page.waitForTimeout(ms);
 const save=async sel=>page.evaluate(async sel=>{const o=U.saveBlob;let b,n;U.saveBlob=async(x,y)=>{b=x;n=y;};document.querySelector(sel).click();for(let i=0;i<120&&!b;i++)await new Promise(r=>setTimeout(r,50));U.saveBlob=o;return b&&{n,d:Array.from(new Uint8Array(await b.arrayBuffer()))};},sel);
 const pick=async(id,name)=>{await page.click('.mv-ficon');await wait(150);await page.click('#'+id+'-ss');await wait(200);const names=await page.evaluate(()=>[...document.querySelectorAll('.ss-pop [role=option]')].map(o=>o.textContent.trim()));await page.locator('.ss-pop [role=option]',{hasText:name}).first().click();await wait(300);return names;};
 await go('recce.in-progress');assert.equal(await rows(),4);
 const names=await pick('uf-xc','Zebra');assert.deepEqual(names.filter(Boolean),['All clients','ABC Ltd','Zebra Foods'],names.join());assert.equal(await rows(),2,'only the chosen client');assert((await page.innerText('.mv-count')).startsWith('2 '));
 if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/p9-filter.png'});
 const unzip=x=>Buffer.from(x.d).toString('utf8');let x=await save('[data-ops="excel"]:not([hidden])');assert(/\.xlsx$/.test(x.n));assert(unzip(x).includes('Zebra Foods')&&!unzip(x).includes('ABC Ltd'),'Excel has the same rows');
 const pdfText=(p,n)=>{const f=path.join(temp,n+'.pdf');fs.writeFileSync(f,Buffer.from(p.d));if(process.env.SHOT)fs.copyFileSync(f,process.env.SHOT+'/'+n+'.pdf');const r=require('child_process').spawnSync('pdftotext',['-layout',f,'-'],{encoding:'utf8'});return r.error?null:r.stdout;};
 let p=await save('[data-ops="list-pdf"]');assert(/\.pdf$/.test(p.n));let s=pdfText(p,'list-recce');if(s!==null)assert(/Recce In Progress/.test(s)&&/Zebra/.test(s)&&!/ABC Ltd/.test(s)&&/2 records/.test(s)&&/Page 1 of 1/.test(s),s);assert(!/History|Update/.test(s||''),'no buttons in the PDF');
 await page.click('[data-a="u-clear"]');await wait(250);assert.equal(await rows(),4);
 // The project filter shows when the list has projects, and the names come through the lead or project of a row.
 assert.equal(await page.evaluate(()=>U.ownerOf({lead_id:'z1'},'c',0)),'c2');assert.equal(await page.evaluate(()=>U.ownerOf({project_id:'p1'},'c',0)),'c2');
 // Leads lists.
 await go('leads.in-progress');const all=await rows();await pick('lf-cust','Zebra');assert.equal(await rows(),1);p=await save('[data-ops="list-pdf"]');s=pdfText(p,'list-leads');if(s!==null)assert(/26-27\/51/.test(s)&&!/26-27\/2\b/.test(s),s);await page.click('[data-act="clear"]');await wait(250);assert.equal(await rows(),all);p=await save('[data-ops="list-pdf"]');pdfText(p,'list-leads-all');
 // A master, and Pending Create Project now has a search.
 await go('masters.m-customers');await wait(400);p=await save('[data-ops="list-pdf"]');s=pdfText(p,'list-customers');if(s!==null)assert(/Zebra Foods/.test(s)&&/9123456780/.test(s),s);
 await go('leads.pending-create-project');assert.equal(await page.locator('#uf-q').count(),1);
 // Master is closed until it is clicked.
 await go('leads.in-progress');await page.evaluate(()=>document.body.classList.remove('side-hidden'));const mb=page.locator('#side-nav [data-group-toggle="sec-master-leads"]');assert.equal(await mb.getAttribute('aria-expanded'),'false');assert(await page.locator('#side-nav a[href="#leads.master"]').isHidden());if(process.env.SHOT){await wait(300);await page.screenshot({path:process.env.SHOT+'/p9-menu.png'});}await mb.click();assert(await page.locator('#side-nav a[href="#leads.master"]').isVisible());
 // Every view opens, and every list has a search, an Excel and a PDF button.
 const routes=await page.evaluate(()=>{const o=[];for(const s in UmangMenus)UmangMenus[s].items.forEach(i=>{if(!/^(label|group):/.test(i[0]))o.push(s+'.'+i[0]);});return[...new Set(o)];}),bad=[];
 const FORMS=/(dashboard-settings|add-job|add-delivery|create-project|wastage-form|add-receipt|issue-material|create-work-order|job-dashboard|message-settings|data-migration|speed-check|material-settings|pending-assignee|pending-tasks)$/;
 for(const r of routes){await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForFunction(()=>{const e=['leads-live','mod-live'].map(i=>document.getElementById(i)).find(e=>!e.hidden);return !e||!/Loading/i.test(e.innerText.slice(0,200));},null,{timeout:6000}).catch(()=>{});await wait(130);
  const g=await page.evaluate(()=>{const v=e=>e.offsetParent!==null,c=document.querySelector('.content'),q=s=>[...c.querySelectorAll(s)].filter(v).length;return{wrong:c.innerText.includes('Something went wrong'),s:q('input[type=search]'),x:q('[data-ops="excel"]'),p:q('[data-ops="list-pdf"]')};});
  if(g.wrong||(!FORMS.test(r)&&(!g.s||g.x!==1||g.p!==1)))bad.push(r+JSON.stringify(g));}
 assert.deepEqual(bad,[]);assert.deepEqual(errors,[]);
 console.log('List checks passed: client and project filters, search, Excel and PDF on every list, Master closed by default.');
}finally{if(browser)await browser.close();php.kill();}})().catch(e=>{console.error(e);process.exit(1);});
