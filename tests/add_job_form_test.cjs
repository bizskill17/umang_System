// Add Job (since 26/12/2026 without any link to a quotation): project, designer and one row for each item, typed by hand from Part Names,
// date and job number given by the system, Copy Row, parts and steps, edit, and the Job Order PDF.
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
  await a('projects','p2',{no:'26-27/3',seq:3,fy:'26-27',date:'2026-12-22',due:'2027-01-05',customer_id:'c1',firm_id:'f1',owner:'u2',controller:'u1',status:'In Progress',sheet_status:'Submitted'});
  await a('projects','p3',{no:'26-27/4',seq:4,fy:'26-27',date:'2026-12-22',due:'2027-01-05',customer_id:'c1',firm_id:'f1',owner:'u2',controller:'u1',status:'In Progress',sheet_status:'Draft'});
  await a(U.m('part-names'),'pn1',{name:'Frame',status:'Active'});await a(U.m('part-names'),'pn2',{name:'Flex Face',status:'Active'});
  await a('jobs','old',{no:'26/27 - 455',seq:455,fy:U.fy(U.today()),date:U.today(),project_id:'px',customer_id:'c1',status:'Canceled',items:[]});
 });
 const go=async(hash)=>{await page.evaluate(h=>location.hash=h,hash);await page.waitForTimeout(350);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),hash);};
 const save=async()=>{await page.locator('#u-pform button[type=submit]').last().click();await page.waitForTimeout(450);};
 const field=async(k,i,v)=>{const e=page.locator('[name="ji_'+k+'_'+i+'"]');if(await e.evaluate(x=>x.tagName)==='SELECT')await e.selectOption(v,{force:true});else await e.fill(v);await page.waitForTimeout(120);},val=(k,i)=>page.inputValue('[name="ji_'+k+'_'+i+'"]'),form=()=>page.innerText('#u-pform');
 const fill=async(i,o)=>{for(const k of['src','type','desc','width','height','loc','qty','uom'])if(o[k]!==undefined)await field(k,i,o[k]);};
 const last=()=>page.evaluate(()=>JSON.parse(JSON.stringify(U.rows('jobs').filter(x=>x.id!=='old').sort((a,b)=>b.seq-a.seq)[0])));
 // No design is approved: nothing waits for a job, neither in the view nor as a tile of Projects In Progress, although two quotations are approved.
 await go('projects.pending-jobs');assert((await page.innerText('#mod-live')).includes('Every approved design is in a job.'));
 await go('projects.in-progress');assert.equal(await page.evaluate(()=>[...document.querySelectorAll('#mod-live .ls-tile')].some(t=>t.dataset.id==='Pending Job Creation')),false);
 // The form asks for the project and its items; date and number come by themselves; nothing of a quotation. A project without a quotation is offered too, one whose sheet is not submitted is not.
 await go('projects.add-job');let body=await form();
 assert.equal(await page.locator('#up_date,#up_manual_no,#up_quotation_id,.jq-pencil').count(),0);assert(!/Quotation|Qtn|Job No|Set all to Production|Add Charge|Readymade: no parts/.test(body),body);
 assert.deepEqual(await page.evaluate(()=>[...document.querySelectorAll('#up_project_id option')].map(o=>o.value).filter(Boolean)),['p2','p1']);
 assert.equal(await page.locator('.ji-tr').count(),1);assert.equal(await page.evaluate(()=>getComputedStyle(document.querySelector('.ji-table .qi-del')).backgroundColor),'rgb(220, 38, 38)');
 assert.deepEqual(await page.evaluate(()=>[...document.querySelectorAll('.ji-table>thead th')].map(t=>t.textContent.replace('*','').trim())),['Particular','Item Type','Description','Width','Height','Location','Quantity','Unit','Area (Sq. Ft)','Action']);
 // What is missing is said, one thing at a time.
 const says=async t=>{await save();const m=await form();assert(m.includes(t),t+' | '+m.slice(-500));};
 await says('Choose a project');await page.selectOption('#up_project_id','p2',{force:true});await page.waitForTimeout(250);await says('Row 1: select a particular.');
 await fill(0,{src:'I:i1'});await says('Row 1 (3MM Clear Acrylic): choose Production or Readymade.');await fill(0,{type:'Readymade'});await says('enter a quantity above 0');await fill(0,{qty:'2'});await says('select a unit');
 await fill(0,{uom:'Nos',width:'23'});await says('enter both Width and Height, or none');await fill(0,{height:'2'});await says('with a Width and Height the unit is Foot, Inch, cm or Metre');await fill(0,{uom:'Foot',desc:'23cm x 2cm',loc:'Reception'});
 assert.equal((await page.innerText('#ji_area_0')).trim(),'92');
 // Copy Row gives the same item once more, to change what is different; Add Job (row) gives an empty one.
 await page.locator('[data-a="ji-copy"][data-id="0"]').click();await page.waitForTimeout(250);assert.deepEqual([await val('src',1),await val('type',1),await val('desc',1),await val('width',1),await val('height',1),await val('loc',1),await val('qty',1),await val('uom',1)],['I:i1','Readymade','23cm x 2cm','23','2','Reception','2','Foot']);
 await fill(1,{qty:'3',loc:'Gate'});await page.locator('[data-a="ji-add"]').click();await page.waitForTimeout(250);assert.equal(await page.locator('.ji-tr').count(),3);await fill(2,{src:'I:i2',type:'Production',qty:'2',uom:'Nos'});
 assert.equal((await page.locator('.pt-no').first().innerText()).trim(),'1');await says('tick at least one applicable step');await page.check('[name="ji_st_printing_2_0"]');
 if(SHOTS){await page.locator('#u-pform').screenshot({path:SHOTS+'/add-job.png'});await page.evaluate(()=>{const w=document.querySelector('.ji-table').closest('.mv-table-wrap');w.scrollLeft=w.scrollWidth;});await page.waitForTimeout(150);await page.locator('.ji-table').screenshot({path:SHOTS+'/add-job-actions.png'});}
 await save();const j=await last();assert((await page.locator('body').innerText()).includes('Job '+(await page.evaluate(()=>U.fy2(U.today())+' - 456'))+' added with 3 items.'),'number shown after saving');
 assert.equal(j.no,await page.evaluate(()=>U.fy2(U.today())+' - 456'));assert.equal(j.date,await page.evaluate(()=>U.today()));assert.equal(j.project_id,'p2');assert.equal('quotation_id' in j,false);assert.equal(j.owner,'u2');
 assert.deepEqual(j.items.map(i=>[i.item_id,i.type,i.qty,i.width,i.height,i.uom,i.description,i.location]),[['i1','Readymade',2,'23','2','Foot','23cm x 2cm','Reception'],['i1','Readymade',3,'23','2','Foot','23cm x 2cm','Gate'],['i2','Production',2,'','','Nos','','']]);
 // Each item has its own name, by which it is billed. Editing keeps it; another item in the row is a new item.
 const names=j.items.map(i=>i.src);assert(names.every(x=>/^J:[a-f0-9]{16}$/.test(x))&&new Set(names).size===3,names.join());
 await page.evaluate(id=>U.P.acts['j-edit'](id),j.id);await page.waitForTimeout(450);assert.equal(await page.locator('#u-pform #up_project_id').count(),0);assert.deepEqual([await val('desc',1),await val('qty',1)],['23cm x 2cm','3']);
 await fill(0,{qty:'4',width:'24'});await fill(1,{src:'I:i3'});assert.equal(await val('qty',1),'3','what was typed stays');await save();const e=await last();assert.deepEqual([e.items[0].src,e.items[0].qty,e.items[0].width,e.items[2].src],[names[0],4,'24',names[2]]);assert.equal(e.items[1].item_id,'i3');assert(e.items[1].src!==names[1]&&/^J:/.test(e.items[1].src));
 // The other project, with its own approved quotations, gets its job in the same way: nothing is filled from them and nothing limits it.
 await go('projects.add-job');await page.selectOption('#up_project_id','p1',{force:true});await page.waitForTimeout(250);assert.equal(await page.locator('.ji-tr').count(),1);assert.equal(await val('src',0),'');assert(!/UC-26\/27|Quotation/.test(await form()));
 await fill(0,{src:'I:i3',type:'Production',loc:'Reception',desc:'Roll-up, 3x6 ft',qty:'50',uom:'Nos'});assert(await page.locator('.pt-wrap').count()>0,'Production row shows parts and steps');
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
 await save();const j2=await last();assert.equal(j2.project_id,'p1');assert.deepEqual([j2.items[0].item_id,j2.items[0].description,j2.items[0].location],['i3','Roll-up, 3x6 ft','Reception']);
 assert.deepEqual(j2.items[0].parts.map(p=>[p.name,p.width,p.height,p.unit,p.qty,p.steps]),[['Frame','36','72','Inch',3,['Fabrication']],['Flex Face','34','70','Foot',6,['Printing']]]);

 // The Job Order PDF prints the parts under the grey job item line.
 const pdf=await page.evaluate(async(id)=>{let out;const keep=U.savePdf;U.savePdf=async(b,n)=>{out=[n,Array.from(b)];};await U.jobPdf(id);U.savePdf=keep;return out;},j2.id);
 assert.ok(pdf[0].startsWith('Job-Order-'));if(SHOTS)require('fs').writeFileSync(SHOTS+'/job-order.pdf',Buffer.from(pdf[1]));
 assert.deepEqual(errors,[]);console.log('Add Job checks passed: typed items, Copy Row, own names, edit, parts and steps, nothing of a quotation.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
