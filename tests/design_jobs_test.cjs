// Approved designs and their jobs: every approval of the client is one line; lines of one project and one designer make one job, and no line is lost.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert/strict'),path=require('path');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});try{
 const page=await browser.newPage({viewport:{width:1470,height:860}}),errors=[];page.on('pageerror',e=>errors.push(String(e)));
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(500);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const D='2026-12-20',N='2027-01-30',a=(p,id,o)=>U.db.collection(p).doc(id).set(o),m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o));
  await m('firm','f1',{name:'Umang',short_name:'UC'});for(const [i,n] of [['u1','Ravi'],['u2','Neha'],['u3','Owner Person']])await m('users',i,{name:n});for(const [i,n] of [['c1','ABC Bank'],['c2','Sunrise Hotel'],['c3','City Mall'],['c4','Green Pharmacy']])await m('customers',i,{name:n});
  await m('vendors','v1',{name:'Studio X'});await m('uom','n1',{name:'Nos'});await m('part-names','i1',{name:'Glow Sign Board'});await m('part-names','i2',{name:'Design Charges',category:'Charge'});
  let n=0;const P=async(id,c,qty,o,q)=>{n++;await a('projects',id,Object.assign({no:'26-27/'+n,seq:n,fy:'26-27',date:D,due:N,customer_id:c,firm_id:'f1',owner:'u3',controller:'u3',status:'In Progress',sheet_status:'Submitted'},o));
   if(qty)await a('quotations','q'+id,Object.assign({no:'UC/'+n,seq:n,firm_id:'f1',customer_id:c,project_id:id,mode:'app',date:D,status:'Approved',approved_once:true,line_seq:1,items:[{lk:'0',item_id:'i1',make:'Readymade',qty:String(qty),uom:'Nos',width:'10',height:'3',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180}],total:1180},q));};
  const G=(id,o)=>a('designs',id,Object.assign({no:'DSN-26-27/'+id,seq:1,fy:'26-27',date:D,due:N,count:5,done:{completed:0,cancel:0,approved:0},designer:'u1',approval_required:true,status:'In Progress'},o));
  let t=0;const at=d=>d+'T04:'+String(++t).padStart(2,'0')+':00.000Z',W=(id,d,completed,o)=>a('design_updates',id,Object.assign({design_id:d,kind:'work',completed,cancel:0,by:'u1',remarks:'Batch '+id,createdAt:at('2026-12-21')},o)),A=(id,d,approved,o)=>a('design_updates',id,Object.assign({design_id:d,kind:'approval',approved,by:'u3',remarks:'',createdAt:at('2026-12-22')},o));
  await P('mall','c3',4);                                                     // no design at all: a row for its quotation, as before
  await P('hotel','c2',6);await G('h1',{project_id:'hotel',customer_id:'c2',count:3,done:{completed:3,cancel:0,approved:3},designer:'u2',status:'Completed'});await W('hw','h1',3);await A('ha','h1',3,{update_id:'hw',remarks:'Make the logo bigger'});
  await G('h2',{project_id:'hotel',customer_id:'c2',count:2,done:{completed:2,cancel:0,approved:2},status:'Completed'});await W('hw2','h2',2);await A('ha2','h2',2,{update_id:'hw2'});   // the same project, another designer
  await P('bank','c1',50);await G('b1',{project_id:'bank',customer_id:'c1',count:50,done:{completed:31,cancel:0,approved:0}});await W('w1','b1',10);await W('w2','b1',11);await W('w3','b1',10,{cancel:1});
  await P('late','c4',5);await a('jobs','jl',{no:'26/27 - 90',seq:90,fy:'26-27',date:D,project_id:'late',quotation_id:'qlate',customer_id:'c4',status:'In Progress',designer:'u2',items:[{lid:'L1',item_id:'i1',type:'Readymade',qty:5,uom:'Nos',src:'qlate:0',steps:[],parts:[]}]});  // its job was made before the design was approved
  await G('l1',{project_id:'late',customer_id:'c4',count:1,done:{completed:1,cancel:0,approved:1},status:'Completed'});await W('lw','l1',1);await A('la','l1',1,{update_id:'lw'});
  await a('leads','ld',{lead_no:'L-1',seq:1,date:D,customer_id:'c4',status:'Completed',assigned_to:'u3'});await P('lead','c4',2,{lead_id:'ld'});await G('v1',{lead_id:'ld',customer_id:'c4',count:1,done:{completed:1,cancel:0,approved:1},designer:'',vendor_id:'v1',status:'Completed'});await W('vw','v1',1);await A('va','v1',1,{update_id:'vw'}); // given on the lead, made by a vendor
  // approved, but no job is possible yet or any more: no sheet, no quotation, only charges, completed project, canceled design
  await P('nosheet','c1',3,{sheet_status:'Pending'});await P('noquote','c1',0);await P('charge','c1',1,{},{items:[{lk:'0',item_id:'i2',kind:'charge',qty:'1',uom:'Nos',rate:'500',base:500,gst:90,amount:590}]});await P('done','c1',3,{status:'Completed'});await P('cancel','c1',3);
  for(const p of ['nosheet','noquote','charge','done','cancel']){await G('x'+p,{project_id:p,customer_id:'c1',count:1,done:{completed:1,cancel:0,approved:1},status:p==='cancel'?'Canceled':'Completed'});await W('xw'+p,'x'+p,1);await A('xa'+p,'x'+p,1,{update_id:'xw'+p});}
  // saved before approval was needed for all: no tick, marked Completed, never approved
  await G('old',{project_id:'mall',customer_id:'c3',count:2,done:{completed:2,cancel:0,approved:0},approval_required:false,status:'Completed'});await W('ow','old',2);
 });await page.waitForTimeout(700);
 const wait=ms=>page.waitForTimeout(ms||350),shot=async n=>{if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/dj-'+n+'.png'});};
 const go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await wait(500);};
 const rows=()=>page.evaluate(()=>{const t=document.querySelector('#mod-live table'),h=[...t.tHead.rows[0].cells].map(c=>c.textContent.trim());return[...t.tBodies[0].rows].filter(r=>r.cells.length>1).map(r=>Object.fromEntries([...r.cells].map((c,i)=>[h[i],c.innerText.replace(/\s+/g,' ').trim()]).concat([['btn',[...r.querySelectorAll('.act [data-a]')].map(b=>b.textContent.trim()+'>'+b.dataset.id)],['tick',(x=>x?(x.checked?'on':x.disabled?'off':'free'):'')(r.querySelector('.dj-t'))]])));});
 const bar=()=>page.innerText('#dj-bar').then(t=>t.replace(/\s+/g,' ').trim()),count=()=>page.innerText('#mod-live .mv-count');
 const form=async o=>{await page.evaluate(o=>{const f=document.querySelector('#u-mform');for(const k in o){const e=f.elements[k];e.value=o[k];e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));}f.requestSubmit();},o);await wait(500);};
 const menu=k=>page.evaluate(k=>{const a=document.querySelector('.nav-item[href="#'+k+'"]');return a?[a.getAttribute('data-title'),(a.querySelector('.nav-count')||{}).textContent]:null;},k);
 let r;

 // ---- Client approval: every design needs it, and every batch waits as its own row
 await go('design.client-approval');r=await rows();
 assert.deepEqual(r.map(x=>[x['Project No.'],x.Completed,x['Waiting approval']]),[['26-27/1','2','2'],['26-27/3','10','10'],['26-27/3','11','11'],['26-27/3','10','10']],'the old design without the tick waits too, and so does a batch with a canceled design');
 const approve=async(d,q)=>{await page.click('[data-a="design-approve"][data-id="'+d+'"]');await wait();assert((await page.innerText('#u-modal')).includes('Waiting for approval'));await form({qty:String(q),by:'u3'});};
 await page.click('[data-a="design-approve"][data-id="b1|w2"]');await wait();await form({qty:'12',by:'u3'});assert((await page.innerText('#u-modal')).includes('You can approve at most 11.'),'not more than this batch');await page.evaluate(()=>U.closeModal());await wait();
 await approve('b1|w1',10);await approve('b1|w2',8);await approve('b1|w2',3);
 let ups=await page.evaluate(()=>U.by('design_updates','design_id','b1').filter(u=>u.kind==='approval').map(u=>[u.approved,u.update_id]));assert.deepEqual(ups,[[10,'w1'],[8,'w2'],[3,'w2']]);
 assert.deepEqual(await page.evaluate(()=>[U.get('designs','b1').done.approved,U.designStatus(U.get('designs','b1')),U.designStatus(U.get('designs','old'))]),[21,'In Progress','Pending Approval']);
 r=await rows();assert.deepEqual(r.map(x=>[x['Project No.'],x['Waiting approval']]),[['26-27/1','2'],['26-27/3','10']],'the third batch still waits');
 // from the design as a whole the oldest batches are filled first, each with its own entry
 await page.evaluate(()=>U.P.acts['design-approve']('b1'));await wait();await form({qty:'10',by:'u3',remarks:'All fine'});ups=await page.evaluate(()=>U.by('design_updates','design_id','b1').filter(u=>u.kind==='approval').map(u=>[u.approved,u.update_id,u.remarks]));assert.deepEqual(ups[3],[10,'w3','All fine']);

 // ---- The new view
 await go('design.pending-jobs');await shot('view');r=await rows();
 assert.deepEqual(Object.keys(r[0]).slice(1,12),['Project No','Customer Name','Item Name','Job Quantity','Unit','Designs Approved','Approved On','Designer','Remarks','Design No','Action']);
 const see=r=>r.map(x=>[x['Project No'],x['Customer Name'],x['Designs Approved'],x.Designer,x.Remarks]);
 assert.deepEqual(see(r),[['26-27/5','Green Pharmacy','1','Studio X','Batch vw'],['26-27/4','Green Pharmacy','1','Ravi','Batch lw'],['26-27/3','ABC Bank','10','Ravi','Batch w1'],['26-27/3','ABC Bank','8','Ravi','Batch w2'],['26-27/3','ABC Bank','3','Ravi','Batch w2'],['26-27/3','ABC Bank','10','Ravi','Batch w3 Client: All fine'],['26-27/2','Sunrise Hotel','2','Ravi','Batch hw2'],['26-27/2','Sunrise Hotel','3','Neha','Batch hw Client: Make the logo bigger']],'one row for each approval; nothing of a project that can have no job');
 assert.equal(await count(),'8 approved lines, 38 designs');assert.deepEqual(await menu('design.pending-jobs'),['Approved Designs Pending Job Creation','8']);
 assert(/^[0-3]\d\/12\/2026 \d\d:\d\d$/.test(r[2]['Approved On']),r[2]['Approved On']);
 assert.deepEqual(r.map(x=>x.btn.map(b=>b.split('>')[0]).join(',')),['Add Job','Add to Job','Add Job','Add Job','Add Job','Add Job','Add Job','Add Job'],'Add to Job only where a job is there already');
 // ticks: one project and one designer
 const tick=async i=>{await page.locator('#mod-live tbody .dj-t').nth(i).click();await wait(80);};
 assert((await bar()).startsWith('Tick approved designs of one project and one designer'));assert.equal(await page.locator('.dj-all').count(),0,'no tick for all in a mixed list');
 await tick(2);await tick(3);await tick(5);await shot('ticked');r=await rows();assert.deepEqual(r.map(x=>x.tick),['off','off','on','on','free','on','off','off']);assert.equal(await bar(),'3 lines ticked · Project 26-27/3, ABC Bank · 28 designs Add Job');
 await tick(3);assert((await bar()).startsWith('2 lines ticked · Project 26-27/3, ABC Bank · 20 designs'));await page.evaluate(()=>U.render());assert.deepEqual((await rows()).map(x=>x.tick),['off','off','on','free','free','on','off','off'],'the ticks stay when the list is drawn again');
 // one tick for all when the list holds one project and one designer
 await page.evaluate(()=>{U.P.st['design.pending-jobs']={xp:'bank'};U.paint();});assert.equal((await rows()).length,4);await page.click('.dj-all');await wait(80);assert((await bar()).startsWith('4 lines ticked · Project 26-27/3, ABC Bank · 31 designs'));await page.click('.dj-all');await wait(80);assert((await bar()).startsWith('Tick approved designs'));await page.evaluate(()=>{U.P.st['design.pending-jobs']={};U.paint();});
 // Excel holds the list without the tick column
 const xls=await page.evaluate(async()=>{let got;const was=U.saveBlob;U.saveBlob=async b=>{got=new TextDecoder().decode(new Uint8Array(await b.arrayBuffer()));};document.querySelector('#mod-live [data-ops="excel"]').click();await new Promise(r=>setTimeout(r,300));U.saveBlob=was;return got;});assert(xls.includes('Designs Approved')&&xls.includes('Batch w3')&&!xls.includes('Select'),'Excel');

 // ---- One job for three lines
 await tick(2);await tick(3);await tick(5);await page.click('#dj-bar [data-a="dj-add"]');await wait(600);assert.equal(await page.evaluate(()=>location.hash),'#design.add-job');await shot('form');
 let t=(await page.innerText('#u-pform')).replace(/\s+/g,' ');assert(t.includes('26-27/3 · ABC Bank')&&t.includes('UC/3'),t.slice(0,300));assert.equal(await page.locator('#u-pform [name="designer"]').count(),0,'the designer can not be changed');assert(t.includes('Designer Ravi From the approved design.'),t.slice(0,400));
 assert.deepEqual(await page.evaluate(()=>[...document.querySelectorAll('#u-pform .dj-f')].map(c=>[c.dataset.id===undefined?'':c.closest('tr').cells[2].innerText,c.checked,c.disabled])),[['10',true,false],['8',true,false],['3',false,false],['10',true,false]]);
 const fill=async q=>{await page.fill('[name="ji_qty_0"]',String(q));},save=async()=>{await page.evaluate(()=>document.querySelector('#u-pform').requestSubmit());await wait(700);};
 await fill(28);await save();assert.equal(await page.evaluate(()=>location.hash),'#design.pending-jobs','back to the list for the next ones');assert((await page.innerText('#mod-live')).includes('added with 1 item'));
 const job=()=>page.evaluate(()=>U.rows('jobs').filter(j=>j.project_id==='bank'&&j.status!=='Canceled').map(j=>[j.designer,(j.design_lines||[]).map(id=>U.get('design_updates',id).approved),j.items[0].qty]));
 assert.deepEqual(await job(),[['u1',[10,8,10],28]]);r=await rows();assert.deepEqual(see(r).filter(x=>x[1]==='ABC Bank'),[['26-27/3','ABC Bank','3','Ravi','Batch w2']],'only the ticked lines are gone');assert.equal((await menu('design.pending-jobs'))[1],'5');
 assert.deepEqual(r.find(x=>x['Customer Name']==='ABC Bank').btn.map(b=>b.split('>')[0]),['Add Job','Add to Job'],'the project has a job now, and items are left');
 // the design and the job name each other
 const jno=await page.evaluate(()=>U.rows('jobs').find(j=>j.project_id==='bank').no);await page.evaluate(()=>U.P.acts['design-history']('b1'));await wait();t=await page.evaluate(()=>[...document.querySelectorAll('#u-modal tbody tr')].map(r=>[r.cells[4].innerText,r.cells[5].innerText]).filter(x=>x[0]));assert.deepEqual(t,[['10',jno],['8',jno],['3',''],['10',jno]]);await page.evaluate(()=>U.closeModal());
 await page.evaluate(()=>U.P.acts['j-view'](U.rows('jobs').find(j=>j.project_id==='bank').id));await wait();t=(await page.innerText('#u-modal')).replace(/\s+/g,' ');assert(/approved designs/i.test(t)&&t.includes('Batch w1'),t.slice(0,600));await shot('job');await page.evaluate(()=>U.closeModal());
 await go('design.worked');r=await rows();assert.deepEqual(r.filter(x=>x['Job No.']&&x['Job No.']!=='—').map(x=>[x.Approved,x['Job No.']]).sort(),[['10',jno],['10',jno],['8',jno]]);

 // ---- Pending Job Creation: the same lines for the project, and nothing else. The tile of Projects In Progress also keeps projects 1 and 10: they have no approved design, but a ready-made item that needs a job
 await go('projects.pending-jobs');await shot('projects');r=await rows();
 assert.deepEqual(r.map(x=>[x['Project No'],x['Designs Approved'].replace('—',''),x['Qtn No'],x.tick]),[['26-27/5','1','UC/5','free'],['26-27/4','1','—','free'],['26-27/3','3','UC/3','free'],['26-27/2','2','UC/2','free'],['26-27/2','3','UC/2','free']]);assert.equal((await menu('projects.pending-jobs'))[1],'5');
 assert.equal(r[1]['Left for Job'],'Nothing left');
 // Add to Job is not under Projects, neither in a row nor over the list; the designers keep it (see above and below)
 assert.deepEqual(r.map(x=>x.btn.map(b=>b.split('>')[0]).join(',')),['Add Job','','Add Job','Add Job','Add Job']);await page.click('#mod-live .dj-t[data-id="la"]');await wait(80);assert(!(await bar()).includes('Add to Job'));await page.click('#mod-live .dj-t[data-id="la"]');await wait(80);
 // Left for Job shows three items and a down arrow; the arrow opens the rest of its own row, also while the list is drawn again; Excel holds every item
 {const one=await page.evaluate(async()=>{const q=U.get('quotations','qbank'),i=q.items;await U.upd('quotations','qbank',{items:[50,7,8,9,5].map((n,k)=>Object.assign({},i[0],{lk:String(k),qty:String(n)}))});return i;});await wait();
  const left=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live tbody tr')].map(r=>{const c=r.cells[[...document.querySelectorAll('#mod-live thead th')].findIndex(h=>h.textContent.trim()==='Left for Job')],b=c.querySelector('.lfj-b');return[r.querySelector('[data-a="p-view"]').textContent,c.innerText.split('\n').map(x=>x.trim()).filter(Boolean).length,b?b.getAttribute('aria-expanded'):''];}));
  const shut=[['26-27/5',1,''],['26-27/4',1,''],['26-27/3',3,'false'],['26-27/2',1,''],['26-27/2',1,'']],open=shut.map(x=>x[0]==='26-27/3'?[x[0],5,'true']:x);
  assert.deepEqual(await left(),shut);await page.click('#mod-live .lfj-b');await wait(80);assert.deepEqual(await left(),open);await page.evaluate(()=>U.render());await wait();assert.deepEqual(await left(),open,'still open');await shot('left-open');await page.click('#mod-live .lfj-b');await wait(80);assert.deepEqual(await left(),shut);
  const xl=await page.evaluate(async()=>{const x=U.xlsx,s=U.saveBlob;let got;U.xlsx=r=>{got=r;return x(r);};U.saveBlob=async()=>{};document.querySelector('#mod-live [data-ops="excel"]:not([hidden])').click();await new Promise(r=>setTimeout(r,400));U.xlsx=x;U.saveBlob=s;return got;});
  assert.equal(xl.find(r=>r.includes('26-27/3'))[xl[0].indexOf('Left for Job')],'Glow Sign Board: 22 of 50, Glow Sign Board: 7, Glow Sign Board: 8, Glow Sign Board: 9, Glow Sign Board: 5');await page.evaluate(i=>U.upd('quotations','qbank',{items:i}),one);await wait();}
 await go('projects.in-progress');await page.evaluate(()=>[...document.querySelectorAll('#mod-live .ls-tile')].find(t=>t.dataset.id==='Pending Job Creation').click());await wait();await shot('tile');const r2=await rows();assert.deepEqual(r2.map(x=>[x['Project No'],x['Designs Approved'],x['Left for Job']]),[['26-27/10','—','Glow Sign Board: 3'],...r.map(x=>[x['Project No'],x['Designs Approved'],x['Left for Job']]),['26-27/1','—','Glow Sign Board: 4']]);assert.equal(await count(),'7 rows in 6 projects');assert.equal(await page.evaluate(()=>document.querySelector('#mod-live .ls-tile[aria-pressed="true"] b').textContent),'6');
 // from here the form belongs to Projects, and the list comes back afterwards
 await page.locator('#mod-live tbody tr').nth(3).locator('[data-a="dj-add"]').click();await wait(600);assert.equal(await page.evaluate(()=>location.hash),'#projects.add-job');assert.deepEqual(await page.evaluate(()=>[...document.querySelectorAll('#u-pform .dj-f')].map(c=>c.checked)),[true]);
 // unticked, the designer is chosen by hand again
 await page.click('#u-pform .dj-f');await wait();assert.equal(await page.locator('#u-pform [name="designer"]').count(),1);await page.click('#u-pform .dj-f');await wait();assert.equal(await page.locator('#u-pform [name="designer"]').count(),0);await fill(3);await save();assert.equal(await page.evaluate(()=>location.hash),'#projects.in-progress');assert.deepEqual((await job()).sort(),[['u1',[10,8,10],28],['u1',[3],3]]);

 // ---- A design approved after its job was made is added to that job
 await go('design.pending-jobs');await page.click('[data-a="dj-link"][data-id="la"]');await wait();await shot('link');t=(await page.innerText('#u-modal')).replace(/\s+/g,' ');assert(t.includes('26/27 - 90 · Glow Sign Board')||t.includes('26/27 - 90'),t);await form({job:'jl'});
 assert.deepEqual(await page.evaluate(()=>{const j=U.get('jobs','jl');return[j.design_lines,j.designer,j.items[0].qty];}),[['la'],'u1',5],'the job keeps its items and takes the designer of the design');assert(!see(await rows()).some(x=>x[0]==='26-27/4'));
 // a design of the lead, made by a vendor
 await page.click('[data-a="dj-add"][data-id="va"]');await wait(600);t=(await page.innerText('#u-pform')).replace(/\s+/g,' ');assert(t.includes('Designer Studio X'),t.slice(0,300));await fill(2);await save();assert.deepEqual(await page.evaluate(()=>U.rows('jobs').filter(j=>j.project_id==='lead').map(j=>[j.designer,j.design_lines,U.jobDesigner(j)])),[['',['va'],'Studio X']]);

 // ---- Edit Job: a line can be taken out; a canceled job gives its lines back
 const id=await page.evaluate(()=>U.rows('jobs').find(j=>j.project_id==='bank'&&j.items[0].qty===28).id);await page.evaluate(id=>U.P.acts['j-edit'](id),id);await wait(600);assert.equal(await page.locator('#u-pform [name="designer"]').count(),0,'not even in Edit Job');assert.deepEqual(await page.evaluate(()=>[...document.querySelectorAll('#u-pform .dj-f')].map(c=>c.checked)),[true,true,true]);
 await page.locator('#u-pform .dj-f').nth(1).click();await wait();await save();assert.deepEqual((await job()).find(j=>j[2]===28),['u1',[10,10],28]);await go('design.pending-jobs');assert.deepEqual(see(await rows()).filter(x=>x[1]==='ABC Bank').map(x=>x[2]),['8']);
 await page.evaluate(id=>U.upd('jobs',id,{status:'Canceled'}),id);await wait();assert.deepEqual(see(await rows()).filter(x=>x[1]==='ABC Bank').map(x=>x[2]),['10','8','10'],'the lines of a canceled job are back');
 // a line someone else has just used is not saved twice
 await page.click('[data-a="dj-add"][data-id="'+await page.evaluate(()=>U.PJ.waitLines().find(x=>x.p.id==='bank').id)+'"]');await wait(600);await page.evaluate(async()=>{const x=U.PJ.waitLines().find(x=>x.p.id==='bank');await U.add('jobs',{no:'other',project_id:'bank',status:'Pending',design_lines:[x.id],items:[]});});await wait(500);await fill(1);await save();t=(await page.innerText('#u-pform')).replace(/\s+/g,' ');assert(t.includes('were just put in another job')&&t.includes('Tick the approved designs for this job.'),t.slice(-600));

 // ---- A project is not completed while an approved design has no job
 await page.evaluate(()=>U.P.acts['p-complete']('hotel'));await wait();assert((await page.innerText('#u-modal')).includes('5 approved designs have no job yet'));await page.evaluate(()=>U.closeModal());

 // ---- Designs kept in rows (their form and view: design_lines_test): every approved row is a line of its own; a row sent back for revision leaves it
 await page.evaluate(async()=>{await U.db.collection(U.m('part-names')).doc('i1').set({name:'Glow Sign Board',status:'Active'});});await go('design.add');assert.equal(await page.locator('#up_approval_required').count(),0);assert.deepEqual(await page.evaluate(()=>{const s=document.createElement('select');UmangLazy['design-items'](s);return[...s.options].map(o=>o.textContent);}),['Choose item','Glow Sign Board'],'only names of the Part Names master');
 const lined=()=>page.evaluate(()=>U.PJ.waitLines().filter(x=>x.d.no==='DSN-R').map(x=>[x.id.split(':')[2],U.nm('items',x.row.item_id),x.row.qty])),step=(w,ks)=>page.evaluate(([w,ks])=>U.DL.step(U.rows('designs').find(d=>d.no==='DSN-R'),w,ks,{by:'u2',remarks:'x'}),[w,ks]);
 await page.evaluate(async()=>{for(const [k,n] of [['i7','Flex Banner'],['i1','Glow Sign Board']])await U.db.collection(U.m('part-names')).doc(k).set({name:n,status:'Active'});const r=(i,q)=>({item_id:i,width:10,height:3,uom:'Foot',qty:q});await U.add('designs',Object.assign({no:'DSN-R',date:'2026-12-24',due:'2027-01-20',project_id:'mall',customer_id:U.get('projects','mall').customer_id,designer:'u2',approval_required:true},U.DL.body([r('i1',2),r('i7',5),r('i1',1)])));});await wait();
 await step('completed',['1','2','3']);await wait();assert.deepEqual(await lined(),[]);await step('approved',['1','2']);await wait();await step('approved',['3']);await wait();assert.deepEqual(await lined(),[['1','Glow Sign Board',2],['2','Flex Banner',5],['3','Glow Sign Board',1]]);
 await go('design.pending-jobs');r=await rows();assert.deepEqual(r.filter(x=>x['Item Name'].includes('Flex')).map(x=>x['Quantity']),['5']);await shot('rows');
 await step('revised',['3']);await wait();await step('revised',['1']);await wait();assert.deepEqual(await lined(),[['2','Flex Banner',5]]);await step('canceled',['2']);await wait();assert.deepEqual(await lined(),[]);
 assert.deepEqual(errors,[]);console.log('PASS design jobs');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
