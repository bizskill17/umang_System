// Stage 2: charges in a quotation, + Add Charge, Production / Readymade per job, item numbers 456(1), and what is left to make.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1600,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(String(e)));page.on('console',m=>{if(m.type()==='error'&&!/ERR_|Failed to load resource/.test(m.text()))errors.push(m.text());});
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,d)=>U.db.collection(p).doc(id).set(d);await a(U.m('customers'),'c1',{name:'Acme',status:'Active'});await a(U.m('users'),'u1',{name:'Ravi',status:'Active'});await a(U.m('firm'),'f1',{name:'Umang',short_name:'UM',status:'Active'});await a(U.m('vendors'),'v1',{name:'Ramesh',status:'Active'});await a(U.m('machines'),'m1',{name:'Printer 1',job_step:'Printing',status:'Active'});
  await a(U.m('items'),'i1',{name:'Glow Sign Board',status:'Active'});await a(U.m('items'),'i2',{name:'Standee',status:'Active'});await a(U.m('items'),'h1',{name:'Installation Charges',category:'Charge',status:'Active'});await a(U.m('uom'),'n1',{name:'Nos',status:'Active'});await a(U.m('gst'),'g1',{name:'18',status:'Active'});
  await a('leads','l1',{lead_no:'L1',date:'2026-12-01',customer_id:'c1',firm_id:'f1',owner_id:'u1',assigned_to:'u1',status:'Completed'});});
 const go=async h=>{await page.evaluate(h=>{location.hash='';location.hash=h;},h);await page.waitForTimeout(350);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),h);};
 const shot=async n=>{if(process.env.SHOT){await page.evaluate(()=>{const e=document.querySelector('.mv-form-err');if(e)e.style.display='none';});await page.screenshot({path:process.env.SHOT+'/'+n+'.png'});}};
 const save=async()=>{await page.locator('#u-pform button[type=submit]').click();await page.waitForTimeout(450);};const msave=async()=>{await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(450);};
 const err=()=>page.locator('.mv-form-err').innerText();
 // Quotation with two goods, a lumpsum charge and a charge by quantity.
 await page.evaluate(()=>{U.P.forms['quotations.add']={v:{date:U.today(),expiry:U.today(),items:[{}],src:'L:l1',firm_id:'f1',sales_person:'u1',made_by:'u1',_fixedSrc:1},err:'',saving:false};U.P.keepForm=true;location.hash='quotations.add';});await page.waitForTimeout(500);
 const row=async(i,item,q,rate)=>{await page.selectOption(`[name="qi_item_id_${i}"]`,item);if(q!=null){await page.fill(`[name="qi_qty_${i}"]`,String(q));await page.selectOption(`[name="qi_uom_${i}"]`,'Nos');}await page.fill(`[name="qi_rate_${i}"]`,String(rate));await page.selectOption(`[name="qi_gst_pct_${i}"]`,'18');};
 await row(0,'i1',10,5000);await page.locator('[data-a="q-add-row"]').click();await page.waitForTimeout(150);await row(1,'i2',10,1000);
 assert(!(await page.locator('[name="qi_item_id_0"] option').allInnerTexts()).includes('Installation Charges'),'charges are not offered as goods');
 await page.locator('[data-a="q-add-charge"]').click();await page.waitForTimeout(200);assert.deepEqual((await page.locator('[name="qi_item_id_2"] option').allInnerTexts()).slice(1),['Installation Charges']);assert.equal(await page.locator('[name="qi_qty_2"]').count(),0);
 await save();assert(/choose an item|enter the amount/.test(await err()));await row(2,'h1',null,15000);
 await page.locator('[data-a="q-add-charge"]').click();await page.waitForTimeout(200);await page.selectOption('[name="qi_basis_3"]','qty');await page.waitForTimeout(200);await row(3,'h1',10,150);await shot('q-charges');await save();
 let q=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('quotations')[0])));assert.deepEqual(q.items.map(i=>[i.kind||'',i.basis||'',i.qty,i.lk]),[['','','10','0'],['','','10','1'],['charge','lump','1','2'],['charge','qty','10','3']]);assert.equal(q.subtotal,50000+10000+15000+1500);
 const pdf=await page.evaluate(async()=>typeof U.qtyText(U.rows('quotations')[0].items[2]));assert.equal(pdf,'string');
 await page.evaluate(async id=>{await U.upd('quotations',id,{status:'Approved',approved_at:'2026-12-02'});await U.db.collection('projects').doc('p1').set({no:'P1',seq:1,fy:'26-27',date:'2026-12-03',due:'2026-12-30',customer_id:'c1',firm_id:'f1',lead_id:'l1',quotation_id:id,owner:'u1',status:'In Progress'});},q.id);
 // Only goods are left to make.
 await go('projects.pending-jobs');let t=await page.locator('body').innerText();assert(/Glow Sign Board: 10/.test(t)&&/Standee: 10/.test(t)&&!/Installation Charges:/.test(t),t.slice(0,900));
 await go('projects.add-job');await page.fill('#up_manual_no','456');await page.selectOption('#up_project_id','p1');await page.waitForTimeout(300);assert.equal(await page.locator('.ji-tr').count(),2);
 await page.fill('[name="ji_qty_0"]','6');await page.fill('[name="ji_qty_1"]','6');await save();assert((await err()).includes('choose Production or Readymade'));
 await page.locator('[data-a="ji-allprod"]').click();await page.waitForTimeout(150);await save();assert((await err()).includes('tick at least one applicable step'));
 await page.check('[name="ji_st_printing_0_0"]');await page.check('[name="ji_st_printing_1_0"]');
 // The same standee can be made and bought in one job; together they can't pass the quotation.
 await page.locator('[data-a="ji-add"]').click();await page.waitForTimeout(150);await page.selectOption('[name="ji_src_2"]',q.id+':1');await page.waitForTimeout(200);await page.fill('[name="ji_qty_2"]','5');await page.selectOption('[name="ji_type_2"]','Production');await page.waitForTimeout(150);await page.check('[name="ji_st_laser_2_0"]');await save();assert((await err()).includes('already in another Production row'));
 await page.selectOption('[name="ji_type_2"]','Readymade');await page.waitForTimeout(150);assert.equal(await page.locator('[name="ji_st_laser_2_0"]').isVisible(),false);await save();assert((await err()).includes('in all rows together (11)'));
 await page.fill('[name="ji_qty_2"]','4');await shot('add-job');await save();
 let j=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs')[0])));assert.deepEqual(j.items.map(i=>[i.lid,i.type,i.qty,i.steps.length]),[['L1','Production',6,1],['L2','Production',6,1],['L3','Readymade',4,0]]);
 // Four boards are left, so the project stays in Pending Job Creation; numbers show everywhere; readymade goes to QC at once.
 await go('projects.pending-jobs');t=await page.locator('body').innerText();assert(/Glow Sign Board: 4 of 10/.test(t)&&!/Standee:/.test(t));await shot('left');
 await go('projects.in-progress');assert((await page.locator('body').innerText()).includes('P1'));
 await go('projects.assign-printing');t=await page.locator('body').innerText();assert(/456\(1\)/.test(t)&&/456\(2\)/.test(t)&&!/456\(3\)/.test(t));
 await go('projects.quality-check-due');t=await page.locator('body').innerText();assert(/456\(3\)/.test(t)&&!/456\(1\)/.test(t));await shot('qc');
 // Before work starts numbers close up. After it starts they stay and a removed number isn't used again.
 const edit=async()=>{await page.evaluate(id=>U.P.acts['j-edit'](id),j.id);await page.waitForTimeout(400);};
 await edit();await page.locator('[data-a="ji-del"][data-id="1"]').click();await page.waitForTimeout(150);await save();j=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs')[0])));assert.deepEqual(j.items.map(i=>[i.lid,i.type]),[['L1','Production'],['L2','Readymade']]);
 await page.evaluate(async id=>{await U.add('job_assign',{job_id:id,lid:'L1.1',stage:'Printing',qty:6,completed:2,machine_id:'m1',date:U.today()});await U.db.collection('projects').doc('p1').update({x:1});},j.id);
 await edit();await page.locator('[data-a="ji-del"][data-id="1"]').click();await page.waitForTimeout(150);await page.locator('[data-a="ji-add"]').click();await page.waitForTimeout(150);await page.selectOption('[name="ji_src_1"]',q.id+':1');await page.waitForTimeout(200);await page.selectOption('[name="ji_type_1"]','Readymade');await page.waitForTimeout(150);await page.fill('[name="ji_qty_1"]','3');await save();
 j=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs')[0])));assert.deepEqual(j.items.map(i=>i.lid),['L1','L3']);assert.equal(j.lid_seq,3);
 // Two of six printed: two are due for QC, and the rest come back later.
 const due=()=>page.evaluate(id=>U.PJ.qcDue(U.get('jobs',id),U.get('jobs',id).items[0]),j.id);const listed=()=>page.evaluate(id=>U.PJ.qcPendingItem(U.get('jobs',id),U.get('jobs',id).items[0]),j.id);
 assert.equal(await due(),2);await page.evaluate(id=>U.add('qc',{job_id:id,lid:'L1',passed:2,hold:0,date:U.today()}),j.id);await page.waitForTimeout(60);assert.equal(await listed(),false);await page.evaluate(()=>U.upd('job_assign',U.rows('job_assign')[0].id,{completed:6}));await page.waitForTimeout(60);assert.equal(await due(),4);assert.equal(await listed(),true);
 // + Add Charge updates the approved quotation at once; it waits for checking; jobs aren't affected.
 await go('projects.in-progress');await page.locator('[data-a="p-view"]').first().click();await page.waitForTimeout(300);await page.locator('#u-modal [data-a="p-charge"]').click();await page.waitForTimeout(400);
 await page.selectOption('#um_item_id','__new');await page.waitForTimeout(150);await page.fill('#um_name','Transport Charges');await page.fill('#um_rate','2000');await page.selectOption('#um_gst_pct','18');await page.selectOption('#um_by','u1');await page.fill('#um_reason','Second trip');await shot('add-charge');await msave();
 const q2=await page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('quotations')[0])));assert.equal(q2.status,'Approved');assert.equal(q2.revision,1);assert.equal(q2.subtotal,q.subtotal+2000);assert.equal(q2.items[4].chk,'pending');assert.equal(q2.items[4].lk,'4');assert.equal(q2.versions[0].total,q.total);assert.equal(await page.evaluate(()=>U.mact('items').find(x=>x.name==='Transport Charges').category),'Charge');
 await go('quotations.checking');t=await page.locator('body').innerText();assert(t.includes('Charges to check')&&t.includes('Transport Charges')&&t.includes('Second trip'));await shot('check-charge');await page.locator('[data-a="q-charge-ok"]').click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');await msave();assert.equal(await page.evaluate(()=>U.chargesToCheck().length),0);assert.equal(await page.evaluate(()=>U.rows('quotations')[0].items[4].chk),'ok');
 // A project with only charges needs no job.
 await page.evaluate(async()=>{const it=U.rows('quotations')[0].items[2];await U.db.collection('quotations').doc('qc').set({no:'UM-9',seq:9,lead_id:'l1',firm_id:'f1',customer_id:'c1',mode:'app',status:'Approved',date:'2026-12-05',total:17700,items:[Object.assign({},it,{lk:'0'})]});await U.db.collection('projects').doc('p2').set({no:'P2',seq:2,fy:'26-27',date:'2026-12-05',due:'2026-12-30',customer_id:'c1',firm_id:'f1',quotation_id:'qc',owner:'u1',status:'In Progress'});});await page.waitForTimeout(100);
 assert.deepEqual(await page.evaluate(()=>[U.PJ.pendJob(U.get('projects','p2')),U.PJ.working(U.get('projects','p2')),U.PJ.pendJob(U.get('projects','p1')),U.BILL.charges().filter(x=>x.p.id==='p2').length]),[false,true,true,1]);
 await go('projects.job-items-master');assert((await page.locator('body').innerText()).includes('456(1)'));await go('projects.dashboard');await go('projects.job-dashboard');await go('projects.pending-delivery');assert((await page.locator('body').innerText()).includes('456(1)'));
 assert.deepEqual(errors,[]);console.log('Job type checks passed: charges by lumpsum and quantity, Production and Readymade, item numbers, left to make, part-quantity QC, Add Charge and its check, charge-only projects.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
