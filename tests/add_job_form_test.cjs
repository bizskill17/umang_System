// Add Job: opened from the tile Pending Job Creation of Projects In Progress (one row per project and quotation) with project and quotation fixed,
// date and job number given by the system, item type and size from the quotation, Copy Row to split, used items not offered again.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path');
const SHOTS=process.env.JOB_SHOTS||'';
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});
 const page=await browser.newPage({viewport:{width:1440,height:1000},deviceScaleFactor:SHOTS?2:1});const errors=[];
 page.on('pageerror',e=>errors.push(String(e)));page.on('console',m=>{if(m.type()==='error'&&!/ERR_|Failed to load resource/.test(m.text()))errors.push(m.text());});
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,data)=>U.db.collection(p).doc(id).set(data);
  await a(U.m('customers'),'c1',{name:'4 Line Constructions',status:'Active'});await a(U.m('users'),'u1',{name:'Pankaj Jain',status:'Active'});await a(U.m('users'),'u2',{name:'Anindita Thakuria',status:'Active'});
  await a(U.m('firm'),'f1',{name:'Umang',short_name:'UMANG',status:'Active'});
  await a(U.m('part-names'),'i1',{name:'3MM Clear Acrylic',status:'Active'});await a(U.m('part-names'),'i2',{name:'Flex Banner',status:'Active'});await a(U.m('part-names'),'i3',{name:'Standee',status:'Active'});
  for(const u of ['cm','Foot','Nos'])await a(U.m('uom'),'u_'+u,{name:u,status:'Active'});
  await a('quotations','q1',{no:'UC-26/27-0002',date:'2026-12-22',status:'Approved',customer_id:'c1',firm_id:'f1',total:5000,project_id:'p1',items:[{item_id:'i1',description:'23cmx2cm',width:'23',height:'2',qty:'5',uom:'cm',make:'Readymade',lk:'0'},{item_id:'i2',description:'Shop front',width:'10',height:'3',qty:'2',uom:'Foot',make:'Production',lk:'1'}]});
  await a('quotations','q2',{no:'UC-26/27-0003',date:'2026-12-22',status:'Approved',customer_id:'c1',firm_id:'f1',total:900,project_id:'p1',items:[{item_id:'i3',description:'Roll-up',qty:'3',uom:'Nos',make:'Readymade',lk:'0'}]});
  await a('projects','p1',{no:'26-27/2',seq:2,fy:'26-27',date:'2026-12-22',due:'2027-01-05',customer_id:'c1',firm_id:'f1',quotation_id:'q1',owner:'u1',controller:'u1',status:'In Progress',sheet_status:'Submitted'});
  await a(U.m('part-names'),'pn1',{name:'Frame',status:'Active'});await a(U.m('part-names'),'pn2',{name:'Flex Face',status:'Active'});
  await a('jobs','old',{no:'26/27 - 455',seq:455,fy:U.fy(U.today()),date:U.today(),project_id:'px',customer_id:'c1',status:'Canceled',items:[]});
 });
 const go=async(hash)=>{await page.evaluate(h=>location.hash=h,hash);await page.waitForTimeout(350);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),hash);};
 const save=async()=>{await page.locator('#u-pform button[type=submit]').last().click();await page.waitForTimeout(450);};
 // No design is approved, so the view Pending Job Creation is empty. Its tile in Projects In Progress has one row for each project + quotation with ready-made items; the banner waits for its design.
 await go('projects.pending-jobs');assert((await page.innerText('#mod-live')).includes('Every approved design is in a job.'));
 const tileJ=async()=>{await go('projects.in-progress');await page.evaluate(()=>{const t=[...document.querySelectorAll('#mod-live .ls-tile')].find(t=>t.dataset.id==='Pending Job Creation');if(t&&t.getAttribute('aria-pressed')!=='true')t.click();});await page.waitForTimeout(300);};
 await tileJ();const rows=page.locator('#mod-live tbody tr');assert.equal(await rows.count(),2);
 const t=await page.locator('#mod-live tbody').innerText();assert(t.includes('UC-26/27-0002')&&t.includes('UC-26/27-0003')&&t.includes('3MM Clear Acrylic')&&t.includes('Standee')&&!t.includes('Flex Banner'),t);
 if(SHOTS)await page.locator('#mod-live').screenshot({path:SHOTS+'/pending-jobs.png'});
 await page.locator('[data-a="p-job"][data-id="p1|q1"]').click();await page.waitForTimeout(450);
 const body=await page.locator('#u-pform').innerText();
 // Date, job no., project and quotation are fixed.
 assert.equal(await page.locator('#up_date').count()+await page.locator('#up_manual_no').count()+await page.locator('#up_project_id').count()+await page.locator('#up_quotation_id').count(),0);
 assert(!body.includes('Job No')&&!body.includes(await page.evaluate(()=>U.fy2(U.today())+' - 456')),'no job number before saving');assert(body.includes('26-27/2')&&body.includes('UC-26/27-0002'));
 assert(!body.includes('Set all to Production')&&!body.includes('Add Charge')&&!body.includes('Readymade: no parts'));
 assert.equal(await page.locator('.ji-tr').count(),2);assert(await page.locator('[name="ji_type_0"]').isDisabled()&&await page.locator('[name="ji_type_1"]').isDisabled());
 assert(await page.locator('[data-a="ji-add"]').isDisabled(),'every item is already in a row');
 assert.equal(await page.evaluate(()=>getComputedStyle(document.querySelector('.ji-table .qi-del')).backgroundColor),'rgb(220, 38, 38)');
 // Split the acrylic: 2 now, Copy Row gives the 3 left.
 await page.fill('[name="ji_qty_0"]','2');await page.fill('[name="ji_qty_1"]','2');
 await page.locator('[data-a="ji-copy"][data-id="0"]').click();await page.waitForTimeout(250);
 assert.equal(await page.inputValue('[name="ji_qty_1"]'),'3');assert.equal(await page.inputValue('[name="ji_src_1"]'),'q1:'+await page.evaluate(()=>U.qKey(U.get('quotations','q1').items[0],0)));
 assert.equal(await page.locator('[name="ji_src_1"] option').count(),2,'only this item and the placeholder');
 assert.equal((await page.locator('.pt-no').first().innerText()).trim(),'1');
 await page.check('[name="ji_st_printing_2_0"]');
 if(SHOTS){await page.locator('#u-pform').screenshot({path:SHOTS+'/add-job.png'});await page.evaluate(()=>{const w=document.querySelector('.ji-table').closest('.mv-table-wrap');w.scrollLeft=w.scrollWidth;});await page.waitForTimeout(150);await page.locator('.ji-table').screenshot({path:SHOTS+'/add-job-actions.png'});}
 await page.fill('[name="ji_qty_1"]','4');await save();assert((await page.locator('#u-pform').innerText()).includes('in all rows together (6)'));
 await page.fill('[name="ji_qty_1"]','3');await save();
 const j=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs').find(x=>x.id!=='old'))));assert((await page.locator('body').innerText()).includes('Job '+(await page.evaluate(()=>U.fy2(U.today())+' - 456'))+' added with'),'number shown after saving');
 assert.equal(j.no,await page.evaluate(()=>U.fy2(U.today())+' - 456'));assert.equal(j.date,await page.evaluate(()=>U.today()));assert.equal(j.quotation_id,'q1');
 assert.deepEqual(j.items.map(i=>[i.type,i.qty]),[['Readymade',2],['Readymade',3],['Production',2]]);
 // q1 is done; q2 is still waiting.
 await tileJ();assert.equal(await page.locator('#mod-live tbody tr').count(),1);assert((await page.locator('#mod-live tbody').innerText()).includes('UC-26/27-0003'));
 // Pencil beside the quotation: item type, description and location change at once, with no new approval.
 await page.locator('[data-a="p-job"][data-id="p1|q2"]').click();await page.waitForTimeout(450);
 assert.equal(await page.inputValue('[name="ji_type_0"]'),'Readymade');
 await page.locator('[data-a="jq-edit"][data-id="q2"]').click();await page.waitForTimeout(250);
 assert.equal(await page.locator('#um_mk_0').count(),1);assert.equal(await page.locator('#um_qty_0').count(),0);
 await page.selectOption('#um_mk_0','Production');await page.fill('#um_lc_0','Reception');await page.fill('#um_ds_0','Roll-up, 3x6 ft');
 if(SHOTS)await page.locator('#u-modal').screenshot({path:SHOTS+'/quote-pencil.png'});
 await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(450);
 const q2=await page.evaluate(()=>JSON.parse(JSON.stringify(U.get('quotations','q2'))));
 assert.equal(q2.status,'Approved');assert(!q2.revision);assert.equal(q2.items[0].make,'Production');assert.equal(q2.items[0].description,'Roll-up, 3x6 ft');assert.equal(q2.items[0].location,'Reception');assert.equal(q2.items[0].qty,'3');assert.equal(q2.type_edits.length,1);
 assert.equal(await page.inputValue('[name="ji_type_0"]'),'Production');assert.equal(await page.inputValue('[name="ji_loc_0"]'),'Reception');assert(await page.locator('.pt-wrap').count()>0,'Production row shows parts and steps');
 // Part name comes from the Part Names master; "+" adds a new name to it.
 assert.equal(await page.locator('select[name="ji_pn_0_0"] option').count(),6);
 await page.locator('[data-a="pn-add"][data-id="0_0"]').click();await page.waitForTimeout(200);await page.fill('#um_name','Base Plate');await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(450);
 assert.equal(await page.inputValue('select[name="ji_pn_0_0"]'),'Base Plate');assert(await page.evaluate(()=>U.mact('part-names').some(x=>x.name==='Base Plate')));
 await page.selectOption('select[name="ji_pn_0_0"]','Frame');assert.equal(await page.inputValue('select[name="ji_pn_0_0"]'),'Frame');
 // Each part has its own width and height; its steps sit on a line below.
 await page.locator('[data-a="pt-add"][data-id="0"]').click();await page.waitForTimeout(200);await page.selectOption('select[name="ji_pn_0_1"]','Flex Face');
 assert.equal(await page.locator('select[name="ji_pu_0_0"]').inputValue(),'Inch','part unit starts as Inch');
 await page.selectOption('select[name="ji_pu_0_0"]','Nos');await page.waitForTimeout(100);assert.ok(await page.locator('[name="ji_pw_0_0"]').isDisabled(),'Nos part has no size');
 await page.selectOption('select[name="ji_pu_0_0"]','Inch');await page.selectOption('select[name="ji_pu_0_1"]','Foot');await page.waitForTimeout(100);assert.ok(!(await page.locator('[name="ji_pw_0_0"]').isDisabled()));
 await page.fill('[name="ji_pw_0_0"]','36');await page.fill('[name="ji_ph_0_0"]','72');await page.fill('[name="ji_pw_0_1"]','34');await page.fill('[name="ji_ph_0_1"]','70');
 assert.equal(await page.locator('.pt-steps-tr').count(),2);await page.check('[name="ji_st_fabrication_0_0"]');await page.check('[name="ji_st_printing_0_1"]');await page.fill('[name="ji_qty_0"]','3');
  assert.equal((await page.locator('#ji_pa_0_0').innerText()).trim(),'54','36 x 72 inch x 3 = 54 sq ft');
 assert.equal((await page.locator('#ji_pa_0_1').innerText()).trim(),'7,140','34 x 70 ft x 3');
 // Actual Qty: blank means the job quantity; a typed number is that part's own quantity.
 assert.equal(await page.locator('.pt-table th:has-text("Qty in 1 Piece")').count(),0);assert.equal(await page.getAttribute('[name="ji_pq_0_1"]','placeholder'),'3');await page.fill('[name="ji_pq_0_1"]','6');await page.waitForTimeout(100);assert.equal((await page.locator('#ji_pa_0_1').innerText()).trim(),'14,280');

 if(SHOTS)await page.locator('#u-pform').screenshot({path:SHOTS+'/add-job-q2.png'});
 await page.locator('#u-pform button[type=submit]').last().click();await page.waitForTimeout(450);
 const j2=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs').find(x=>x.quotation_id==='q2'))));
 assert.deepEqual(j2.items[0].parts.map(p=>[p.name,p.width,p.height,p.unit,p.qty,p.steps]),[['Frame','36','72','Inch',3,['Fabrication']],['Flex Face','34','70','Foot',6,['Printing']]]);

 // The Job Order PDF prints the parts under the grey job item line.
 const pdf=await page.evaluate(async(id)=>{let out;const keep=U.savePdf;U.savePdf=async(b,n)=>{out=[n,Array.from(b)];};await U.jobPdf(id);U.savePdf=keep;return out;},j2.id);
 assert.ok(pdf[0].startsWith('Job-Order-'));if(SHOTS)require('fs').writeFileSync(SHOTS+'/job-order.pdf',Buffer.from(pdf[1]));
 assert.deepEqual(errors,[]);console.log('Add Job checks passed: one row per project and quotation, fixed date/number/project/quotation, locked item type, Copy Row split, used items hidden, red dustbin.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
