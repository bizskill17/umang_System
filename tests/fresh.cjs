// Waits for one complete refresh that STARTED after this call. UmangServer.pollNow() returns at once when a refresh is already running.
module.exports=page=>page.evaluate(async()=>{
 performance.clearResourceTimings();const t=performance.now(),end=t+20000,done=()=>performance.getEntriesByType('resource').some(e=>/action=batch\b/.test(e.name)&&e.startTime>=t&&e.responseEnd>0);
 while(performance.now()<end){await window.UmangServer.pollNow();if(done()){await new Promise(r=>setTimeout(r,80));return;}await new Promise(r=>setTimeout(r,40));}
 throw new Error('no refresh in 20 seconds');
});
// Waits until the open screen has its data (no "Loading…" note left), so that a slow machine is not read too early.
module.exports.shown=page=>page.waitForFunction(()=>![...document.querySelectorAll('.mv-note')].some(e=>e.offsetParent&&/^Loading/.test(e.textContent)),null,{timeout:15000}).catch(()=>{});
