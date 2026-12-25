// Quotations are always made in the app; one uploaded earlier still opens, and jobs for uploaded quotations pick items from the Part Names master.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path'),os=require('os');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(String(e)));page.on('console',m=>{if(m.type()==='error'&&!/ERR_|Failed to load resource/.test(m.text()))errors.push(m.text());});
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,data)=>U.db.collection(p).doc(id).set(data);await a(U.m('customers'),'c1',{name:'Acme',status:'Active'});await a(U.m('users'),'u1',{name:'Ravi',status:'Active'});await a(U.m('firm'),'f1',{name:'Umang',short_name:'UM',status:'Active'});
  await a(U.m('part-names'),'i1',{name:'Glow Sign Board',status:'Active'});await a(U.m('uom'),'n1',{name:'Nos',status:'Active'});await a(U.m('gst'),'g1',{name:'18',status:'Active'});
  await a('leads','l1',{lead_no:'L1',date:'2026-10-01',customer_id:'c1',firm_id:'f1',owner_id:'u1',assigned_to:'u1',status:'In Progress'});
  await a('quotations','q0',{lead_id:'l1',lead_no:'L1',firm_id:'f1',customer_id:'c1',assigned_to:'u1',status:'Pending Prepare Quotation',assigned_date:'2026-10-01'});});
 const go=async(hash)=>{await page.evaluate(h=>location.hash=h,hash);await page.waitForTimeout(300);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),hash);};
 // Always made in the app, whatever was chosen earlier: no type choice, no settings page.
 await page.evaluate(()=>U.db.collection('app_settings').doc('s1').set({key:'quotation',mode:'both'}));await page.waitForTimeout(200);
 await go('quotations.add');assert(!(await page.locator('#up_mode').count()));assert(await page.locator('#qi-wrap').isVisible());assert.equal(await page.locator('a[href="#quotations.quotation-settings"]').count(),0);
 await go('quotations.prepare');await page.locator('[data-a="q-prepare"]').first().click();await page.waitForTimeout(250);assert(!(await page.locator('#up_mode').count()));assert(await page.locator('#qi-wrap').isVisible());
 // One saved earlier from an uploaded file still opens as it was.
 await page.evaluate(()=>U.upd('quotations','q0',{mode:'upload',no:'UM-1',seq:1,fy:'26-27',date:'2026-10-02',expiry:'2026-10-20',status:'Pending Checking',items:[],subtotal:10000,gst:1800,round_off:0,total:11800,sales_person:'u1',made_by:'u1',file:{id:'x1',name:'quote.pdf'}}));await page.waitForTimeout(200);
 await page.evaluate(()=>U.P.acts['q-edit']('q0'));await page.waitForTimeout(400);assert(await page.locator('#up_amt_before').isVisible());assert(!(await page.locator('#up_mode').count()));
 await go('quotations.master');await page.locator('[data-a="q-view"]').first().click();await page.waitForTimeout(200);const vt=await page.locator('#u-modal').innerText();assert(vt.includes('Uploaded quotation'));assert(await page.locator('#u-modal a[data-blob]').count());await page.keyboard.press('Escape');
 // Job for a project from the uploaded quotation: particulars come from the Part Names master.
 await page.evaluate(async()=>{await U.upd('quotations','q0',{status:'Approved'});await U.db.collection('projects').doc('p1').set({no:'P1',seq:1,date:'2026-10-01',customer_id:'c1',firm_id:'f1',lead_id:'l1',quotation_id:'q0',owner:'u1',status:'In Progress'});});await page.waitForTimeout(200);
 await go('projects.add-job');await page.selectOption('#up_project_id','p1');await page.waitForTimeout(300);
 const opts=await page.locator('select[name="ji_src_0"]').evaluate(e=>[...e.options].map(o=>o.text));assert(opts.includes('Glow Sign Board'),JSON.stringify(opts));assert.equal(opts[0],'Select Item');
 // "+" beside Particular adds a new Part Names entry and selects it in that row; a same-name entry is reused.
 await page.locator('[data-a="ji-new-item"][data-id="0"]').click();await page.waitForTimeout(200);assert(await page.locator('#u-modal').isVisible());
 await page.fill('#um_name','Acrylic LED Letter');await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(400);
 const ni=await page.evaluate(()=>U.mact('part-names').find(x=>x.name==='Acrylic LED Letter'));assert(ni,'new item saved');
 assert.equal(await page.locator('select[name="ji_src_0"]').evaluate(e=>e.value),'I:'+ni.id);
 await page.locator('[data-a="ji-add"]').click();await page.waitForTimeout(200);await page.locator('[data-a="ji-new-item"][data-id="1"]').click();await page.waitForTimeout(200);
 await page.fill('#um_name','glow sign  board');await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(400);
 assert.equal(await page.evaluate(()=>U.mact('part-names').filter(x=>x.name.toLowerCase()==='glow sign board').length),1);assert.equal(await page.locator('select[name="ji_src_1"]').evaluate(e=>e.value),'I:i1');
 assert.equal(await page.locator('select[name="ji_src_0"]').evaluate(e=>e.value),'I:'+ni.id,'row 1 keeps its item');
 assert.deepEqual(errors,[]);console.log('Quotation mode checks passed: always made in the app, earlier uploaded quotation opens, job items from the Part Names master.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
