// Waits for one complete refresh that STARTED after this call. UmangServer.pollNow() returns at once when a refresh is already running.
module.exports=page=>page.evaluate(async()=>{
 performance.clearResourceTimings();const t=performance.now(),end=t+20000,done=()=>performance.getEntriesByType('resource').some(e=>/action=batch\b/.test(e.name)&&e.startTime>=t&&e.responseEnd>0);
 while(performance.now()<end){await window.UmangServer.pollNow();if(done()){await new Promise(r=>setTimeout(r,80));return;}await new Promise(r=>setTimeout(r,40));}
 throw new Error('no refresh in 20 seconds');
});
