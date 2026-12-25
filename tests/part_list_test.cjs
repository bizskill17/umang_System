// Part Names as the one item list, with a long list (3,300 names): quotation, charges, jobs without a quotation, templates and the spelling of a new name.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1500,height:900}});const errors=[];page.on('pageerror',e=>errors.push(String(e)));
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,data)=>U.db.collection(p).doc(id).set(data);await a(U.m('customers'),'c1',{name:'Acme',status:'Active'});await a(U.m('users'),'u1',{name:'Ravi',status:'Active'});await a(U.m('firm'),'f1',{name:'Umang',short_name:'UM',status:'Active'});await a(U.m('uom'),'n1',{name:'Nos',status:'Active'});await a(U.m('gst'),'g1',{name:'18',status:'Active'});
  await a(U.m('items'),'old',{name:'Old Board',status:'Active'});await a(U.m('items'),'same',{name:'Vinyl Sticker 8',status:'Active'});await a(U.m('items'),'x9',{name:'Only In Items',status:'Active'});
  for(let i=0;i<3300;i++)U.db.collection(U.m('part-names')).doc('p'+i).set({name:['Vinyl Sticker','ACP Letter','Flex Banner','SMPS Unit'][i%4]+' '+i,status:'Active'});await a(U.m('part-names'),'h1',{name:'Transport',category:'Charge',status:'Active'});
  await a('job_templates','old',{item_id:'old',parts:[{name:'Frame',per:1,steps:[]}]});
  await a('leads','l1',{lead_no:'L1',date:'2026-10-01',customer_id:'c1',firm_id:'f1',owner_id:'u1',assigned_to:'u1',status:'In Progress'});
  await a('quotations','q0',{lead_id:'l1',lead_no:'L1',no:'UM-1',seq:1,fy:'26-27',date:'2026-10-02',expiry:'2026-10-20',firm_id:'f1',customer_id:'c1',status:'Pending Checking',sales_person:'u1',made_by:'u1',line_seq:2,items:[{lk:'0',item_id:'old',make:'Production',qty:'1',uom:'Nos',rate:'100',gst_pct:'18'},{lk:'1',item_id:'same',make:'Production',qty:'1',uom:'Nos',rate:'100',gst_pct:'18'}],subtotal:200,gst:36,total:236});});
 const shot=async n=>{if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/'+n+'.png'});};const names=q=>page.locator(q).evaluate(e=>[...e.options].map(o=>o.text));
 const open=async q=>{await page.locator(q+' + .ss-btn, '+q+' ~ .ss-btn').first().click();await page.waitForTimeout(150);};
 // An older quotation keeps its items; the list itself is Part Names only, and is filled when it is opened.
 await page.evaluate(()=>{location.hash='quotations.master';});await page.waitForTimeout(500);await page.evaluate(()=>U.P.acts['q-edit']('q0'));await page.waitForTimeout(500);
 assert.deepEqual((await names('#qi_item_id_0')).slice(1),['Old Board']);const t0=Date.now();await open('#qi_item_id_0');const ms=Date.now()-t0;let l=await names('#qi_item_id_0');
 assert(l.length>3290&&l.includes('ACP Letter 1')&&l.includes('Old Board')&&!l.includes('Only In Items')&&!l.includes('Transport'),String(l.length));assert.equal(await page.inputValue('#qi_item_id_0'),'old');await page.keyboard.press('Escape');
 await open('#qi_item_id_1');l=await names('#qi_item_id_1');assert.equal(l.filter(x=>x==='Vinyl Sticker 8').length,1);assert.equal(l.filter(x=>x==='Vinyl Sticker 4').length,1);await page.keyboard.press('Escape');
 // A charge has the charges of Part Names only.
 await page.selectOption('[name="qi_type_1"]','Charge',{force:true});await page.waitForTimeout(250);assert.deepEqual((await names('#qi_item_id_1')).slice(1),['Transport']);
 // "+": the spelling is only shown; a word we don't know and that is like nothing we have passes; the right name is one press away.
 await page.evaluate(()=>{const b=document.querySelector('[data-a="q-new-item"][data-id="0"]');b.click();});await page.waitForTimeout(250);await page.fill('#um_name','SMPS Banana Khadi');await page.waitForTimeout(80);assert.equal(await page.locator('.spell:not([hidden])').count(),0);
 await page.fill('#um_name','Vinly Stiker Round');await page.waitForTimeout(80);assert.equal(await page.locator('.spell button').innerText(),'Vinyl Sticker Round');await shot('spell-check');await page.click('.spell button');assert.equal(await page.inputValue('#um_name'),'Vinyl Sticker Round');assert.equal(await page.locator('.spell:not([hidden])').count(),0);
 await page.click('#u-mform button[type=submit]');await page.waitForTimeout(400);assert(await page.evaluate(()=>U.rows(U.m('items')).length===3));assert.equal(await page.locator('#qi_item_id_0').evaluate(e=>e.selectedOptions[0].text),'Vinyl Sticker Round');
 // A template of an item of the old list is used for the same name too; the template form offers Part Names.
 await page.evaluate(()=>location.hash='projects.template-add');await page.waitForTimeout(500);l=await names('#up_item_id');assert(l.includes('ACP Letter 1')&&!l.includes('Transport')&&!l.includes('Only In Items'));
 // The master has the photo, the category and the spelling check.
 await page.evaluate(()=>location.hash='masters.m-part-names');await page.waitForTimeout(500);await shot('part-names');
 assert.deepEqual(errors,[]);console.log('Part Names list passed; a dropdown of 3,300 names opens in '+ms+' ms.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
