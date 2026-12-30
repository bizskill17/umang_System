// The filters above a table offer only what the table holds (owner, 26/12/2026): on every screen each choice of each filter brings at least one row,
// a person, firm, vendor or client without any entry is never offered, and a choice that leaves the table goes back to All.
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;const {chromium}=root?require(root+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert/strict'),path=require('path');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});try{
 const page=await browser.newPage({viewport:{width:1600,height:1000},timezoneId:'Asia/Kolkata'}),errors=[];page.on('pageerror',e=>errors.push(String(e)));
 await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(500);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();
 // the entries of date_time_test.cjs (one of every kind), and a second set for another person, firm, vendor and client
 const src=fs.readFileSync('tests/date_time_test.cjs','utf8'),a=src.indexOf("const D='2026-12-20'"),b=src.indexOf(" const DT='20/12/2026 10:20'");assert(a>0&&b>a);
 await new (Object.getPrototypeOf(async function(){}).constructor)('page','require',src.slice(a,b))(page,require);
 const SETS=['leads','quotations','quote_followups','recce','recce_updates','designs','design_updates','projects','jobs','job_assign','wastage','complaints','credit_notes','receipts','receipt_allocations','client_openings','invoices','work_orders','vendor_payments','vendor_refunds','vendor_openings','vendor_materials','material_requisitions'];
 await page.evaluate(l=>l.forEach(c=>U.watch(c)),SETS);await page.waitForTimeout(500);
 await page.evaluate(async SETS=>{const m=(k,i,n,o)=>U.db.collection(U.m(k)).doc(i).set(Object.assign({name:n,status:'Active'},o));
  for(const[i,t]of[['2','Unused'],['3','Second']]){await m('users','u'+i,t+' Person');await m('firm','f'+i,t+' Firm',{short_name:t});await m('vendors','v'+i,t+' Vendor');await m('customers','c'+i,t+' Client');await m('lead-category','lc'+i,t+' Category');}
  for(const c of SETS)
   for(const r of U.rows(c).slice()){const o=JSON.parse(JSON.stringify(r).replace(/"([ufvc])1"/g,'"$13"'));delete o.id;if(c==='complaints')o.priority='Low';if(c==='leads')o.lead_category_id='lc3';if(c==='material_requisitions')o.firm='Second';
    const p={quote_followups:['quotation_id'],recce_updates:['recce_id'],design_updates:['design_id'],receipt_allocations:['receipt_id','invoice_id'],vendor_refunds:['payment_id'],job_assign:['job_id']}[c]||[];p.forEach(k=>{if(o[k])o[k]+='z';});if(c==='work_orders')o.lines.forEach(l=>{l.assignment_key+='z';l.id+='z';l.project_id='p8z';});if(o.project_id&&c!=='work_orders')o.project_id+='z';await U.db.collection(c).doc(r.id+'z').set(o);}
  // a vendor's design, and work waiting for the client's approval
  await U.db.collection('designs').doc('gv').set({no:'DSN-V',seq:50,fy:'26-27',lead_id:'l1',date:'2026-12-20',due:'2026-12-30',customer_id:'c1',count:2,designer:'',vendor_id:'v3',status:'In Progress',done:{completed:1}});await U.db.collection('design_updates').doc('guv').set({design_id:'gv',completed:1,cancel:0,by:'',kind:'work',createdAt:'2026-12-20T04:50:00.000Z'});
  await m('state','s1','Assam');await m('state','s2','Unused State');await m('city','ct1','Guwahati',{state_id:'s1'});},SETS);
 await page.waitForTimeout(600);
 const go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForTimeout(220);for(let i=0;i<20&&/Loading…/.test(await page.locator('#mod-live').innerText().catch(()=>''));i++)await page.waitForTimeout(150);assert(!(await page.locator('body').innerText()).includes('Something went wrong showing'),r);};
 const filters=()=>page.evaluate(()=>[...document.querySelectorAll('#mod-live .mv-bar select, #view .mv-bar select, .mv-bar select')].filter((x,i,l)=>l.indexOf(x)===i&&x.getClientRects().length+1&&!x.dataset.lazy&&!x.hasAttribute('data-nofilter')&&x.closest('.mv-bar').parentElement.getClientRects().length).map(x=>({id:x.id,label:(x.closest('label').querySelector('.sr-only')||{}).textContent,opts:[...x.options].slice(1).map(o=>[o.value,o.textContent])})));
 const set=async(id,v)=>{await page.evaluate(([id,v])=>{const s=document.getElementById(id);s.value=v;s.dispatchEvent(new Event('change',{bubbles:true}));},[id,v]);await page.waitForTimeout(60);};
 const count=()=>page.evaluate(()=>[...document.querySelectorAll('.mv-table tbody tr')].filter(r=>r.getClientRects().length&&!r.querySelector('.mv-nomatch')&&!r.querySelector('td[colspan]')&&r.children.length>1).length);
 const all=await page.evaluate(()=>Object.keys(UmangMenus).filter(s=>s!=='masters').flatMap(s=>UmangMenus[s].items.filter(i=>!/^(group|label):|^m-|\.?add$|^add|dashboard|report|settings/.test(i[0])).map(i=>s+'.'+i[0])));
 let n=0,bad=[],seen={};
 for(const r of all){await go(r);const fs_=await filters();for(const f of fs_){if(['Show','Work status','Task status','Purpose'/* always all of them, his wish */].includes(f.label))continue;seen[f.label]=(seen[f.label]||0)+1;
   for(const[v,t]of f.opts){if(/Unused/.test(t)){bad.push(r+' · '+f.label+': offers '+t);continue;}await set(f.id,v);const c=await count(),still=await page.evaluate(id=>(document.getElementById(id)||{}).value,f.id);if(!c||still!==v)bad.push(r+' · '+f.label+' = '+t+': '+c+' rows'+(still!==v?', choice lost':''));n++;}
   await set(f.id,'');}
  if(process.env.LIST)console.log(r+': '+fs_.map(f=>f.label+' ['+f.opts.map(o=>o[1]).join(', ')+']').join(' | '));}
 await go('masters.m-city');const ms=await filters();const st=ms.find(f=>/State/.test(f.label));assert(st,JSON.stringify(ms));assert.deepEqual(st.opts.map(o=>o[1]),['Assam'],'a master list offers only what its entries hold');
 assert.deepEqual(bad,[]);assert(n>150,'choices tried: '+n);assert(seen.Designer&&seen.Vendor&&seen.Firm&&seen.Owner&&seen.Priority);
 // the second person's only open complaint is closed: his name leaves the filter, and the table shows All again
 await go('complaints.in-progress');await set('uf-who','u3');assert.equal(await count(),1);await page.evaluate(()=>U.db.collection('complaints').doc('k2z').update({status:'Resolved'}));await page.waitForTimeout(400);assert.equal(await page.evaluate(()=>document.getElementById('uf-who').value),'');assert.equal(await count(),1);
 assert.deepEqual(errors,[]);console.log('Filter choices passed: '+n+' choices on '+all.length+' screens, each with rows.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
