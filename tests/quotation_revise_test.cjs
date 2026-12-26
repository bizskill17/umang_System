// Editing a quotation after it was sent or approved: back to checking, old version kept, lines of older jobs protected, jobs not held up.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(String(e)));page.on('console',m=>{if(m.type()==='error'&&!/ERR_|Failed to load resource/.test(m.text()))errors.push(m.text());});
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,d)=>U.db.collection(p).doc(id).set(d);await a(U.m('customers'),'c1',{name:'Acme',status:'Active'});await a(U.m('users'),'u1',{name:'Ravi',status:'Active'});await a(U.m('firm'),'f1',{name:'Umang',short_name:'UM',status:'Active'});
  await a(U.m('part-names'),'i1',{name:'Glow Sign Board',status:'Active'});await a(U.m('part-names'),'i2',{name:'Standee',status:'Active'});await a(U.m('part-names'),'i3',{name:'ACP Board',status:'Active'});await a(U.m('uom'),'n1',{name:'Nos',status:'Active'});await a(U.m('gst'),'g1',{name:'18',status:'Active'});
  await a('leads','l1',{lead_no:'L1',date:'2026-10-01',customer_id:'c1',firm_id:'f1',owner_id:'u1',assigned_to:'u1',status:'Completed'});
  const it=(id,q,r)=>({item_id:id,description:'',width:'',height:'',qty:String(q),uom:'Nos',rate:String(r),gst_pct:'18',amount:q*r*1.18});
  await a('quotations','q1',{no:'UM-26/27-0001',seq:1,fy:U.fy('2026-10-01'),lead_id:'l1',lead_no:'L1',firm_id:'f1',customer_id:'c1',sales_person:'u1',made_by:'u1',checker:'u1',date:'2026-10-01',expiry:'2026-10-16',mode:'app',status:'Approved',approved_at:'2026-10-02',sent:{date:'2026-10-01'},items:[it('i2',5,1000),it('i1',10,5000)],subtotal:55000,gst:9900,discount:0,round_off:0,total:64900});
  await a('projects','p1',{no:'P1',seq:1,date:'2026-10-03',customer_id:'c1',firm_id:'f1',lead_id:'l1',quotation_id:'q1',owner:'u1',status:'In Progress'});
  await a('jobs','j1',{no:'26/27 - 456',seq:456,fy:'2026-27',date:'2026-10-04',project_id:'p1',quotation_id:'q1',customer_id:'c1',status:'Pending',items:[{lid:'L1',src:'q1:1',item_id:'i1',qty:6,uom:'Nos',steps:['Printing']}]});});
 const go=async h=>{await page.evaluate(h=>{location.hash='';location.hash=h;},h);await page.waitForTimeout(350);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),h);};
 const q=()=>page.evaluate(()=>JSON.parse(JSON.stringify(U.get('quotations','q1'))));
 const save=async()=>{await page.locator('#u-pform button[type=submit]').click();await page.waitForTimeout(400);};
 const modalSave=async()=>{await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(400);};
 const openRev=async reason=>{await page.locator('[data-a="q-revise"]').first().click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');await page.fill('#um_reason',reason);await modalSave();};
 await go('projects.dashboard');await go('projects.add-job');
 // A reason is required.
 await go('quotations.master');await page.locator('[data-a="q-revise"]').first().click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');await modalSave();assert(await page.locator('#u-modal').isVisible(),'reason required');await page.fill('#um_reason','Customer wants 12 boards');if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/edit.png'});await modalSave();
 assert((await page.locator('#u-pform h2').innerText()).includes('Revise Quotation'));
 // The line that an older job was made from (before 26/12/2026) can't go below 6 or be removed; removing the other line keeps that job linked.
 await page.fill('[name="qi_qty_1"]','4');await save();assert((await page.locator('.mv-form-err').innerText()).includes('6 already in jobs'));
 await page.fill('[name="qi_qty_1"]','12');await page.locator('[data-a="q-del-row"][data-id="1"]').click();await page.waitForTimeout(150);await save();assert((await page.locator('.mv-form-err').innerText()).includes('already in a job'));
 await go('quotations.master');await openRev('Customer wants 12 boards');
 await page.fill('[name="qi_qty_1"]','12');await page.locator('[data-a="q-del-row"][data-id="0"]').click();await page.waitForTimeout(150);await page.locator('[data-a="q-add-row"]').click();await page.waitForTimeout(150);
 await page.selectOption('[name="qi_item_id_1"]','i3');await page.fill('[name="qi_qty_1"]','2');await page.selectOption('[name="qi_uom_1"]','Nos');await page.fill('[name="qi_rate_1"]','100');await save();
 let x=await q();assert.equal(x.status,'Pending Checking');assert.equal(x.revision,1);assert.equal(x.no,'UM-26/27-0001');assert.equal(x.approved_at,'');assert.equal(x.sent,null);assert.equal(x.approved_once,true);
 assert.deepEqual(x.items.map(i=>[i.lk,i.item_id,i.qty]),[['1','i1','12'],['2','i3','2']]);assert.equal(x.versions.length,1);assert.equal(x.versions[0].total,64900);assert.equal(x.versions[0].items.length,2);assert.equal(x.versions[0].reason,'Customer wants 12 boards');
 // Project value stays at the approved version, no second project is offered, and jobs go on, new ones too.
 assert.equal(await page.evaluate(()=>U.projValue(U.get('projects','p1'))),64900);assert.equal(await page.evaluate(()=>U.PJ.approvedFree().length),0);
 await go('projects.add-job');assert(await page.evaluate(()=>[...document.querySelectorAll('#up_project_id option')].some(o=>o.value==='p1')),'a revision stops no job');
 await go('projects.pending-quotation');assert((await page.locator('#mod-live').innerText()).includes('Being revised'));
 await go('projects.jobs-in-progress');assert((await page.locator('body').innerText()).includes('456'));
 // Checking offers "Go back to approved", never "Cancel".
 await go('quotations.checking');assert.equal(await page.locator('[data-a="q-cancel"]').count(),0);assert.equal(await page.locator('[data-a="q-restore"]').count(),1);
 await page.locator('[data-a="q-check"]').first().click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');await modalSave();assert.equal((await q()).status,'Pending Sending');
 await page.evaluate(()=>U.upd('quotations','q1',{status:'Pending Approval',sent:{date:'2026-10-06'},next_fu:'2026-10-07'}));await go('quotations.client-approval');assert.equal(await page.locator('[data-a="q-outcome"]').count(),1,'sent again shows in Client Approval');
 await page.locator('[data-a="q-outcome"]').first().click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');assert(!(await page.locator('#um_status option').allInnerTexts()).includes('Lead Cancel'));await page.selectOption('#um_status','Quotation Approved');await page.waitForTimeout(150);await modalSave();
 x=await q();assert.equal(x.status,'Approved');
 // The older job stays with its line, now up to the 12 of the revised quotation; its item can't be changed. A new job of the project starts empty.
 await page.evaluate(()=>U.P.acts['j-edit']('j1'));await page.waitForTimeout(400);assert(await page.locator('[name="ji_src_0"]').isDisabled());assert.equal(await page.getAttribute('[name="ji_qty_0"]','max'),'12');
 await page.selectOption('[name="ji_type_0"]','Readymade');await page.waitForTimeout(150);await page.fill('[name="ji_qty_0"]','13');await save();assert((await page.locator('.mv-form-err').innerText()).includes('only 12 of this item'));
 await page.fill('[name="ji_qty_0"]','12');await save();assert.deepEqual(await page.evaluate(()=>U.get('jobs','j1').items.map(i=>[i.src,i.qty])),[['q1:1',12]]);await page.evaluate(()=>U.upd('jobs','j1',{items:[{lid:'L1',src:'q1:1',item_id:'i1',qty:6,uom:'Nos',steps:['Printing']}]}));
 await go('projects.add-job');await page.evaluate(()=>{P=U.P;delete P.forms['projects.add-job'];U.render();});await page.waitForTimeout(200);await page.selectOption('#up_project_id','p1');await page.waitForTimeout(300);assert.equal(await page.locator('.ji-tr').count(),1);assert.equal(await page.inputValue('[name="ji_src_0"]'),'');assert.equal(await page.locator('[name="ji_src_0"]').isDisabled(),false);
 // Edit again, then go back to the approved version.
 await go('quotations.master');await openRev('Trial change');await page.fill('[name="qi_rate_1"]','999');await save();assert.equal((await q()).revision,2);
 await go('quotations.checking');await page.locator('[data-a="q-restore"]').first().click();await page.waitForTimeout(200);await page.selectOption('#um_by','u1');await page.fill('#um_reason','Client said no');await modalSave();
 x=await q();assert.equal(x.status,'Approved');assert.equal(x.revision,1);assert.equal(x.items[1].rate,'100');assert.equal(x.versions.length,3);
 // Earlier versions are listed in View; another quotation can be added to the project and counts in its value.
 await go('quotations.master');await page.locator('[data-a="q-view"]').first().click();await page.waitForTimeout(200);assert.equal(await page.locator('.q-versions details').count(),3);if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/versions.png',fullPage:true});await page.keyboard.press('Escape');
 const v0=await page.evaluate(()=>U.projValue(U.get('projects','p1')));
 await go('projects.in-progress');await page.locator('[data-a="p-view"]').first().click();await page.waitForTimeout(300);await page.locator('[data-a="p-quote"]').click();await page.waitForTimeout(400);
 await page.selectOption('[name="qi_item_id_0"]','i2');await page.fill('[name="qi_qty_0"]','5');await page.selectOption('[name="qi_uom_0"]','Nos');await page.fill('[name="qi_rate_0"]','2000');await page.selectOption('#up_made_by','u1');await save();
 assert.equal(await page.locator('#up_checker').count(),0,'no checker for a project quotation');const q2=await page.evaluate(()=>U.rows('quotations').find(r=>r.id!=='q1'));assert(q2,'second quotation saved');assert.equal(q2.project_id,'p1');assert.notEqual(q2.no,'UM-26/27-0001');
 // Made against the project, so it is approved when saved, and counts at once.
 assert.equal(q2.status,'Approved');assert.equal(q2.made_for,'project');assert.equal(q2.approved_by,'u1');assert(q2.approved_at);await page.waitForTimeout(100);assert.equal(await page.evaluate(()=>U.projValue(U.get('projects','p1'))),v0+10000);assert.equal(await page.evaluate(()=>U.PJ.approvedFree().length),0);
 await go('projects.in-progress');await page.locator('[data-a="p-view"]').first().click();await page.waitForTimeout(300);const pv=await page.locator('#u-modal').innerText();assert(pv.includes(q2.no)&&pv.includes('UM-26/27-0001'));assert(/approved total/i.test(pv));if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/project.png'});
 assert.deepEqual(errors,[]);console.log('Quotation revise checks passed: reason, job protection, permanent line keys, versions, jobs go on, go back, several quotations per project.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
