const assert = require('node:assert/strict');
const res=(v)=>({ok:true,status:200,headers:{get:()=>null},json:async()=>v,text:async()=>JSON.stringify(v)});
const fs = require('node:fs');
const vm = require('node:vm');
const crypto = require('node:crypto').webcrypto;
const code = fs.readFileSync('assets/hostinger.js', 'utf8');
const calls = [], timers = new Map(), delays = new Map(); let nextTimer = 0, docs = [], snapshots = [], failure = false, same = false;
const context = { URL, FormData, Blob, crypto, Set, Promise, console, performance,
  location: { hash: '#projects.pending-sheet', reload() {} },
  document: { baseURI: 'https://example.test/', hidden: false, addEventListener() {} },
  addEventListener() {},
  setTimeout(fn, ms) { timers.set(++nextTimer, fn); delays.set(nextTimer, ms); return nextTimer; },
  clearTimeout(id) { timers.delete(id); },
  async fetch(url, opts) {
    const u = new URL(url), action = u.searchParams.get('action');
    calls.push({action, opts, url: String(url)});
    if (action === 'session') return res(({csrf:'test-token',user:{id:'owner',owner:true}}));
    if (action === 'list') {
      if (failure) throw new Error('offline');
      return res(({docs: structuredClone(docs)}));
    }
    if (action === 'batch') {
      if (failure) throw new Error('offline');
      if (same) return res({lists:{}}); // nothing changed since the last refresh
      const lists = {}; for (const p of u.searchParams.get('paths').split(',')) lists[p] = structuredClone(docs);
      return res(({lists}));
    }
    if (action === 'acquire') return res(({acquired:true}));
    if (action === 'set') { const data=JSON.parse(opts.body); docs=[{id:data.id,data:data.data}]; }
    return res(({ok:true}));
  }
};
context.window=context;
const tick = () => new Promise(resolve=>setImmediate(resolve));
// Run every pending timer (the adapter batches refreshes on short timers), then let promises settle.
const flush = async () => { for (let i = 0; i < 5; i++) { const fns=[...timers.values()]; timers.clear(); for (const fn of fns) fn(); await tick(); await tick(); } };
(async()=>{
  vm.runInNewContext(code,context);
  await context.UmangServer.ready;
  const db=await context.claude.use('db');
  let errors=0;
  const unsubscribe=db.collection('projects').onSnapshot(s=>snapshots.push(s.docs.map(d=>d.data())),()=>errors++);
  await flush(); assert.equal(JSON.stringify(snapshots[0]),"[]");
  const row=await db.collection('projects').add({name:'Project one'});
  await flush(); assert.equal(snapshots.at(-1)[0].name,'Project one');
  // All lists are fetched in one combined request, never one request per list.
  assert.equal(calls.filter(c=>c.action==='list').length,0);
  db.collection('jobs').onSnapshot(()=>{}); db.collection('qc').onSnapshot(()=>{});
  const before=calls.length; await flush();
  const first=calls.slice(before).find(c=>c.action==='batch');
  assert.ok(first, 'expected a combined batch request');
  assert.deepEqual(new URL(first.url).searchParams.get('paths').split(',').sort(), ['jobs','projects','qc']);
  assert.equal(calls.find(c=>c.action==='set').opts.headers['X-CSRF-Token'],'test-token');
  const counter=db.doc('counters/project-26-27');
  await counter.acquire({holder:'lease-one',ttlMs:8000});
  await counter.set({next:2});
  assert.equal(JSON.parse(calls.filter(c=>c.action==='set').at(-1).opts.body).holder,'lease-one');
  await flush();
  // A list opened while a refresh is running is read right after it, not a minute later; without that the next refresh is a minute away.
  const waits=()=>Math.min(...[...timers].filter(t=>t[1].name==='pollNow').map(t=>delays.get(t[0])));
  const running=context.UmangServer.pollNow(); db.collection('leads').onSnapshot(()=>{}); await running; assert.equal(waits(),100);
  await context.UmangServer.pollNow(); assert.equal(waits(),60000);
  // One refresh without an answer is asked again after 2 and 5 seconds and nobody is told. After the third the screens are told and it is tried every 10 seconds; the first answer gives them their lists again, also when nothing changed.
  const slept=[],through=async p=>{let done=false;p.then(()=>{done=true;});while(!done){await tick();for(const [id,fn] of [...timers])if([2000,5000].includes(delays.get(id))){slept.push(delays.get(id));timers.delete(id);fn();}await tick();}},asked=()=>calls.filter(c=>c.action==='batch').length;
  let n=asked(),seen=snapshots.length;failure=true;const once=context.UmangServer.pollNow();await tick();await tick();failure=false;await through(once);assert.equal(errors,0);assert.equal(asked()-n,2);assert.deepEqual(slept.splice(0),[2000]);assert.equal(waits(),60000);
  n=asked();failure=true;await through(context.UmangServer.pollNow());assert.equal(errors,1);assert.equal(asked()-n,3);assert.deepEqual(slept.splice(0),[2000,5000]);assert.equal(waits(),10000);
  n=asked();await through(context.UmangServer.pollNow());assert.equal(asked()-n,1);assert.equal(waits(),10000);
  same=true;seen=snapshots.length;failure=false;await through(context.UmangServer.pollNow());await tick();assert.equal(snapshots.length,seen+1);assert.equal(waits(),60000);await through(context.UmangServer.pollNow());assert.equal(snapshots.length,seen+1);same=false;await through(context.UmangServer.pollNow());await tick();
  assert.equal(snapshots.at(-1)[0].next,2);
  unsubscribe();
  assert.match(context.UmangServer.blobURL('abc'),/api\/index.php\?action=blob&id=abc/);
  // Loading in the original artifact runtime leaves its existing storage untouched.
  const existing={use:async()=>null}, original={window:{claude:existing}};
  vm.runInNewContext(code,original); assert.equal(original.window.claude,existing);
  console.log('Adapter tests passed: snapshots, immediate refresh, CSRF, leases, retry and runtime compatibility.');
})().catch(e=>{console.error(e);process.exitCode=1;});
