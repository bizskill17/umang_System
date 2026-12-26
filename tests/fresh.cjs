// Waits for one complete refresh that STARTED after this call. UmangServer.pollNow() returns at once when a refresh is already running.
module.exports=page=>page.evaluate(async()=>{
 performance.clearResourceTimings();const t=performance.now(),end=t+20000,done=()=>performance.getEntriesByType('resource').some(e=>/action=batch\b/.test(e.name)&&e.startTime>=t&&e.responseEnd>0);
 while(performance.now()<end){await window.UmangServer.pollNow();if(done()){await new Promise(r=>setTimeout(r,80));return;}await new Promise(r=>setTimeout(r,40));}
 throw new Error('no refresh in 20 seconds');
});
// Waits until the open screen has its data (no "Loading…" note left), so that a slow machine is not read too early.
module.exports.shown=page=>page.waitForFunction(()=>![...document.querySelectorAll('.mv-note')].some(e=>e.offsetParent&&/^Loading/.test(e.textContent)),null,{timeout:15000}).catch(()=>{});
// Writes records straight into the test database, as an earlier version of the app had saved them (for example a job made from a quotation, before 26/12/2026). Open pages get them with their next refresh.
module.exports.older=(temp,path,rows)=>require('child_process').execFileSync('python3',['-c',"import sqlite3,sys,json;d=sqlite3.connect(sys.argv[1]+'/config/umang-data.sqlite',timeout=20)\nfor i,b in json.loads(sys.argv[3]).items():\n d.execute('INSERT OR REPLACE INTO umang_documents(collection_path,id,body) VALUES(?,?,?)',(sys.argv[2],i,json.dumps(b)));d.execute('INSERT INTO umang_changes(path,id) VALUES(?,?)',(sys.argv[2],i))\nd.commit()",temp,path,JSON.stringify(rows)]);
