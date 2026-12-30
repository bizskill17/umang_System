// The Action column of every list shows icons (owner, 30/12/2026: "All other action column also i want icon in all view"). Every view is opened: no button in words is left in an Action cell, each icon has a name,
// one work has the same icon and colour everywhere, and the icons stand in one line. The Pending E-Way Bill screen stays in words. The name of an icon shows with the mouse, the keyboard and by holding it.
const moduleRoot=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;
const {chromium}=moduleRoot?require(moduleRoot+'/playwright'):require('playwright');
const fs=require('fs'),assert=require('assert/strict'),path=require('path');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});try{
 const open=async o=>{const c=await browser.newContext(Object.assign({timezoneId:'Asia/Kolkata'},o)),page=await c.newPage();page.errors=[];page.on('pageerror',e=>page.errors.push(String(e)));
  await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});await page.goto('file://'+path.resolve('index.html'));await page.waitForTimeout(500);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();await page.waitForTimeout(300);
  await page.evaluate(require('./sample_entries.js'),{D:'2026-12-20',T:'2026-12-20T04:50:00.000Z',N:'2026-12-30'});await page.waitForTimeout(500);
  page.go=async r=>{await page.evaluate(r=>{location.hash='';location.hash=r;},r);await page.waitForTimeout(260);for(let i=0;i<20&&/Loading…/.test(await page.locator('#mod-live').innerText().catch(()=>''));i++)await page.waitForTimeout(150);};return page;};
 const page=await open({viewport:{width:1600,height:1000}});
 const all=await page.evaluate(()=>[...new Set(Object.keys(UmangMenus).flatMap(s=>UmangMenus[s].items.filter(i=>!/^(group|label):|^m-|\.?add$|^add/.test(i[0])).map(i=>s+'.'+i[0])))]);assert(all.length>100,'views: '+all.length);
 // the buttons of the Action cells: a cell with class act, or the last cell of a row
 const cells=()=>page.evaluate(()=>[...document.querySelectorAll('.mv-table tbody tr, .ldx-t tbody tr')].filter(r=>r.getClientRects().length&&!r.closest("form")&&!r.matches('.wo-ghead,.grp-row,.g-head')).flatMap(r=>[...new Set([...r.querySelectorAll(':scope > td.act'),r.lastElementChild])].filter(Boolean)).map(td=>({
  words:[...td.querySelectorAll('.mv-btn')].map(b=>(b.dataset.a||b.dataset.act||b.dataset.ops||'?')+' '+b.innerText.trim()),
  icons:[...td.querySelectorAll('.ico-act')].map(b=>({a:b.dataset.a||b.dataset.act||b.dataset.ops||Object.keys(b.dataset)[0]||'link',n:b.getAttribute('aria-label')||'',t:(b.textContent||'').trim(),svg:(b.querySelector('svg')||{}).innerHTML||'',c:getComputedStyle(b).backgroundColor,y:Math.round(b.getBoundingClientRect().top),w:b.getBoundingClientRect().width}))})));
 const left=[],bad=[],look={};let icons=0,views=0;
 const scan=async name=>{const l=await cells();if(l.some(c=>c.icons.length))views++;
  if(name==='invoices.pending-e-way-bill'){assert(l.some(c=>c.words.length)&&!l.some(c=>c.icons.length),'Pending E-Way Bill stays as it is');return;}
  for(const c of l){c.words.forEach(w=>left.push(name+': '+w));icons+=c.icons.length;if(c.icons.length&&Math.max(...c.icons.map(i=>i.y))-Math.min(...c.icons.map(i=>i.y))>4)bad.push(name+': icons not in one line '+JSON.stringify(c.icons.map(i=>i.n+'@'+i.y)));
   for(const i of c.icons){if(!i.n||i.t||!i.svg||i.w<30||/rgba\(0, 0, 0, 0\)/.test(i.c))bad.push(name+': '+JSON.stringify(i));const k=i.n.replace(/ · .*/,'');(look[k]=look[k]||{});(look[k][i.c+i.svg.length]=look[k][i.c+i.svg.length]||[]).push(name+'/'+i.a);}}
  if(process.env.SHOT&&l.some(c=>c.icons.length)){fs.mkdirSync(process.env.SHOT+'/icons',{recursive:true});await page.screenshot({path:process.env.SHOT+'/icons/'+name.replace(/[^\w.-]+/g,'_')+'.png'});}};
 for(const r of all){await page.go(r);await scan(r);
  if(/dashboard$/.test(r)){const b=page.locator('[data-id="all"][data-a$="-view"]').first();if(await b.count()){await b.click();await page.waitForTimeout(250);await scan(r+' all open');}}}
 // the tiles of Projects In Progress show other lists
 await page.go('projects.in-progress');const tiles=await page.locator('#mod-live .ls-tile').count();for(let i=0;i<tiles;i++){const t=page.locator('#mod-live .ls-tile').nth(i);if(!await t.isVisible())continue;const n=(await t.innerText()).replace(/\s+/g,' ');await t.click();await page.waitForTimeout(200);const g=page.locator('.wk-tog').first();if(await g.count()&&await g.isVisible()){await g.click();await page.waitForTimeout(120);}await scan('projects.in-progress '+n);}
 if(process.env.SHOT)console.log(JSON.stringify(look,null,1));
 assert.deepEqual([...new Set(left)],[],'buttons still in words');assert.deepEqual([...new Set(bad)].slice(0,10),[]);assert(views>60,'views with icons: '+views);assert.deepEqual(page.errors,[]);
 for(const k in look)assert.equal(Object.keys(look[k]).length,1,k+' has more than one look: '+JSON.stringify(look[k]).slice(0,400));
 // ---- the name of an icon: at once with the mouse and the keyboard, and it goes away again
 const tip=p=>p.evaluate(()=>{const t=document.getElementById('ico-tip');return t&&!t.hidden?t.textContent:'';});
 await page.go('quotations.checking');const row=page.locator('#mod-live td.act').first(),names=await row.locator('.ico-act').evaluateAll(l=>l.map(b=>b.getAttribute('aria-label')));assert.deepEqual(names,['View','Checked','Edit','Cancel']);
 for(const n of names){await row.locator('.ico-act[aria-label="'+n+'"]').hover();assert.equal(await tip(page),n);}
 const box=await page.locator('#ico-tip').boundingBox(),b=await row.locator('.ico-act').last().boundingBox();assert(box.x>=0&&box.x+box.width<=1600&&(box.y+box.height<=b.y||box.y>=b.y+b.height),'the name does not cover the icon');
 await page.mouse.move(5,5);assert.equal(await tip(page),'');await row.locator('.ico-act').first().focus();await page.keyboard.press('Tab');assert.equal(await tip(page),'Checked');await page.keyboard.press('Escape');assert.equal(await tip(page),'');
 // an icon does what its button did
 await row.locator('[aria-label="View"]').click();await page.waitForTimeout(300);assert((await page.locator('#u-modal').innerText()).includes('UM-2'));assert.equal(await tip(page),'');await page.keyboard.press('Escape');
 // a PDF icon turns while the PDF is made and is the same icon afterwards
 await page.go('projects.delivered');const pdf=page.locator('#mod-live [data-dpdf]').first(),same=await pdf.innerHTML();await pdf.click();await page.waitForSelector('.bv [data-bv="close"]');await page.waitForFunction(()=>!document.querySelector('#mod-live [data-dpdf]').disabled);await page.waitForTimeout(150);
 assert.equal(await pdf.innerHTML(),same);assert.equal(await pdf.getAttribute('aria-busy'),null);await page.click('.bv [data-bv="close"]');
 // ---- on a phone the icon is held: the name shows and nothing opens; a short touch opens as before. Icons stay in one line there too.
 const ph=await open({viewport:{width:390,height:844},hasTouch:true,isMobile:true});await ph.go('quotations.checking');const v=ph.locator('#mod-live td.act [aria-label="View"]').first();await v.scrollIntoViewIfNeeded();
 const at=await v.boundingBox(),x=at.x+at.width/2,y=at.y+at.height/2,cdp=await ph.context().newCDPSession(ph);assert(at.width>=40&&at.height>=40,'size for a finger '+JSON.stringify(at));
 const ys=await ph.locator('#mod-live td.act').first().locator('.ico-act').evaluateAll(l=>l.map(b=>Math.round(b.getBoundingClientRect().top)));assert(Math.max(...ys)-Math.min(...ys)<4,'one line on a phone '+ys);
 const shown=async()=>ph.locator('#u-modal .fu-card').isVisible();
 await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});await ph.waitForTimeout(700);assert.equal(await tip(ph),'View');if(process.env.SHOT)await ph.screenshot({path:process.env.SHOT+'/icons-phone.png'});
 await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await ph.waitForTimeout(300);assert(!await shown(),'holding opens nothing');await ph.waitForTimeout(1600);assert.equal(await tip(ph),'');
 await ph.touchscreen.tap(x,y);await ph.waitForTimeout(400);assert(await shown(),'a short touch opens it');assert.deepEqual(ph.errors,[]);
 console.log('Action icons: '+icons+' icons in '+views+' views');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
