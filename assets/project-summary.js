(function(){'use strict';
/* Projects > Project Summary (owner, 28/12/2026): one project, everything about it in tables. Only to look, nothing is changed here.
   Material comes from the Inventory system (action=ims, cmd=project): issued, returned, and consumed = issued less returned. */
var U=window.U;if(!U||!U.PJ)return;var P=U.P,J=U.PJ,E=U.esc,num=function(v){return Number(v)||0;},q3=function(v){return Math.round(num(v)*1000)/1000;};
var S={id:'',tab:'items'},MAT={},KEY='projects.summary';
var TABS=[['items','Job Items'],['parts','Job Item Parts'],['orders','Work Order'],['issue','Material Issue'],['ret','Material Return'],['used','Material Consumed'],['quote','Quotation Items']],MATERIAL={issue:1,ret:1,used:1};
// Amounts only for a person who may open that section.
function money(sec){var A=window.UmangAuth||{};return !!A.full||!Array.isArray(A.allowed)||A.allowed.some(function(k){return k.indexOf(sec+'.')===0;});}
function pill(s){return U.pill(s,s==='Completed'||s==='Approved'?'on':/^(Canceled|Rejected)/.test(s)?'off':'warn');}
function desc(it){return[it.description,it.location].filter(Boolean).join(' · ');}
function jobs(p){return U.by('jobs','project_id',p.id).filter(function(j){return j.project_id===p.id&&j.status!=='Canceled';}).sort(function(a,b){return num(a.seq)-num(b.seq);});}
function each(p,fn){jobs(p).forEach(function(j){(j.items||[]).forEach(function(it){if(!it.cancel)fn(j,it);});});}
var ROWS={
 items:function(p){var o=[];each(p,function(j,it){var sent=J.dispatched(j.id,it.lid),ps=J.partsOf(it).map(function(x){return x.name;}).filter(Boolean);
  o.push({jno:J.jno(j,it),item:U.nm('items',it.item_id),desc:desc(it),part:ps.join(', '),size:U.sizeText(it,true),qty:num(it.qty),ready:J.finalOut(j,it),passed:J.passed(j.id,it.lid),sent:sent,left:q3(Math.max(0,num(it.qty)-sent)),st:J.jiStatus(j,it)});});return o;},
 parts:function(p){var o=[];each(p,function(j,it){J.partsOf(it).forEach(function(x){var v=J.partView(it,x),size=x.width||x.height?[x.width,x.height].filter(Boolean).join(' × ')+' '+(x.unit||''):J.partsOf(it).length===1?U.sizeText(it,true):'';
  (x.steps||[]).forEach(function(s){var a=J.asgOf(j.id,x.lid,s),done=J.out(j.id,x.lid,s),who=[];a.forEach(function(y){var n=J.whoName(y);if(n&&who.indexOf(n)<0)who.push(n);});
   o.push({jno:J.jno(j,v),item:U.nm('items',it.item_id),desc:desc(it),part:x.name||'',note:x.note||'',size:size,qty:num(x.qty),pcs:q3(num(x.qty)*(num(x.pcs)||1)),step:s,who:who.join(', '),done:done,st:done>=num(x.qty)-1e-6?'Completed':a.length?'In Progress':'Pending Assign'});});});});return o;},
 orders:function(p){var o=[];U.rows('work_orders').filter(function(w){return w.status==='Issued'&&!w.opening;}).sort(function(a,b){return String(a.date).localeCompare(String(b.date))||num(a.seq)-num(b.seq);}).forEach(function(w){(w.lines||[]).forEach(function(l0){
  var src=U.get(l0.kind,l0.source_id)||{};if(l0.project_id?l0.project_id!==p.id:!(p.lead_id&&src.lead_id===p.lead_id&&(!src.project_id||src.project_id===p.id)))return;var l=U.WO.full(l0);if(num(l.quantity)<=0)return;
  var made=l.kind==='job_assign'||l.kind==='installations',j=made?U.get('jobs',src.job_id):null,it=j?U.jobPart(j,src.lid,src.stage)||{}:{},done=Math.min(num(l.quantity),U.WO.done(l,w));
  o.push({jno:j?J.jno(j,it):'',no:w.no,id:w.id,date:w.date,at:w.createdAt,vendor:U.nm('vendors',w.vendor_id),work:l.department,item:it.item_id?U.nm('items',it.item_id):l.item_name||l.description,desc:it.item_id?desc(it):l.detail||l.location||'',part:it.part||'',qty:num(l.quantity),uom:l.uom||'',done:done,amt:l.amount_cents==null?null:l.amount_cents/100,st:done>=num(l.quantity)-1e-6?'Completed':'In Progress'});});});return o;},
 issue:function(p){return mat(p,'issues');},ret:function(p){return mat(p,'returns');},
 used:function(p){var m={},o=[];[['issues','iss'],['returns','ret']].forEach(function(k){mat(p,k[0]).forEach(function(r){var x=m[r.itemId];if(!x){x=m[r.itemId]={item:r.item,desc:r.desc,unit:r.unit,iss:0,ret:0};o.push(x);}x[k[1]]=q3(x[k[1]]+num(r.qty));});});o.forEach(function(x){x.used=q3(x.iss-x.ret);});return o.sort(function(a,b){return a.item.localeCompare(b.item);});},
 quote:function(p){var o=[];U.rows('quotations').filter(function(q){return q.status!=='Canceled'&&(q.id===p.quotation_id||q.project_id===p.id);}).sort(function(a,b){return String(a.createdAt||a.date||'').localeCompare(String(b.createdAt||b.date||''));}).forEach(function(q){(q.items||[]).forEach(function(it){
  o.push({no:q.no,item:U.nm('items',it.item_id),desc:[it.description,U.isCharge(it)?'Charge':''].filter(Boolean).join(' · '),size:it.width||it.height?U.sizeText(it,true):'',qty:U.isLump(it)?'Lumpsum':U.num(it.qty),uom:U.isLump(it)?'':it.uom||'',rate:num(it.rate),base:num(it.base),gst:num(it.gst),amt:num(it.amount),st:q.status||''});});});return o;}
};
/* ---- material of the project from the Inventory system, asked again after 3 minutes ---- */
function mat(p,k){var m=MAT[p.id];return m&&m.d?m.d[k]||[]:[];}
function load(p){var m=MAT[p.id]=MAT[p.id]||{};if(m.busy||(m.at&&Date.now()-m.at<180000))return;var S0=window.UmangServer;if(!S0||!S0.ims){m.err='The Inventory connection needs the connected database service.';return;}
 m.busy=1;S0.ims({cmd:'project',id:p.id}).then(function(d){m.d=d;m.err='';},function(e){m.err=(e&&(e.msg||e.message))||'The Inventory system could not be read.';}).then(function(){m.busy=0;m.at=Date.now();if(P.cur===KEY)U.paint();});}
U.act('ps-again',function(){var m=MAT[S.id];if(m)m.at=0;U.paint();});
U.act('ps-tab',function(k){S.tab=k;U.st().q='';U.paint();});
U.act('ps-proj',function(sel){var e=document.getElementById('ps-proj');S.id=e?e.value:'';U.st().q='';U.paint();});
function n0(k){return[function(r){return U.num(r[k]);},'numcell'];}function t0(k,c){return[function(r){return E(r[k]);},c];}
function cash(k){return[function(r){return r[k]==null?'<span class="dim">Not priced</span>':U.money(r[k]);},'numcell nowrap'];}
function cols(p,tab){var B=[['Project No.',function(){return'<b class="nowrap">'+E(p.no)+'</b>';}],['Job No.',function(r){return r.jno?'<span class="nowrap">'+E(r.jno)+'</span>':'';}],['Client Name',function(){return E(U.nm('customers',p.customer_id));}]],
 c=function(h,x){return[h].concat(x);},date=function(r){return U.dmy(r.date);},I=[c('Item',t0('item','strong')),c('Description',t0('desc'))],M=[c('Material Item',t0('item','strong')),c('Description',t0('desc'))],st=['Status',function(r){return pill(r.st);}],wm=money('outsource'),qm=money('quotations');
 if(tab==='items')return B.concat(I,[c('Part',t0('part')),c('Size',t0('size')),c('Qty',n0('qty')),c('Ready',n0('ready')),c('QC Passed',n0('passed')),c('Delivered',n0('sent')),c('Pending',n0('left')),st]);
 if(tab==='parts')return B.concat(I,[c('Part',t0('part')),c('Details',t0('note')),c('Size',t0('size')),c('Qty',n0('qty')),c('Pieces',n0('pcs')),c('Step',t0('step')),['Assigned To',function(r){return E(r.who)||'<span class="dim">Not assigned</span>';}],c('Done',n0('done')),st]);
 if(tab==='orders')return B.concat([['Work Order No.',function(r){return'<b class="nowrap">'+E(r.no)+'</b>';}],['Date',date],c('Vendor',t0('vendor')),c('Work',t0('work'))],I,[c('Part',t0('part')),c('Qty',n0('qty')),c('Done',n0('done'))],wm?[c('Amount with GST',cash('amt'))]:[],[st],wm?[['PDF',function(r){return'<button type="button" class="mv-btn ghost sm" data-a="wo-pdf" data-id="'+E(r.id)+'">PDF</button>';},'act']]:[]);
 if(tab==='issue')return B.concat([['Issue No.',function(r){return'<b class="nowrap">'+E(r.no)+'</b>';}],['Date',date],c('Request No.',t0('req')),c('Store',t0('store')),c('Issued To',t0('to'))],M,[c('Issued Qty',n0('qty')),c('Unit',t0('unit'))]);
 if(tab==='ret')return B.concat([['Return No.',function(r){return'<b class="nowrap">'+E(r.no)+'</b>';}],['Date',date],c('Store',t0('store')),c('Returned By',t0('to')),c('Received By',t0('by'))],M,[c('Returned Qty',n0('qty')),c('Unit',t0('unit'))]);
 if(tab==='used')return B.concat(M,[c('Issued Qty',n0('iss')),c('Returned Qty',n0('ret')),['Consumed Qty',function(r){return'<b>'+U.num(r.used)+'</b>';},'numcell'],c('Unit',t0('unit'))]);
 return B.concat([['Quotation No.',function(r){return'<b class="nowrap">'+(E(r.no)||'Not prepared')+'</b>';}]],I,[c('Size',t0('size')),['Qty',function(r){return r.qty;},'numcell'],c('Unit',t0('uom'))],qm?[c('Rate',cash('rate')),c('Amount',cash('base')),c('GST',cash('gst')),c('Total',cash('amt'))]:[],[st]);}
var EMPTY={items:'No job yet.',parts:'No parts yet.',orders:'No Work Order yet.',issue:'No material issued.',ret:'No material returned.',used:'No material consumed.',quote:'No quotation items.'};
function fact(l,v){return'<div class="ld-field"><span>'+l+'</span><b>'+(v||'—')+'</b></div>';}
U.page(KEY,function(){
 if(!J.base(['work_orders','installations','recce','designs','leads',U.m('vendors'),U.m('users')]))return U.loading;
 var st=U.st(),p=S.id?U.get('projects',S.id):null,list=U.rows('projects').slice().sort(function(a,b){return String(b.fy||'').localeCompare(String(a.fy||''))||num(b.seq)-num(a.seq);});
 var h='<section class="ld-card"><label class="ps-pick" for="ps-proj"><b>Select Project</b><select id="ps-proj" data-onchange="ps-proj"><option value="">Choose a project</option>'+list.map(function(x){return'<option value="'+E(x.id)+'"'+(p&&x.id===p.id?' selected':'')+'>'+E(x.no+' · '+U.nm('customers',x.customer_id))+'</option>';}).join('')+'</select></label>'
  +(p?'<div class="ld-grid ps-facts">'+fact('Customer',E(U.nm('customers',p.customer_id)))+fact('Project Date',U.dmy(p.date))+fact('Target Date',U.dmy(p.due))+fact('Project Owner',E(U.user(p.owner)))+fact('Project Controller',E(U.user(p.controller)))+fact('Status',pill(p.status))+'</div>':'')+'</section>';
 if(!p)return h+U.empty('Choose a project','Its jobs, Work Orders, material and quotation items are shown here.');
 if(!U._look)load(p);var m=MAT[p.id]||{},R={};TABS.forEach(function(t){R[t[0]]=ROWS[t[0]](p);});
 h+='<div class="ps-tabs">'+TABS.map(function(t){var wait=MATERIAL[t[0]]&&!m.d;return'<button type="button" data-a="ps-tab" data-id="'+t[0]+'" aria-pressed="'+(S.tab===t[0])+'"><span>'+t[1]+'</span><b>'+(wait?(m.err?'!':'…'):R[t[0]].length)+'</b></button>';}).join('')+'</div>';
 if(MATERIAL[S.tab]){if(!m.d)return h+(m.err?'<div class="mv-note warn"><p>'+E(m.err)+'</p><p><button type="button" class="mv-btn primary" data-a="ps-again" data-id="">Try again</button></p></div>':'<p class="mv-note">Loading material from the Inventory system…</p>');
  if(!m.d.known)h+='<div class="mv-note warn"><p>The Inventory system has no project named <b>'+E(p.no)+'</b>. '+(m.d.issues.length?'Only material issued on a requisition from this app is shown; returns are not.':'So its material can’t be shown.')+' Name the project there with this number.</p></div>';}
 var C=cols(p,S.tab),rows=R[S.tab].filter(function(r){return U.match(st,[p.no,r.jno,r.no,r.item,r.desc,r.part].join(' '),'',r);});
 return h+U.bar(st,[],false)+U.table(C,rows,null,EMPTY[S.tab])+U.count(rows.length,'row');
});
})();
