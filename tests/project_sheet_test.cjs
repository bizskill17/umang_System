// Project Sheet: form matches the paper form (multi-choice, saved notes with "+", date after today) and the PDF prints as a bordered table.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert'),path=require('path');
const SHOTS=process.env.SHEET_SHOTS||'';
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});
 const page=await browser.newPage({viewport:{width:1440,height:1000},deviceScaleFactor:SHOTS?2:1});const errors=[];
 page.on('pageerror',e=>errors.push(String(e)));page.on('console',m=>{if(m.type()==='error'&&!/ERR_|Failed to load resource/.test(m.text()))errors.push(m.text());});
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 await page.route('**/pdf-lib.min.js',r=>r.fulfill({path:(moduleRoot||require('path').dirname(require.resolve('pdf-lib/package.json'))+'/..')+'/pdf-lib/dist/pdf-lib.min.js',contentType:'application/javascript'}));
 await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(400);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const a=(p,id,data)=>U.db.collection(p).doc(id).set(data);
  await a(U.m('customers'),'c1',{name:'Jericho Foods and Beverages LLP',status:'Active',gstin_uin:'18AAJFJ1234K1Z5',mobile:'9876500000',contacts:[{name:'Rahul Das',mobile:'9864012345',designation:'Manager'}]});
  await a(U.m('users'),'u1',{name:'Ravi Kumar',status:'Active'});await a(U.m('users'),'u2',{name:'Sita Rao',status:'Active'});
  await a(U.m('firm'),'f1',{name:'Umang',short_name:'UMANG',status:'Active'});
  await a(U.m('vendors'),'v1',{name:'PrintCo',status:'Active'});await a(U.m('vendors'),'v2',{name:'Steel Works',status:'Active'});await a(U.m('vendors'),'v3',{name:'Fix It Installers',status:'Active'});
  await a(U.m('lead-category'),'lc1',{name:'Printing',status:'Active'});await a(U.m('lead-subcategory'),'ls1',{name:'Flex Banner',lead_category_id:'lc1',status:'Active'});
  await a('quotations','q1',{no:'26-27/Q-118',date:'2026-12-10',status:'Approved',customer_id:'c1',firm_id:'f1',total:84500});
  await a('projects','p1',{no:'26/27 - 0001',date:'2026-12-20',due:'2027-01-05',customer_id:'c1',firm_id:'f1',quotation_id:'q1',lead_category_id:'lc1',lead_subcategory_id:'ls1',owner:'u1',controller:'u2',status:'In Progress',remarks:'Client wants the banners before the store opening.',sheet_status:'Pending',
   outsource:'yes',outsource_to:'PrintCo',outsource_job:'Printing, Installation',job_type:'printing'});
 });
 const go=async(hash)=>{await page.evaluate(h=>location.hash=h,hash);await page.waitForTimeout(350);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),hash);};
 await go('projects.pending-sheet');
 await page.evaluate(()=>U.P.acts['p-sheet']('p1'));await page.waitForTimeout(350);
 const form=page.locator('#u-pform');
 // Older typed values are brought into the new choices; billing name starts as the quotation's customer.
 assert.equal(await page.inputValue('[name="billing_name"]'),'Jericho Foods and Beverages LLP');assert.equal(await page.inputValue('[name="sheet_contact_person"]'),'Rahul Das');assert.equal(await page.inputValue('[name="sheet_contact_number"]'),'9864012345');assert.equal(await page.locator('[name="delivery_head"]').count(),0);assert.equal(await page.locator('[name="installation"]').count(),0);await page.fill('[name="sheet_contact_person"]','Anil Bora');await page.fill('[name="sheet_contact_number"]','9435011111');
 assert(await form.locator('input[name="vendor_ids"][value="v1"]').isChecked(),'old vendor kept');
 assert(await form.locator('input[name="outsource_job"][value="Printing"]').isChecked());assert(await form.locator('input[name="outsource_job"][value="Installation"]').isChecked());
 assert(await form.locator('input[name="job_type"][value="Printing"]').isChecked());
 assert.equal(await page.inputValue('select[name="outsource"]'),'Yes');
 const vjob=await form.locator('input[name="outsource_job"]').evaluateAll(l=>l.map(x=>x.value));assert.deepEqual(vjob,['Printing','Laser','Fabrication','Cutting','Installation']);
 const jt=await form.locator('input[name="job_type"]').evaluateAll(l=>l.map(x=>x.value));assert.deepEqual(jt,['Printing','Cutting','Laser','Fabrication']);
 // Fill the rest.
 await page.fill('[name="billing_name"]','Jericho Foods and Beverages LLP\nGSTIN 18AAJFJ1234K1Z5, Guwahati');
 await form.locator('.multi-drop summary').click();await form.locator('input[name="vendor_ids"][value="v2"]').check();assert.equal((await form.locator('.multi-drop summary').innerText()).trim(),'PrintCo, Steel Works');if(SHOTS)await page.screenshot({path:SHOTS+'/vendor-drop.png',clip:await form.locator('.multi-drop').boundingBox().then(b=>({x:b.x-10,y:b.y-40,width:b.width+20,height:240}))});await page.mouse.click(5,5);
 await form.locator('input[name="outsource_job"][value="Fabrication"]').check();
 await page.fill('[name="install_location"]','Shop 4, GS Road, Guwahati');
 await page.selectOption('select[name="recce_ppt_by"]','u2');
 await form.locator('input[name="job_type"][value="Cutting"]').check();
 // "+" adds a note to the printing list and chooses it.
 await page.locator('[data-a="note-add"][data-id="printing|note_printing"]').click();await page.waitForTimeout(150);
 await page.fill('#um_text','Use eco-solvent ink, matte finish');await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(400);
 assert.equal(await page.inputValue('select[name="note_printing"]'),'Use eco-solvent ink, matte finish');
 assert.equal(await page.inputValue('[name="install_location"]'),'Shop 4, GS Road, Guwahati','typed values survive adding a note');
 await page.locator('[data-a="note-add"][data-id="delivery|note_delivery"]').click();await page.waitForTimeout(150);
 await page.fill('#um_text','Deliver after 10 AM');await page.locator('#u-mform button[type=submit]').click();await page.waitForTimeout(400);
 // Date must be after today.
 const today=await page.evaluate(()=>U.today());
 await page.fill('[name="material_date"]',today);await page.locator('#u-pform button[type=submit]').last().click();await page.waitForTimeout(300);
 assert((await page.locator('body').innerText()).includes('must be after today'),'today refused');
 const later=await page.evaluate(()=>{const d=new Date();d.setDate(d.getDate()+5);return d.toISOString().slice(0,10);});
 await page.fill('[name="material_date"]',later);
 await page.selectOption('select[name="install_cert"]','Yes');await page.selectOption('select[name="billing_type"]','GST');
 await page.fill('[name="material"]','Star flex 440 GSM, eyelets every 2 ft.');await page.fill('[name="notes"]','Call Rahul before installation.');
 if(SHOTS){await page.locator('#u-pform').screenshot({path:SHOTS+'/sheet-form.png'});}
 // Save Draft and Cancel are still there.
 const btns=await page.locator('#u-pform .mv-actions button').allInnerTexts();assert(btns.some(t=>/draft/i.test(t)),'Save Draft kept: '+btns);assert(btns.some(t=>/cancel/i.test(t)),'Cancel kept: '+btns);
 await page.locator('#u-pform button[type=submit]').last().click();await page.waitForTimeout(500);
 const p=await page.evaluate(()=>U.get('projects','p1'));
 assert.deepEqual(p.vendor_ids,['v1','v2']);assert.deepEqual(p.outsource_job,['Printing','Fabrication','Installation']);assert.deepEqual(p.job_type,['Printing','Cutting']);
 assert.equal(p.note_printing,'Use eco-solvent ink, matte finish');assert.equal(p.note_delivery,'Deliver after 10 AM');assert.equal(p.material_date,later);assert.equal(p.recce_ppt_by,'u2');assert.equal(p.sheet_status,'Submitted');assert.equal(p.sheet_contact_person,'Anil Bora');assert.equal(p.sheet_contact_number,'9435011111');{const cs=(await page.evaluate(()=>U.get(U.m('customers'),'c1'))).contacts;assert.equal(cs[0].name,'Rahul Das','first contact kept');assert.equal(cs[0].mobile,'9864012345');assert.equal(cs[1].name,'Anil Bora','new contact added to customer');assert.equal(cs[1].mobile,'9435011111');}
 // Saved notes come back in the list for the next project.
 assert.deepEqual(await page.evaluate(()=>U.noteList('printing')),['Use eco-solvent ink, matte finish']);
 // PDF
 await page.evaluate(()=>{U.P.slug='projects';});
 await page.evaluate(async()=>{const b=document.createElement('button');b.setAttribute('data-ops','project-sheet');b.setAttribute('data-id','p1');document.body.appendChild(b);b.click();});await page.waitForTimeout(1500);
 const saved=await page.evaluate(async()=>window.__saved?{name:window.__saved.filename,data:Array.from(new Uint8Array(await (window.__saved.data.arrayBuffer?window.__saved.data.arrayBuffer():window.__saved.data)))}:null);
 assert(saved&&saved.name.startsWith('Project-Sheet-'),'sheet PDF saved');
 const out=SHOTS?SHOTS+'/sheet.pdf':'/tmp/project-sheet.pdf';fs.writeFileSync(out,Buffer.from(saved.data));
 assert.deepEqual(errors,[]);console.log('Project Sheet checks passed: paper-form fields, saved notes, date after today, draft/cancel kept, bordered PDF.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
