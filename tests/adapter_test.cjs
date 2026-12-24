const assert = require('node:assert/strict');
const res=(v)=>({ok:true,status:200,headers:{get:()=>null},json:async()=>v,text:async()=>JSON.stringify(v)});
const fs = require('node:fs');
const vm = require('node:vm');
const crypto = require('node:crypto').webcrypto;
const code = fs.readFileSync('assets/hostinger.js', 'utf8');
const calls = [], timers = new Map(), delays = new Map(); let nextTimer = 0, docs = [], snapshots = [], failure = false;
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
  failure=true; await context.UmangServer.pollNow(); await tick(); assert.equal(errors,1);
  failure=false; await context.UmangServer.pollNow(); await tick();
  assert.equal(snapshots.at(-1)[0].next,2);
  unsubscribe();
  assert.match(context.UmangServer.blobURL('abc'),/api\/index.php\?action=blob&id=abc/);
  // Loading in the original artifact runtime leaves its existing storage untouched.
  const existing={use:async()=>null}, original={window:{claude:existing}};
  vm.runInNewContext(code,original); assert.equal(original.window.claude,existing);
  console.log('Adapter tests passed: snapshots, immediate refresh, CSRF, leases, retry and runtime compatibility.');
})().catch(e=>{console.error(e);process.exitCode=1;});
