// Projects In Progress: every open project is there from the day it is created, and the tiles on top count what is still open.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert/strict'),path=require('path');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});try{
 const page=await browser.newPage({viewport:{width:1366,height:768}}),errors=[];page.on('pageerror',e=>errors.push(String(e)));
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});await page.addInitScript(()=>{try{localStorage.setItem('pgr:#projects.in-progress','50');}catch(e){}});await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(500);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 await page.evaluate(async()=>{const D='2026-12-20',N='2027-01-30',a=(p,id,o)=>U.db.collection(p).doc(id).set(o),m=(k,id,o)=>a(U.m(k),id,Object.assign({status:'Active'},o));
  await m('firm','f1',{name:'Umang',short_name:'UC'});await m('users','u1',{name:'Ravi'});await m('customers','c1',{name:'ABC Ltd'});await m('customers','c2',{name:'Zebra Foods'});await m('uom','n1',{name:'Nos'});await m('items','i1',{name:'Glow Sign Board'});await m('items','i2',{name:'Transport',category:'Charge'});await m('items','i3',{name:'Standee'});await m('machines','mc',{name:'Machine 1',category:'Printing'});
  const S=['Printing','Laser','Fabrication','Cutting'];let n=0;
  // one project with its approved quotation; items: list of the steps of each job item
  const P=async(id,o,q)=>{n++;await a('projects',id,Object.assign({no:id.toUpperCase(),seq:n,fy:'26-27',date:D,due:N,customer_id:'c1',firm_id:'f1',owner:'u1',controller:'u1',status:'In Progress',sheet_status:'Submitted'},o));if(q!==null)await a('quotations','q'+id,Object.assign({no:'UM-'+id,seq:n,firm_id:'f1',customer_id:'c1',project_id:id,mode:'app',date:D,status:'Approved',approved_once:true,line_seq:1,items:[{lk:'0',item_id:'i1',type:'Production',qty:'10',uom:'Nos',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180}],total:1180},q));};
  const J=(id,p,steps,o)=>a('jobs','j'+id,Object.assign({no:'J-'+id,seq:n,fy:'26-27',date:D,target:N,project_id:p,quotation_id:'q'+p,customer_id:'c1',status:'In Progress',items:[{lid:'L1',item_id:'i1',type:'Production',qty:10,uom:'Nos',src:'q'+p+':0',steps:steps}]},o));
  let g=0;const G=(id,stage,done,o)=>a('job_assign','g'+(++g),Object.assign({job_id:'j'+id,lid:'L1',stage:stage,qty:10,date:D,target:N,completed:done,closed:done>=10,log:[],machine_id:'mc'},o));
  const QC=(id,passed)=>a('qc','c'+id,{job_id:'j'+id,lid:'L1',passed:passed,hold:0,date:D,by:'u1',createdAt:D}),X=(id,p,qty,o)=>a('dispatches','d'+id,Object.assign({no:'DC-'+id,seq:n,date:D,project_id:p,customer_id:'c1',items:[{job_id:'j'+id,lid:'L1',qty:qty}]},o));
  const F=(p,status)=>a('proformas','f'+p,{type:'Bill',no:'PI-'+p,seq:n,date:D,project_id:p,customer_id:'c1',firm_id:'f1',lines:[{src:'q'+p+':0',base:1000,qty:10}],subtotal:1000,gst:180,total:1180,status:status});
  await P('nosheet',{sheet_status:'Pending'});await P('draft',{sheet_status:'Draft'});await P('noquote',{},null);await P('newborn',{sheet_status:'Pending'},null);await P('nojob');
  await P('half');await a('jobs','jhalf',{no:'J-half',project_id:'half',quotation_id:'qhalf',date:D,target:N,fy:'26-27',seq:1,customer_id:'c1',status:'In Progress',items:[{lid:'L1',item_id:'i1',type:'Production',qty:4,uom:'Nos',src:'qhalf:0',steps:S}]});
  await P('newjob');await J('newjob','newjob',S);                                                   // nobody assigned yet: the next step only
  await P('printing',{customer_id:'c2'});await J('printing','printing',S);await G('printing','Printing',4);
  await P('two');await J('two','two',S);await G('two','Printing',4);await G('two','Fabrication',0);  // two steps given at once
  await P('laser');await J('laser','laser',S);await G('laser','Printing',10);                       // printing over, laser not given yet
  await P('cutting');await J('cutting','cutting',S);for(const x of S.slice(0,3))await G('cutting',x,10);await G('cutting','Cutting',5);
  await P('assembly');await J('assembly','assembly',[],{items:[{lid:'L1',item_id:'i1',type:'Production',qty:10,uom:'Nos',src:'qassembly:0',steps:[],parts:[{lid:'L1-1',name:'Box',per:1,qty:10,steps:['Cutting']},{lid:'L1-2',name:'Letter',per:1,qty:10,steps:['Cutting']}]}]});for(const l of['L1-1','L1-2'])await G('assembly','Cutting',10,{lid:l});
  const made=async id=>{await J(id,id,['Printing']);await G(id,'Printing',10);};
  await P('check');await made('check');
  await P('mixed');await J('mixed','mixed',['Printing'],{items:[{lid:'L1',item_id:'i1',type:'Production',qty:5,uom:'Nos',src:'qmixed:0',steps:['Printing']},{lid:'L2',item_id:'i1',type:'Production',qty:5,uom:'Nos',src:'qmixed:0',steps:['Printing']}]});await G('mixed','Printing',5,{qty:5,closed:true}); // one item made, the other still in printing
  await P('deliver');await made('deliver');await QC('deliver',10);
  await P('partly');await made('partly');await QC('partly',10);await X('partly','partly',4);
  await P('install');await made('install');await QC('install',10);await X('install','install',10,{installation:true});await F('install','Posted');
  await P('bill');await made('bill');await QC('bill',10);await X('bill','bill',10);
  await P('tally');await made('tally');await QC('tally',10);await X('tally','tally',10);await F('tally','Pending Tally');
  await P('ready');await made('ready');await QC('ready',10);await X('ready','ready',10);await F('ready','Posted');
  await P('charge',{},{items:[{lk:'0',item_id:'i2',kind:'charge',qty:'1',uom:'Nos',rate:'500',gst_pct:'18',base:500,gst:90,amount:590}]});
  await P('recce');await J('recce','recce',['Printing']);await G('recce','Printing',0);await a('recce','r1',{no:'REC-1',project_id:'recce',date:D,target:N,customer_id:'c1',units:5,done:{completed:4},assigned_to:'u1',status:'In Progress'});
  await a('leads','l1',{lead_no:'L-1',seq:1,date:D,customer_id:'c1',status:'Completed',assigned_to:'u1'});await P('leadrecce',{lead_id:'l1'});await a('recce','r2',{no:'REC-2',lead_id:'l1',date:D,target:N,customer_id:'c1',units:5,done:{},assigned_to:'u1',status:'In Progress'});await a('recce','r3',{no:'REC-3',project_id:'nojob',date:D,target:N,customer_id:'c1',units:5,done:{completed:5},assigned_to:'u1',status:'In Progress'});
  // through a lead: its designer counts for the project, also when that design is over; a design that was canceled does not
  await a('leads','l2',{lead_no:'L-2',seq:2,date:D,customer_id:'c1',status:'Completed',assigned_to:'u1'});await P('leaddesign',{lead_id:'l2'});await a('designs','d3',{no:'DSN-3',lead_id:'l2',date:D,due:N,customer_id:'c1',count:2,done:{completed:1},designer:'u1',status:'In Progress'});
  await a('leads','l3',{lead_no:'L-3',seq:3,date:D,customer_id:'c1',status:'Completed',assigned_to:'u1'});await P('leaddone',{lead_id:'l3'});await a('designs','d4',{no:'DSN-4',lead_id:'l3',date:D,due:N,customer_id:'c1',count:2,done:{completed:2,approved:2},designer:'u1',status:'Completed'});await a('design_updates','u4',{design_id:'d4',kind:'approval',approved:2,by:'u1',createdAt:'2026-12-20T05:00:00.000Z'});
  await P('oldcancel');await a('designs','d5',{no:'DSN-5',project_id:'oldcancel',date:D,due:N,customer_id:'c1',count:2,done:{cancel:2},designer:'u1',status:'In Progress'});
  await P('design');await a('designs','d1',{no:'DSN-1',project_id:'design',date:D,due:N,customer_id:'c1',count:2,done:{completed:1},designer:'u1',status:'In Progress'});
  await P('approve');await a('designs','d2',{no:'DSN-2',project_id:'approve',date:D,due:N,customer_id:'c1',count:2,done:{completed:2},designer:'u1',approval_required:true,status:'In Progress'});
  // a quotation has nothing to do with a job (owner, 26/12/2026): ready-made items that stand only in a quotation are not asked for, and one with only charges does not hide an approved design
  const board={lk:'0',item_id:'i1',make:'Production',qty:'10',uom:'Nos',rate:'100',gst_pct:'18',base:1000,gst:180,amount:1180},stand={lk:'1',item_id:'i3',make:'Readymade',qty:'4',uom:'Nos',rate:'100',gst_pct:'18',base:400,gst:72,amount:472};
  await P('standee',{},{items:[stand]});await P('standmix',{},{items:[board,stand]});await a('designs','d6',{no:'DSN-6',project_id:'standmix',date:D,due:N,customer_id:'c1',count:2,done:{completed:1},designer:'u1',status:'In Progress'});
  await P('chargedesign',{},{items:[{lk:'0',item_id:'i2',kind:'charge',qty:'1',uom:'Nos',rate:'500',gst_pct:'18',base:500,gst:90,amount:590}]});await a('designs','d7',{no:'DSN-7',project_id:'chargedesign',date:D,due:N,customer_id:'c1',count:1,done:{completed:1,approved:1},designer:'u1',status:'Completed'});await a('design_updates','u7',{design_id:'d7',kind:'approval',approved:1,by:'u1',createdAt:'2026-12-20T05:00:00.000Z'});
  // no quotation at all, but its design is approved: the job can be made
  await P('noqdesign',{},null);await a('designs','d8',{no:'DSN-8',project_id:'noqdesign',date:D,due:N,customer_id:'c1',count:1,done:{completed:1,approved:1},designer:'u1',status:'Completed'});await a('design_updates','u8',{design_id:'d8',kind:'approval',approved:1,by:'u1',createdAt:'2026-12-20T05:00:00.000Z'});
  // its only design needs no job any more (approved, then sent back to nothing) and there is no job: it still stands somewhere
  await P('nothing');await a('designs','d9',{no:'DSN-9x',project_id:'nothing',date:D,due:N,customer_id:'c1',count:1,done:{completed:1,approved:1},designer:'u1',status:'Completed'});
  await P('done',{status:'Completed',completion:{date:D,by:'u1'}});await P('gone',{status:'Canceled'});
 });await page.waitForTimeout(700);
 const J='Pending Job Creation',WANT={nosheet:['Pending Sheet','Assign Designer'],draft:['Pending Sheet','Assign Designer'],noquote:['Pending Quotation','Assign Designer'],newborn:['Pending Sheet','Pending Quotation','Assign Designer'],nojob:['Assign Designer'],half:['In Printing'],newjob:['In Printing'],printing:['In Printing'],two:['In Printing','In Fabrication'],laser:['In Laser'],cutting:['In Cutting','In Quality Check'],assembly:['In Assembly'],check:['In Quality Check'],mixed:['In Printing','In Quality Check'],deliver:['In Delivery'],partly:['In Delivery','Pending Billing'],install:['In Installation'],bill:['Pending Billing'],tally:['Pending Billing'],ready:['Pending Completion'],charge:['Pending Billing'],recce:['In Recce','In Printing'],leadrecce:['Assign Designer','In Recce'],leaddesign:['In Design'],leaddone:[J],oldcancel:['Assign Designer'],design:['In Design'],approve:['In Design'],standee:['Assign Designer'],standmix:['In Design'],chargedesign:[J,'Pending Billing'],noqdesign:['Pending Quotation',J],nothing:['Assign Designer']};
 const go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForTimeout(500);};
 const tiles=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live .ls-tile')].map(t=>[t.querySelector('span').innerText.replace(/\s+/g,' ').trim(),+t.querySelector('b').textContent,t.getAttribute('aria-pressed')]));
 const list=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live tbody tr')].map(r=>(r.querySelector('[data-a="p-view"]')||{}).textContent).filter(Boolean).map(x=>x.toLowerCase()).sort());
 const tile=async w=>{await page.evaluate(w=>[...document.querySelectorAll('#mod-live .ls-tile')].find(t=>t.dataset.id===w).click(),w);await page.waitForTimeout(250);};
 await go('projects.in-progress');
 // the list: every open project, with or without a sheet, a quotation or a job
 assert.deepEqual(await list(),Object.keys(WANT).sort());
 const got=await page.evaluate(ids=>Object.fromEntries(ids.map(id=>[id,U.PJ.workOf(U.get('projects',id))])),Object.keys(WANT));assert.deepEqual(got,WANT);
 // the tiles: name, count, order; nothing with zero
 const names=['Pending Sheet','Pending Quotation','Assign Designer',J,'In Recce','In Design','In Printing','In Laser','In Fabrication','In Cutting','In Assembly','In Quality Check','In Delivery','In Installation','Pending Billing','Pending Completion'],count=w=>Object.values(WANT).filter(l=>l.includes(w)).length;
 assert.deepEqual(await tiles(),[['All Projects',Object.keys(WANT).length,'true'],...names.map(w=>[w,count(w),'false'])]);
 const lines=()=>page.evaluate(()=>new Set([...document.querySelectorAll('#mod-live .ls-tile')].map(t=>t.offsetTop)).size),wide=async(w,h)=>{await page.setViewportSize({width:w,height:h});await page.waitForTimeout(400);};
 await wide(1536,864);if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pt-1536.png'});assert.equal(await lines(),1,'all the tiles stand in one line');
 await wide(1366,768);await page.click('#side-toggle');await page.waitForTimeout(500);if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pt-1366.png'});assert.equal(await lines(),1,'also on a laptop once the left menu is hidden');
 // a click filters the list, a second click or All Projects shows all
 for(const w of names){await tile(w);assert.deepEqual(await list(),Object.keys(WANT).filter(k=>WANT[k].includes(w)).sort(),w);assert.deepEqual((await tiles()).filter(t=>t[2]==='true').map(t=>t[0]),[w]);if(w==='In Printing'&&process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pt-printing.png'});}
 await tile(names[names.length-1]);assert.equal((await list()).length,Object.keys(WANT).length);await tile('In Printing');await tile('');assert.equal((await list()).length,Object.keys(WANT).length);
 // Pending Job Creation, the view and its tile: one row for each approved design without a job, nothing else, and nothing of a quotation.
 const heads=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live table thead th')].map(x=>x.innerText.trim().toLowerCase())),rowsOf=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live tbody tr')].map(r=>[r.querySelector('[data-a="p-view"]').textContent.toLowerCase(),(r.querySelector('[data-a="dj-add"]')||{}).textContent]).sort());
 const want=['chargedesign','leaddone','noqdesign'].map(x=>[x,'Add Job']);await go('projects.pending-jobs');assert.deepEqual(await rowsOf(),want);const H=await heads();assert(!H.some(x=>/qtn|quotation|left/.test(x))&&H.includes('item name')&&H.includes('designer'),H);if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pt-jobs.png'});
 await go('projects.in-progress');await tile(J);assert.deepEqual(await rowsOf(),want);assert.deepEqual(await heads(),H);
 await page.locator('#mod-live tbody tr',{hasText:'NOQDESIGN'}).locator('[data-a="dj-add"]').click();await page.waitForTimeout(500);assert.equal(await page.evaluate(()=>location.hash),'#projects.add-job');assert.deepEqual(await page.evaluate(()=>{const v=U.P.forms['projects.add-job'].v;return[v.project_id,'quotation_id' in v,v.dlines];}),['noqdesign',false,['u8']]);assert(!/quotation|qtn/i.test(await page.innerText('#u-pform')),'nothing of a quotation in the job form');
 await go('projects.in-progress');assert.deepEqual((await tiles()).filter(t=>t[2]==='true').map(t=>t[0]),[J],'the chosen tile stays when you come back');await tile(J);
 // the counts follow the search
 await page.fill('#mod-live input[type=search]','Zebra');await page.waitForTimeout(500);assert.deepEqual((await tiles()).map(t=>t.slice(0,2)),[['All Projects',1],['In Printing',1]]);await page.fill('#mod-live input[type=search]','');await page.waitForTimeout(400);
 // and the Client and Project filters
 for(const [k,v,w] of [['xp','printing',[['All Projects',1],['In Printing',1]]],['xc','c2',[['All Projects',1],['In Printing',1]]]]){await page.evaluate(([k,v])=>{U.st()[k]=v;U.paint();},[k,v]);await page.waitForTimeout(300);assert.deepEqual((await tiles()).map(t=>t.slice(0,2)),w,k);await page.evaluate(k=>{delete U.st()[k];U.paint();},k);await page.waitForTimeout(200);}
 // the menu shows the same number
 assert.equal(await page.evaluate(()=>{const a=document.querySelector('a.nav-item[href="#projects.in-progress"] .nav-count');return a&&+a.textContent;}),Object.keys(WANT).length);
 assert.deepEqual(await page.evaluate(()=>[U.PJ.sheetPending,U.PJ.needQuote,p=>U.PJ.openLines(p).length>0].map(f=>U.rows('projects').filter(f).map(p=>p.id).sort())),['Pending Sheet','Pending Quotation',J].map(w=>Object.keys(WANT).filter(k=>WANT[k].includes(w)).sort()),'Pending Sheet and Pending Quotation hold the same projects as in the left menu');
 assert.deepEqual(await page.evaluate(()=>[...new Set(U.PJ.jobItemsFlat(r=>U.PJ.qcPendingItem(r.j,r.it)).map(r=>r.p.id))].sort()),Object.keys(WANT).filter(k=>WANT[k].includes('In Quality Check')).sort(),'same as Quality Check Due');
 // work saved now moves the project at once: printing finished, laser given
 await page.evaluate(async()=>{const g=U.rows('job_assign').find(x=>x.job_id==='jprinting');await U.upd('job_assign',g.id,{completed:10,closed:true});await U.db.collection('job_assign').doc('gx').set({job_id:'jprinting',lid:'L1',stage:'Laser',qty:10,date:'2026-12-20',completed:0,closed:false,log:[],machine_id:'mc'});});await page.waitForTimeout(400);
 assert.deepEqual(await page.evaluate(()=>U.PJ.workOf(U.get('projects','printing'))),['In Laser']);assert.equal((await tiles()).find(t=>t[0]==='In Laser')[1],2);
 // submitting the sheet takes a project out of Pending Sheet; it waits for a designer
 await page.evaluate(()=>U.upd('projects','nosheet',{sheet_status:'Submitted'}));await page.waitForTimeout(400);assert((await list()).includes('nosheet'));assert.deepEqual(await page.evaluate(()=>U.PJ.workOf(U.get('projects','nosheet'))),['Assign Designer']);
 // a designer is given: the project goes from Assign Designer to In Design
 await page.evaluate(()=>U.db.collection('designs').doc('dn').set({no:'DSN-9',project_id:'nosheet',date:'2026-12-20',due:'2027-01-30',customer_id:'c1',count:1,done:{},designer:'u1',status:'In Progress'}));await page.waitForTimeout(400);assert.deepEqual(await page.evaluate(()=>U.PJ.workOf(U.get('projects','nosheet'))),['In Design']);
 // the client approves the design: only now it stands in Pending Job Creation, the view and the tile; it leaves when its job is made
 const view=async()=>{await go('projects.pending-jobs');return page.evaluate(()=>[[...document.querySelectorAll('#mod-live tbody tr')].filter(r=>r.cells.length>1).map(r=>r.querySelector('[data-a="p-view"]').textContent),(document.querySelector('a.nav-item[href="#projects.pending-jobs"] .nav-count')||{}).textContent]);};
 const others=await view();assert.deepEqual(others,[['NOQDESIGN','CHARGEDESIGN','LEADDONE'],'3']);await page.evaluate(async()=>{await U.upd('designs','dn',{done:{completed:1},status:'Completed'});});await page.waitForTimeout(300);assert.deepEqual(await view(),others,'finished by the designer, not approved yet');
 await page.evaluate(async()=>{await U.db.collection('design_updates').doc('ua').set({design_id:'dn',kind:'approval',approved:1,by:'u1',createdAt:'2026-12-21T05:00:00.000Z'});await U.upd('designs','dn',{done:{completed:1,approved:1}});});await page.waitForTimeout(400);
 assert.deepEqual(await view(),[others[0].concat('NOSHEET'),'4']);assert.deepEqual(await page.evaluate(()=>U.PJ.workOf(U.get('projects','nosheet'))),[J]);if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+'/pt-view.png'});
 await page.evaluate(()=>U.db.collection('jobs').doc('jns').set({no:'J-ns',project_id:'nosheet',date:'2026-12-21',target:'2027-01-30',fy:'26-27',seq:99,customer_id:'c1',status:'In Progress',design_lines:['ua'],items:[{lid:'L1',item_id:'i1',type:'Production',qty:10,uom:'Nos',src:'J:0123456789abcdef',steps:['Printing']}]}));await page.waitForTimeout(400);assert.deepEqual(await view(),others,'its job is made');
 // no tiles in the other project lists
 await go('projects.master');assert.equal((await tiles()).length,0);
 assert.deepEqual(errors,[]);console.log('PASS project tiles');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
