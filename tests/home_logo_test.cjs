// Home page: a light over the logo, and the logo first when the system is opened (owner, 31/12/2026: "Build animation 2 and 5 and make it live").
const root=process.env.UMANG_NODE_MODULES||process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES;const {chromium}=root?require(root+'/playwright'):require('playwright'),fs=require('fs'),assert=require('assert/strict'),path=require('path');
(async()=>{const b=await chromium.launch({headless:true,executablePath:process.env.UMANG_CHROMIUM,args:['--no-sandbox','--disable-dev-shm-usage']});try{const errors=[];
const open=async(o,hash)=>{const page=await b.newPage(Object.assign({viewport:{width:1366,height:641}},o));page.on('pageerror',e=>errors.push(e.message));await page.addInitScript({content:fs.readFileSync('tests/mockdb3.js','utf8')});
 // every start of the opening is counted
 await page.addInitScript(()=>{window.starts=0;document.addEventListener('animationstart',e=>{if(e.animationName==='hm-open')window.starts++;},true);});
 await page.goto('file://'+path.resolve('index.html')+(hash||''));await page.waitForTimeout(500);if(await page.locator('.owner-continue').isVisible())await page.locator('.owner-continue').click();return page;};
const at=(page,t)=>page.evaluate(t=>{const h=document.getElementById('home-view');h.getAnimations({subtree:true}).forEach(a=>{a.pause();a.currentTime=t;});const l=document.querySelector('.hm-logo').getBoundingClientRect(),o=s=>+getComputedStyle(document.querySelector(s)).opacity;return{x:l.left+l.width/2,y:l.top+l.height/2,w:l.width,tile:o('#home-view .grid > li:last-child'),head:o('#home-view .head'),wide:document.documentElement.scrollWidth,play:h.getAnimations({subtree:true}).map(a=>a.animationName)};},t);
for(const[w,h]of[[1366,641],[390,760]]){const page=await open({viewport:{width:w,height:h}});await page.waitForSelector('#home-view.hm-intro');
 // big in the middle and nothing else, then at its place with all tiles
 const mid=await at(page,600),end=await at(page,2500);assert(Math.abs(mid.x-w/2)<2&&Math.abs(mid.y-h/2)<2,JSON.stringify(mid));assert(mid.w>end.w*1.9&&mid.w<=w,JSON.stringify([mid,end]));assert.deepEqual([mid.tile,mid.head,end.tile,end.head,mid.wide,end.wide],[0,0,1,1,w,w]);
 assert(end.play.filter(n=>n==='hm-shine').length===2&&end.play.includes('hm-glow'),'the light');await page.close();}
// once: it ends by itself, and coming back to Home does not start it again; the light goes on
let page=await open();await page.waitForSelector('#home-view.hm-intro');await page.waitForFunction(()=>!document.querySelector('#home-view.hm-intro'),null,{timeout:6000});assert.equal(await page.evaluate(()=>starts),1);
const go=h=>page.evaluate(h=>{location.hash=h;},h);await go('projects');await page.waitForTimeout(300);await go('home');await page.waitForTimeout(400);
assert.deepEqual(await page.evaluate(()=>[starts,document.getElementById('home-view').hidden,document.querySelector('#home-view').classList.contains('hm-intro'),document.getElementById('home-view').getAnimations({subtree:true}).filter(a=>/^hm-/.test(a.animationName)).length]),[1,false,false,3]);
await page.locator('#home-view a[href="#projects"]').click();await page.waitForTimeout(200);assert.match(await page.evaluate(()=>location.hash),/^#projects/);await page.close();
// a click ends it at once and opens nothing
page=await open();await page.waitForSelector('#home-view.hm-intro');const tile=await page.evaluate(()=>{const r=document.querySelector('#home-view a[href="#projects"]').getBoundingClientRect();return[r.left+30,r.top+30];});await page.evaluate(()=>document.getElementById('home-view').getAnimations({subtree:true}).forEach(a=>{a.pause();a.currentTime=500;}));
await page.mouse.click(tile[0],tile[1]);assert.deepEqual(await page.evaluate(()=>[document.querySelector('#home-view').classList.contains('hm-intro'),/projects/.test(location.hash)]),[false,false]);await page.close();
// not when another page is opened first, and not for people who switched animations off
page=await open({},'#projects');await page.waitForTimeout(300);await page.evaluate(()=>{location.hash='home';});await page.waitForTimeout(400);assert.deepEqual(await page.evaluate(()=>[document.getElementById('home-view').hidden,starts]),[false,0]);await page.close();
page=await open({reducedMotion:'reduce'});await page.waitForTimeout(300);assert.deepEqual(await page.evaluate(()=>[document.getElementById('home-view').hidden,document.getElementById('home-view').getAnimations({subtree:true}).length]),[false,0]);
assert.deepEqual(errors,[]);console.log('Home logo passed');}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1);});
