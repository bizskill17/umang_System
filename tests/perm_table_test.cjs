// Rights table in Users: View, Add, Edit per screen, Data All or Own only, Copy from another user; what a person then may do.
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=root?require(root+'/playwright'):require('playwright');
const fresh=require('./fresh.cjs');
const fs=require('fs'),path=require('path'),os=require('os'),http=require('http'),assert=require('assert'),{spawn}=require('child_process');
(async()=>{const temp=fs.mkdtempSync(path.join(os.tmpdir(),'umang-perm-ui-')),web=path.join(temp,'public_html');fs.mkdirSync(web);fs.mkdirSync(path.join(temp,'config'));fs.cpSync('api',path.join(web,'api'),{recursive:true});fs.copyFileSync('index.html',path.join(web,'index.html'));fs.cpSync('assets',path.join(web,'assets'),{recursive:true});
const pass='UI-test-only-password-123';fs.writeFileSync(path.join(temp,'config/database.php'),"<?php return json_decode('"+JSON.stringify({driver:'sqlite',host:'localhost',database:'umang_test',username:'test',password:'REPLACE_UNUSED',admin_username:'admin',admin_password:pass})+"',true);");
const srv=http.createServer();await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;await new Promise(r=>srv.close(r));const url='http://127.0.0.1:'+port;let logs='';const php=spawn(process.env.UMANG_PHP||'php',['-S','127.0.0.1:'+port,'-t',web]);php.stdout.on('data',b=>logs+=b);php.stderr.on('data',b=>logs+=b);
let browser;try{for(let i=0;i<100;i++){try{await fetch(url+'/api/index.php?action=session');break;}catch(e){await new Promise(r=>setTimeout(r,50));}}
 browser=await chromium.launch({executablePath:process.env.UMANG_CHROMIUM,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1600,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));await page.route('**/pdf-lib.min.js',r=>r.fulfill({path:root+'/pdf-lib/dist/pdf-lib.min.js',contentType:'application/javascript'}));await page.goto(url);await page.fill('#login-email','admin');await page.fill('#login-password',pass);await page.click('#login-form button[type=submit]');await page.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await page.waitForTimeout(400);
 const pw='Perm-test-1',salt='d'.repeat(32),hash=require('crypto').pbkdf2Sync(pw,salt,120000,32,'sha256').toString('hex');
 await page.evaluate(async([hash,salt])=>{const m=(k,id,o)=>U.db.collection(U.m(k)).doc(id).set(Object.assign({status:'Active'},o));
  await m('state','s1',{name:'Assam'});await m('city','ct',{name:'Guwahati',state_id:'s1'});await m('customer-category','cc',{name:'Retail'});await m('customer-subcategory','cs',{name:'Shop'});
  await m('customers','c1',{name:'ABC Ltd',state_id:'s1',city_id:'ct',category_id:'cc',subcategory_ids:['cs'],mobile:'9876543210'});await m('user-roles','emp',{name:'Employee'});
  await m('users','tpl',{name:'Template Person',email:'t@x.in',pw_hash:hash,pw_salt:salt,allowed_views:['leads.in-progress','master:m-customers'],perm_add:['master:m-customers'],perm_edit:[],data_own:['leads']});
  await window.UmangServer.pollNow();},[hash,salt]);
 const go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForTimeout(700);};
 const shot=async(g,n)=>{if(process.env.SHOT)await g.screenshot({path:process.env.SHOT+'/'+n+'.png'});};
 // The table: one row per screen with View, Add, Edit; Data per section; Copy from fills it.
 await go('masters.m-users');await page.click('[data-act="add"]');await page.waitForTimeout(500);
 assert.equal(await page.locator('.pm-table').count()>5,true);assert(await page.locator('select[name="data_own__leads"]').count());assert.equal(await page.locator('select[name="data_own__masters"]').count(),0);
 await page.fill('#mf-name','New Staff');await page.fill('#mf-email','n@x.in');await page.fill('#mf-password','Perm-test-1');await page.selectOption('#mf-role_id','emp',{force:true});await page.waitForTimeout(300);
 await page.selectOption('[data-pm="copy"]','tpl');await page.waitForTimeout(500);
 const st=()=>page.evaluate(()=>{const g=n=>[...document.querySelectorAll('input[name="'+n+'"]:checked')].map(c=>c.value).sort();return{v:g('allowed_views'),a:g('perm_add'),e:g('perm_edit'),d:[...document.querySelectorAll('select[name^="data_own__"]')].filter(s=>s.value==='own').map(s=>s.name.slice(10))};});
 let s=await st();assert.deepEqual(s.v,['leads.in-progress','master:m-customers']);assert.deepEqual(s.a,['master:m-customers']);assert.deepEqual(s.e,[]);assert.deepEqual(s.d,['leads']);
 // Edit needs View: ticking Edit ticks View; unticking View clears Add and Edit.
 await page.check('input[name="perm_edit"][value="leads.add"]');s=await st();assert(s.v.includes('leads.add'));await page.uncheck('input[name="allowed_views"][value="leads.add"]');s=await st();assert(!s.e.includes('leads.add')&&!s.v.includes('leads.add'));
 await page.evaluate(()=>{const g=document.querySelector('.pm-group');g.classList.add('open');g.scrollIntoView();});await shot(page,'perm-table');
 await page.click('#mv-form button[type=submit]');await page.waitForTimeout(1500);
 const u=await page.evaluate(()=>JSON.parse(JSON.stringify(U.mrows('users').find(x=>x.name==='New Staff'))));assert.deepEqual(u.allowed_views.sort(),['leads.in-progress','master:m-customers']);assert.deepEqual(u.perm_add,['master:m-customers']);assert.deepEqual(u.perm_edit,[]);assert.deepEqual(u.data_own,['leads']);
 // That person: Customers may be added but not changed; Leads In Progress is view only.
 const ctx=await browser.newContext({viewport:{width:1400,height:900}}),g=await ctx.newPage();g.on('pageerror',e=>errors.push(e.message));await g.route('**/pdf-lib.min.js',r=>r.fulfill({path:root+'/pdf-lib/dist/pdf-lib.min.js',contentType:'application/javascript'}));
 await g.goto(url);await g.fill('#login-email','New Staff');await g.fill('#login-password','Perm-test-1');await g.click('#login-form button[type=submit]');await g.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);await g.waitForTimeout(800);
 await g.evaluate(()=>{location.hash='';location.hash='masters.m-customers';});await g.waitForTimeout(1200);assert(await g.locator('[data-act="add"]').count(),'may add');assert.equal(await g.locator('.master-actions-head').count(),0,'may not change');await shot(g,'perm-customers');
 assert.equal(await g.evaluate(()=>[window.UmangCan('add','master:m-customers'),window.UmangCan('edit','master:m-customers'),window.UmangCan('write','leads.in-progress')].join()),'true,false,false');
 assert((await g.evaluate(async()=>{try{await U.upd(U.m('customers'),'c1',{address:'x'});return 'saved';}catch(e){return e.msg||e.message;}})).includes('only view'));
 assert.deepEqual(errors,[]);console.log('Rights table checks passed: table, Data per section, Copy from, View needed for Add or Edit, saved rights, add without change in a master, view only.');
 }catch(e){console.error(logs.split('\n').filter(l=>/error|warning|notice|fatal/i.test(l)).slice(-12).join('\n'));throw e;}finally{if(browser)await browser.close();php.kill();}
})().catch(e=>{console.error(e);process.exit(1);});
