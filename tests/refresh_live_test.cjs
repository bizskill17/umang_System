// Refresh on a screen whose file comes late (slow line): the screen opens by itself, never the text "is the next step in the build" (seen on the live site 02/01/2027). Real server, throw-away copy.
const {chromium}=require(process.env.UMANG_NODE_MODULES+'/playwright'),assert=require('node:assert/strict'),fs=require('fs'),path=require('path'),os=require('os'),http=require('http'),{spawn}=require('child_process');(async()=>{const temp=fs.mkdtempSync(path.join(os.tmpdir(),'umang-rf-')),web=path.join(temp,'public_html');fs.mkdirSync(web);fs.mkdirSync(path.join(temp,'config'));fs.cpSync('api',path.join(web,'api'),{recursive:true});fs.copyFileSync('index.html',path.join(web,'index.html'));fs.cpSync('assets',path.join(web,'assets'),{recursive:true});
const pass='UI-test-only-password-123';fs.writeFileSync(path.join(temp,'config/database.php'),"<?php return json_decode('"+JSON.stringify({driver:'sqlite',host:'localhost',database:'umang_test',username:'test',password:'REPLACE_UNUSED',admin_username:'admin',admin_password:pass})+"',true);");
const srv=http.createServer();await new Promise(r=>srv.listen(0,'127.0.0.1',r));const port=srv.address().port;await new Promise(r=>srv.close(r));const url='http://127.0.0.1:'+port,php=spawn(process.env.UMANG_PHP||'php',['-S','127.0.0.1:'+port,'-t',web],{env:Object.assign({},process.env,{PHP_CLI_SERVER_WORKERS:'3'})});php.stderr.on('data',()=>{});let browser;
try{for(let i=0;i<100;i++){try{await fetch(url+'/api/index.php?action=session');break;}catch(e){await new Promise(r=>setTimeout(r,50));}}
 browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});const errors=[],g=await(await browser.newContext({viewport:{width:1366,height:850}})).newPage();g.on('pageerror',e=>errors.push(e.message));
 await g.goto(url);await g.fill('#login-email','admin');await g.fill('#login-password',pass);await g.click('#login-form button[type=submit]');await g.waitForFunction(()=>window.U&&U.db&&window.UmangAuth.signed);
 const late=/assets\/(work-orders|proforma|receipts|installation|quote-sheet)\.js/,here=h=>g.waitForFunction(k=>document.readyState!=='loading'&&U.P.cur===k&&!document.getElementById('mod-live').hidden&&document.getElementById('page-ph').hidden&&document.getElementById('mod-live').innerText.trim(),h,{timeout:20000});
 for(const slow of [0,1200]){
  await g.unrouteAll();if(slow)await g.route(late,async r=>{await new Promise(z=>setTimeout(z,slow));await r.continue();});
  for(const h of ['invoices.pending-billing','invoices.add-proforma','projects.in-progress']){
   await g.goto('about:blank');const go=g.goto(url+'/#'+h);go.catch(()=>{});
   if(slow&&h==='invoices.pending-billing'){ // signed in, file not here yet: "Loading…", not the old text
    await g.waitForFunction(()=>window.UmangAuth&&window.UmangAuth.ready&&document.getElementById('page-next').textContent==='Loading…',null,{timeout:15000});assert(!/next step in the build/.test(await g.locator('#mod-view').innerText()));}
   await go;await here(h);assert.equal(await g.evaluate(()=>location.hash),'#'+h);}
 }
 // A form with something typed in it is not opened again by this.
 await g.unrouteAll();await g.goto('about:blank');await g.goto(url+'/#invoices.add-proforma');await here('invoices.add-proforma');await g.fill('#mod-live [name=notes]','My note');await g.waitForTimeout(1500);assert.equal(await g.inputValue('#mod-live [name=notes]'),'My note');
 // The home page is as before.
 await g.goto('about:blank');await g.goto(url);await g.waitForFunction(()=>document.body.classList.contains('on-home')&&!document.getElementById('home-view').hidden);
 assert.deepEqual(errors,[]);console.log('PASS refresh_live');
}catch(e){console.error(e);process.exitCode=1;}finally{if(browser)await browser.close();php.kill();fs.rmSync(temp,{recursive:true,force:true});}process.exit();})();
