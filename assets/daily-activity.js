(function(){'use strict';
/* Projects > Daily Activity (owner, 02/01/2027: "Below Project Summary Create view - Daily Activity. Here i want by default select date from to"): everything done in the projects on the
   chosen dates, newest first. Both dates are today when it opens. Only to look: it is read from the date, time and person every entry already carries, so past days work too.
   The day is the day of entry, not a date picked for another day. No amounts. Changes of an entry, leads without a project, follow-ups and bills are not in it. */
var U=window.U;if(!U||!U.PJ)return;var J=U.PJ,E=U.esc,KEY='projects.daily-activity',num=function(v){return Number(v)||0;},q3=function(v){return Math.round(num(v)*1000)/1000;};
/* Every step has its own small button and its own list (owner, 02/01/2027: "compact. All Step has different view - like project Create , Project sheet update like this").
   STEPS: in the order of the buttons, [step, group (only for the colour), headings of its list]: ref (the number), what, who, more, qty, due, by. What has no heading is not shown in that list. */
var STEPS=[],G={Project:'#15803d',Recce:'#c2410c',Design:'#7c3aed',Quotation:'#2563eb',Job:'#0f766e','Work Order':'#92400e',Printing:'#0369a1',Laser:'#be123c',Fabrication:'#475569',Cutting:'#a16207',Assembly:'#4d7c0f',QC:'#be185d',Delivery:'#4338ca',Installation:'#0e7490'};
function steps(group,base,list){list.forEach(function(x){STEPS.push([x[0],group,Object.assign({},base,x[1])]);});}
steps('Project',{more:'Reason'},[['Project Created',{who:'Project Owner',more:'Project Controller',due:'Target Date',by:'Created By'}],['Project Sheet Submitted',{who:'Project Owner',more:'Project Controller',due:'Target Date',by:'Submitted By'}],['Project Completed',{more:'Remarks',by:'Completed By'}],['Project Opened Again',{by:'Opened By'}],['Order Canceled',{by:'Canceled By'}],['Project Canceled',{by:'Canceled By'}]]);
steps('Recce',{ref:'Recce No.',qty:'Sites',more:'Remarks'},[['Recce Given',{who:'Given To',due:'Target Date',by:'Given By'}],['Recce Done',{by:'Done By'}],['Recce Site Denied',{by:'Updated By'}],['Recce Site Canceled',{by:'Updated By'}],['Recce PPT Uploaded',{qty:'',by:'PPT By'}]]);
steps('Design',{ref:'Design No.',what:'Item',qty:'Designs',more:'Remarks'},[['Design Given',{who:'Designer',due:'Due Date',by:'Given By'}],['Design Completed',{by:'Completed By'}],['Design Approved',{by:'Updated By'}],['Design Change Asked',{by:'Updated By'}],['Design Canceled',{by:'Updated By'}]]);
steps('Quotation',{ref:'Quotation No.',more:'Remarks'},[['Quotation Given',{who:'Given To',by:'Given By'}],['Quotation Prepared',{by:'Prepared By'}],['Quotation Revised',{by:'Revised By'}],['Quotation Checked',{by:'Checked By'}],['Quotation Sent',{by:'Sent By'}],['Quotation Approved',{by:'Updated By'}],['Quotation Rejected',{by:'Updated By'}],['Quotation Canceled',{by:'Canceled By'}],['Quotation Charge Added',{by:'Added By'}]]);
steps('Job',{ref:'Job No.'},[['Job Created',{what:'Items',qty:'Qty',due:'Date of Delivery',by:'Created By'}],['Job Canceled',{more:'Reason',by:'Canceled By'}]]);
steps('Work Order',{ref:'Work Order No.',who:'Vendor',what:'Work',qty:'Qty'},[['Work Order Made',{by:'Made By'}],['Work Order Canceled',{}]]);
['Printing','Laser','Fabrication','Cutting','Assembly'].forEach(stage);
steps('QC',{ref:'Job No.',what:'Item',qty:'Qty',more:'Remarks',by:'Checked By'},[['QC Passed',{}],['QC On Hold',{}]]);
steps('Delivery',{ref:'Dispatch No.'},[['Delivery Done',{who:'Mode',qty:'Qty',by:'Delivered By'}],['Receiving Copy Uploaded',{by:'Uploaded By'}]]);
steps('Installation',{ref:'Dispatch No.',what:'Item',who:'Person or Vendor',qty:'Qty'},[['Installation Given',{who:'Given To',due:'Target Date',by:'Given By'}],['Installation Done',{by:'Done By'}],['Installation PPT Uploaded',{qty:'',by:'Uploaded By'}],['Installation Certificate',{what:'',who:'',qty:'',by:'Uploaded By'}]]);
function stage(s){steps(s,{ref:'Job No.',what:'Item',qty:'Qty'},[[s+' Given',{who:'Given To',due:'Target Date',by:'Given By'}],[s+' Done',{who:'Machine or Vendor',by:'Done By'}]]);}
var QUOTE={'Pending Checking':'Prepared','Pending Sending':'Checked','Pending Approval':'Sent',Approved:'Approved',Rejected:'Rejected',Canceled:'Canceled','Charge added':'Charge Added'};
function two(n){return(n<10?'0':'')+n;}
function dayOf(at){at=String(at||'');if(at.indexOf('T')<0)return at.slice(0,10);var d=new Date(at);return isNaN(d)?at.slice(0,10):d.getFullYear()+'-'+two(d.getMonth()+1)+'-'+two(d.getDate());}
function stamp(at,date){return at&&dayOf(at)===date?at:date||'';} // a day without a time gets the time of its save, when that was on the same day
function login(id){return U.user(id)||(id?'Administrator':'');}
function some(n,one){return n+' '+one+(n===1?'':'s');}
function team(r){return r.vendor_id?U.nm('vendors',r.vendor_id):J.whoName?J.whoName(r):U.user(r.assignee);}
function item(j,lid,stage){var u=U.jobPart(j||{},lid,stage)||{},n=U.nm('items',u.item_id)||u.item||'Item';return u.part?n+' ('+u.part+')':n;}
// Work moved to somebody else later stands as a new entry (from). What was given on the first day is both together.
function given(path,a,deep){var n=num(a.qty);if((deep||0)<20)U.by(path,'from',a.id).forEach(function(c){if(c.id!==a.id&&c.rec_at!==a.rec_at)n+=given(path,c,(deep||0)+1);});return q3(n);}
function collect(from,to){
 var out=[],club={},mine={},byLead={},byQuote={},n=0;
 U.rows('projects').slice().sort(function(a,b){return String(a.createdAt||'').localeCompare(String(b.createdAt||''));}).forEach(function(p){mine[p.id]=p;if(p.quotation_id)byQuote[p.quotation_id]=p;if(p.lead_id&&(!byLead[p.lead_id]||byLead[p.lead_id].status==='Canceled'&&p.status!=='Canceled'))byLead[p.lead_id]=p;});
 function proj(r){return!r?null:r.project_id?mine[r.project_id]||null:byQuote[r.id]||byLead[r.lead_id]||null;}
 // o: step, pre and ref (Job 26/27 - 1), what (item), who (machine, vendor or person), more, qty, due, by, one (word for many items saved together), txt (the details, when they are not put together from these)
 function add(p,at,make){if(!p||!at)return;var d=dayOf(at);if(!d||(from&&d<from)||(to&&d>to))return;var o=make();if(!o)return;
  var k=o.one?[p.id,o.step,o.ref,o.who,o.by,String(at).slice(0,16)].join('|'):'',c=k&&club[k];if(c){c.n++;c.qty=q3(num(c.qty)+num(o.qty));return;}
  o.p=p;o.project_id=p.id;o.customer_id=p.customer_id;o.at=at;o.day=d;o.t=at.indexOf('T')<0?new Date(d+'T00:00:00').getTime():new Date(at).getTime();o.i=n++;o.n=1;if(k)club[k]=o;out.push(o);}
 Object.keys(mine).forEach(function(id){var p=mine[id],c=p.cancel||{},oc=p.order_canceled,P=function(step,more,by,o){return function(){return Object.assign({step:step,more:more,by:by},o);};},who={who:U.user(p.owner),more:U.user(p.controller),due:p.due},done=function(x){add(p,x.at||x.date,P('Project Completed',x.remarks||'',U.user(x.by)));};
  add(p,p.rec_at||p.createdAt,P('Project Created','',login(p.rec_by),Object.assign({txt:who.more?'Controller: '+who.more:''},who)));
  if(p.sheet_submitted_at)add(p,p.sheet_submitted_at,P('Project Sheet Submitted','',p.sheet_submitted_by||'',Object.assign({txt:''},who)));
  (p.reopened||[]).forEach(function(x){if(x.completion)done(x.completion);add(p,x.at,P('Project Opened Again',x.reason||'',login(x.by)));});
  if(p.status==='Completed'&&p.completion)done(p.completion);
  if(oc)add(p,oc.at||oc.date,P('Order Canceled',oc.reason||'',U.user(oc.by)));
  if(p.status==='Canceled'&&(!oc||p.closed))add(p,p.closed?stamp(p.upd_at,p.closed.date):c.at||stamp(p.upd_at,c.date),P('Project Canceled',p.closed?p.closed.remarks||'':c.reason||'',U.user((p.closed||c).by)));});
 U.rows('recce').forEach(function(r){var p=proj(r);add(p,r.rec_at||r.createdAt,function(){return{step:'Recce Given',ref:r.no,what:some(num(r.units),'site'),who:U.user(r.assigned_to)||U.nm('vendors',r.vendor_id),qty:num(r.units),due:r.target,by:login(r.rec_by)};});
  if(r.ppt&&r.ppt.at)add(p,r.ppt.at,function(){return{step:'Recce PPT Uploaded',ref:r.no,by:U.user(r.ppt_by)||U.user(r.assigned_to)};});});
 U.rows('recce_updates').forEach(function(u){var r=U.get('recce',u.recce_id),c=num(u.completed),d=num(u.denied),x=num(u.cancel);if(c||d||x)add(proj(r),u.rec_at||u.createdAt,function(){
  return{step:c?'Recce Done':d?'Recce Site Denied':'Recce Site Canceled',ref:r.no,more:[c&&d?d+' denied':'',(c||d)&&x?x+' canceled':''].filter(Boolean).join(', '),qty:c||d||x,by:U.user(u.by)||login(u.rec_by)};});});
 U.rows('designs').forEach(function(d){add(proj(d),d.rec_at||d.assignedAt||d.createdAt,function(){return{step:'Design Given',ref:d.no,what:U.designItem(d),who:U.user(d.designer)||U.nm('vendors',d.vendor_id),qty:num(d.count),due:d.due,by:login(d.rec_by)};});});
 U.rows('design_updates').forEach(function(u){var d=U.get('designs',u.design_id),a=num(u.approved),c=num(u.completed),v=num(u.revised),x=num(u.cancel);if(a||c||v||x)add(proj(d),u.rec_at||u.createdAt,function(){
  return{step:a?'Design Approved':c?'Design Completed':v?'Design Change Asked':'Design Canceled',ref:d.no,what:U.designItem(d),more:c&&x?x+' canceled':!a&&!c?u.remarks||'':'',qty:a||c||v||x,by:U.user(u.by)||login(u.rec_by)};});});
 U.rows('quotations').forEach(function(q){var p=proj(q),h=q.history||[],has=function(s){return h.some(function(x){return x.status===s;});},Q=function(act,who,by,more){return function(){return{step:'Quotation '+act,ref:q.no||'Not prepared yet',who:who,by:by,more:more||''};};},both=q.approved_time&&q.approved_time===q.prepared_at;
  if(q.assigned_at)add(p,q.assigned_at,Q('Given',U.user(q.assigned_to),login(q.rec_by)));
  if(q.prepared_at&&!both&&!has('Pending Checking'))add(p,q.prepared_at,Q('Prepared','',U.user(q.prepared_by||q.made_by)));
  if(q.approved_time&&!has('Approved'))add(p,q.approved_time,Q('Approved','',U.user(q.approved_by)));
  h.forEach(function(x){var direct=x.at===q.prepared_at&&both;add(p,x.at||x.date,Q((direct||x.status==='Pending Checking')?(num(x.revision)?'Revised':'Prepared'):QUOTE[x.status]||x.status,'',U.user(x.by),direct?'Approved directly':''));});});
 U.rows('jobs').forEach(function(j){var p=mine[j.project_id],ref=j.no||'',l=(j.items||[]).filter(function(x){return!x.cancel;});
  add(p,j.rec_at||j.createdAt,function(){return{step:'Job Created',pre:'Job ',ref:ref,due:j.target,what:l.length===1?item(j,l[0].lid):some(l.length,'item'),qty:q3(l.reduce(function(s,x){return s+num(x.qty);},0)),by:login(j.rec_by)};});
  if(j.status==='Canceled'&&j.cancel)add(p,j.cancel.at||stamp(j.upd_at,j.cancel.date),function(){return{step:'Job Canceled',pre:'Job ',ref:ref,more:j.cancel.reason||'',by:U.user(j.cancel.by)};});});
 U.rows('job_assign').forEach(function(a){var j=U.get('jobs',a.job_id);if(!j)return;var p=mine[j.project_id],S=function(act,qty,by){return function(){return qty>0?{step:a.stage+' '+act,pre:'Job ',ref:j.no||'',due:a.target,what:item(j,a.lid,a.stage),who:team(a),qty:qty,by:by,one:'item'}:null;};};
  add(p,a.rec_at||a.assignedAt||a.createdAt,S('Given',given('job_assign',a),login(a.rec_by)));
  (a.log||[]).forEach(function(x){add(p,x.at||x.date,S('Done',q3(x.qty),U.user(x.by)));});});
 U.rows('qc').forEach(function(c){var j=U.get('jobs',c.job_id);if(!j)return;[['QC Passed',c.passed],['QC On Hold',c.hold]].forEach(function(k){if(num(k[1])>0)add(mine[j.project_id],c.rec_at||c.createdAt,function(){return{step:k[0],pre:'Job ',ref:j.no||'',what:item(j,c.lid),more:c.remarks||'',qty:q3(k[1]),by:U.user(c.by)||login(c.rec_by),one:'item'};});});});
 U.rows('dispatches').forEach(function(d){var p=mine[d.project_id],ref=d.no||'';
  add(p,d.rec_at||d.createdAt,function(){return{step:'Delivery Done',pre:'Dispatch ',ref:ref,who:(U.nm('delivery-modes',d.mode)||d.mode_type||'')+(d.party?' - '+(d.mode_type==='Outsource'?U.nm('vendors',d.party):U.user(d.party)):''),qty:q3((d.items||[]).reduce(function(s,x){return s+num(x.qty);},0)),by:U.user(d.delivered_by)||login(d.rec_by)};});
  if(d.receiving_at)add(p,d.receiving_at,function(){return{step:'Receiving Copy Uploaded',pre:'Dispatch ',ref:ref,by:U.user(d.receiving_by)||'Administrator'};});
  if(d.install_at)add(p,d.install_at,function(){return{step:'Installation Certificate',pre:'Dispatch ',ref:ref,by:U.user(d.install_by)};});});
 U.rows('installations').forEach(function(a){var p=mine[a.project_id],j=U.get('jobs',a.job_id),ref=(U.get('dispatches',a.dispatch_id)||{}).no||'',S=function(act,qty,by){return function(){return{step:'Installation '+act,pre:'Dispatch ',ref:ref,due:a.target,what:item(j,a.lid),who:team(a),qty:qty,by:by,one:'item'};};},g=given('installations',a);
  if(g>0)add(p,a.rec_at||a.createdAt,S('Given',g,login(a.rec_by)));
  (a.log||[]).forEach(function(x){if(num(x.qty)>0)add(p,x.at||x.date,S('Done',q3(x.qty),U.user(x.by)));else if(x.ppt)add(p,x.at||x.date,S('PPT Uploaded',null,U.user(x.by)));});});
 U.rows('work_orders').forEach(function(w){if(w.opening||w.status==='Draft'||!w.no)return;var of={};(w.lines||[]).forEach(function(l){var p=l.project_id?mine[l.project_id]:proj(U.get(l.kind,l.source_id||l.id));if(p)(of[p.id]=of[p.id]||[]).push(l);});
  Object.keys(of).forEach(function(id){var l=of[id],W=function(act,by){return function(){return{step:act,ref:w.no,what:some(l.length,'task'),who:U.nm('vendors',w.vendor_id),qty:q3(l.reduce(function(s,x){return s+num(x.quantity);},0)),by:by};};};
   add(mine[id],w.createdAt||w.date,W('Work Order Made',w.prepared_by||login(w.created_by)));if(w.cancelled_at)add(mine[id],w.cancelled_at,W('Work Order Canceled',''));});});
 return out.sort(function(a,b){return b.t-a.t||b.i-a.i;});
}
function sum(r){return r.n>1?some(r.n,r.one):r.what;}
function details(r){return r.txt!=null?r.txt:[(r.pre||'')+(r.ref||''),sum(r),r.who,r.more].filter(function(x){return x&&x.trim();}).join(' · ');}
var BASE=[['Date & Time',function(r){return'<span class="nowrap">'+U.dmyt(r.at)+'</span>';}],['Project No.',function(r){return'<b class="nowrap">'+E(r.p.no)+'</b>';}],['Client Name',function(r){return E(U.nm('customers',r.customer_id));}]],QTY=function(r){return r.qty==null?'':U.num(r.qty);};
function cols(step,rows){
 if(!step)return BASE.concat([['Step',function(r){return'<b class="nowrap">'+E(r.step)+'</b>';}],['Details',function(r){return E(details(r));}],['Qty',QTY,'numcell'],['Done By',function(r){return E(r.by);}]]);
 var H=STEPS.find(function(x){return x[0]===step;})[2],out=[],has=function(k){return H[k]&&rows.some(function(r){return r[k];});};
 if(H.ref)out.push([H.ref,function(r){return'<b class="nowrap">'+E(r.ref)+'</b>';}]);if(H.what)out.push([H.what,function(r){return E(sum(r));}]);if(H.who)out.push([H.who,function(r){return E(r.who);}]);
 if(has('more'))out.push([H.more,function(r){return E(r.more);}]);if(H.qty)out.push([H.qty,QTY,'numcell']);if(has('due'))out.push([H.due,function(r){return'<span class="nowrap">'+U.dmy(r.due)+'</span>';}]);if(H.by)out.push([H.by,function(r){return E(r.by);}]);
 return BASE.concat(out);}
U.act('da-tab',function(k){U.st().step=k;U.paint();});
U.page(KEY,function(){
 if(!J.base(['leads','recce','recce_updates','designs','design_updates','installations','work_orders',U.m('vendors'),U.m('machines'),U.m('users'),U.m('delivery-modes')]))return U.loading;
 var st=U.st(),T=U.today();
 // both dates are today at the start, after Clear, and on the next day when nobody chose another date
 if(st.from===undefined||(st.day&&st.day!==T&&st.from===st.day&&st.to===st.day)){st.from=st.to=T;st.day=T;}
 if(st.from>'2000'&&st.to>'2000'&&st.from>st.to){if(st.from!==st.was)st.to=st.from;else st.from=st.to;}st.was=st.from; // From after To: the other one follows
 var all=collect(st.from,st.to),people=U.fopts(st,'who',all,function(r){return r.by;},function(x){return x;});if(st.who)all=all.filter(function(r){return r.by===st.who;});
 var n={};all.forEach(function(r){n[r.step]=(n[r.step]||0)+1;});if(st.step&&!n[st.step])st.step='';
 // a step that is not in the list above, for example a new one of the Job Steps master, comes at the end
 Object.keys(n).forEach(function(k){if(STEPS.some(function(x){return x[0]===k;}))return;var m=k.match(/^(.+) (Given|Done)$/);if(m)stage(m[1]);else steps('',{},[[k,{ref:'No.',what:'Item',more:'Remarks',by:'Done By'}]]);});
 var mine=st.step?all.filter(function(r){return r.step===st.step;}):all,C=cols(st.step,mine),rows=mine.filter(function(r){return U.match(st,[r.p.no,r.step,details(r),r.by].join(' '),r.day,r);});
 var date=function(k,t){return'<label><b>'+t+'</b><input type="date" data-uf="'+k+'" id="uf-'+k+'" value="'+E(st[k]||'')+'"></label>';},tile=function(k,c,q){return'<button type="button" data-a="da-tab" data-id="'+E(k)+'" aria-pressed="'+((st.step||'')===k)+'" style="--k:'+(c||'#334155')+'"><span>'+E(k||'All')+'</span><b>'+q+'</b></button>';};
 return'<div class="da-page">'+U.bar(st,[{k:'who',label:'Done By',first:'All people',opts:people}],false,'<div class="da-dates">'+date('from','From')+date('to','To')+'</div>')
  +'<div class="da-steps" role="group" aria-label="Steps">'+tile('','',all.length)+STEPS.filter(function(x){return n[x[0]];}).map(function(x){return tile(x[0],G[x[1]],n[x[0]]);}).join('')+'</div>'
  +U.table(C,rows,null,'No activity on these dates.')+U.count(rows.length,'activity','activities')+'</div>';
});
})();
