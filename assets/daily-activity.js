(function(){'use strict';
/* Projects > Daily Activity (owner, 02/01/2027: "Below Project Summary Create view - Daily Activity. Here i want by default select date from to"): everything done in the projects on the
   chosen dates, newest first. Both dates are today when it opens. Only to look: it is read from the date, time and person every entry already carries, so past days work too.
   The day is the day of entry, not a date picked for another day. No amounts. Changes of an entry, leads without a project, follow-ups and bills are not in it. */
var U=window.U;if(!U||!U.PJ)return;var J=U.PJ,E=U.esc,KEY='projects.daily-activity',num=function(v){return Number(v)||0;},q3=function(v){return Math.round(num(v)*1000)/1000;};
var DEPT=['Project','Recce','Design','Quotation','Job','Work Order','Printing','Laser','Fabrication','Cutting','Assembly','Quality Check','Delivery','Installation'];
var QUOTE={'Pending Checking':'Prepared','Pending Sending':'Checked','Pending Approval':'Sent to client',Approved:'Approved',Rejected:'Rejected',Canceled:'Canceled','Charge added':'Charge added'};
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
 // o: dept, act, ref, what (item), who (machine, vendor or person), more, qty, by, one (word for many items saved together)
 function add(p,at,make){if(!p||!at)return;var d=dayOf(at);if(!d||(from&&d<from)||(to&&d>to))return;var o=make();if(!o)return;
  var k=o.one?[p.id,o.dept,o.act,o.ref,o.who,o.by,String(at).slice(0,16)].join('|'):'',c=k&&club[k];if(c){c.n++;c.qty=q3(num(c.qty)+num(o.qty));return;}
  o.p=p;o.project_id=p.id;o.customer_id=p.customer_id;o.at=at;o.day=d;o.t=at.indexOf('T')<0?new Date(d+'T00:00:00').getTime():new Date(at).getTime();o.i=n++;o.n=1;if(k)club[k]=o;out.push(o);}
 Object.keys(mine).forEach(function(id){var p=mine[id],c=p.cancel||{},oc=p.order_canceled,P=function(act,more,by){return function(){return{dept:'Project',act:act,more:more,by:by};};},done=function(x){add(p,x.at||x.date,P('Project completed','',U.user(x.by)));};
  add(p,p.rec_at||p.createdAt,P('Project created',p.controller&&U.user(p.controller)?'Controller: '+U.user(p.controller):'',login(p.rec_by)));
  if(p.sheet_submitted_at)add(p,p.sheet_submitted_at,P('Sheet submitted','',p.sheet_submitted_by||''));
  (p.reopened||[]).forEach(function(x){if(x.completion)done(x.completion);add(p,x.at,P('Opened again',x.reason||'',login(x.by)));});
  if(p.status==='Completed'&&p.completion)done(p.completion);
  if(oc)add(p,oc.at||oc.date,P('Order canceled',oc.reason||'',U.user(oc.by)));
  if(p.status==='Canceled'&&(!oc||p.closed))add(p,p.closed?stamp(p.upd_at,p.closed.date):c.at||stamp(p.upd_at,c.date),P('Project canceled',p.closed?p.closed.remarks||'':c.reason||'',U.user((p.closed||c).by)));});
 U.rows('recce').forEach(function(r){var p=proj(r);add(p,r.rec_at||r.createdAt,function(){return{dept:'Recce',act:'Work given',ref:r.no,what:some(num(r.units),'site'),who:U.user(r.assigned_to)||U.nm('vendors',r.vendor_id),qty:num(r.units),by:login(r.rec_by)};});
  if(r.ppt&&r.ppt.at)add(p,r.ppt.at,function(){return{dept:'Recce',act:'PPT uploaded',ref:r.no,by:U.user(r.ppt_by)||U.user(r.assigned_to)};});});
 U.rows('recce_updates').forEach(function(u){var r=U.get('recce',u.recce_id),c=num(u.completed),d=num(u.denied),x=num(u.cancel);if(c||d||x)add(proj(r),u.rec_at||u.createdAt,function(){
  return{dept:'Recce',act:c?'Recce done':d?'Site denied':'Site canceled',ref:r.no,more:[c&&d?d+' denied':'',(c||d)&&x?x+' canceled':''].filter(Boolean).join(', '),qty:c||d||x,by:U.user(u.by)||login(u.rec_by)};});});
 U.rows('designs').forEach(function(d){add(proj(d),d.rec_at||d.assignedAt||d.createdAt,function(){return{dept:'Design',act:'Work given',ref:d.no,what:U.designItem(d),who:U.user(d.designer)||U.nm('vendors',d.vendor_id),qty:num(d.count),by:login(d.rec_by)};});});
 U.rows('design_updates').forEach(function(u){var d=U.get('designs',u.design_id),a=num(u.approved),c=num(u.completed),v=num(u.revised),x=num(u.cancel);if(a||c||v||x)add(proj(d),u.rec_at||u.createdAt,function(){
  return{dept:'Design',act:a?'Approved by client':c?'Design completed':v?'Change asked by client':'Design canceled',ref:d.no,what:U.designItem(d),more:c&&x?x+' canceled':'',qty:a||c||v||x,by:U.user(u.by)||login(u.rec_by)};});});
 U.rows('quotations').forEach(function(q){var p=proj(q),h=q.history||[],has=function(s){return h.some(function(x){return x.status===s;});},Q=function(act,who,by){return function(){return{dept:'Quotation',act:act,ref:q.no||'Not prepared yet',who:who,by:by};};},both=q.approved_time&&q.approved_time===q.prepared_at;
  if(q.assigned_at)add(p,q.assigned_at,Q('Work given',U.user(q.assigned_to),login(q.rec_by)));
  if(q.prepared_at&&!both&&!has('Pending Checking'))add(p,q.prepared_at,Q('Prepared','',U.user(q.prepared_by||q.made_by)));
  if(q.approved_time&&!has('Approved'))add(p,q.approved_time,Q('Approved','',U.user(q.approved_by)));
  h.forEach(function(x){add(p,x.at||x.date,Q(x.at===q.prepared_at&&both?(num(x.revision)?'Revised and approved':'Prepared and approved'):x.status==='Pending Checking'&&num(x.revision)?'Revised':QUOTE[x.status]||x.status,'',U.user(x.by)));});});
 U.rows('jobs').forEach(function(j){var p=mine[j.project_id],ref='Job '+(j.no||''),l=(j.items||[]).filter(function(x){return!x.cancel;});
  add(p,j.rec_at||j.createdAt,function(){return{dept:'Job',act:'Job created',ref:ref,what:l.length===1?item(j,l[0].lid):some(l.length,'item'),qty:q3(l.reduce(function(s,x){return s+num(x.qty);},0)),by:login(j.rec_by)};});
  if(j.status==='Canceled'&&j.cancel)add(p,j.cancel.at||stamp(j.upd_at,j.cancel.date),function(){return{dept:'Job',act:'Job canceled',ref:ref,more:j.cancel.reason||'',by:U.user(j.cancel.by)};});});
 U.rows('job_assign').forEach(function(a){var j=U.get('jobs',a.job_id);if(!j)return;var p=mine[j.project_id],S=function(act,qty,by){return function(){return qty>0?{dept:a.stage,act:act,ref:'Job '+(j.no||''),what:item(j,a.lid,a.stage),who:team(a),qty:qty,by:by,one:'item'}:null;};};
  add(p,a.rec_at||a.assignedAt||a.createdAt,S('Work given',given('job_assign',a),login(a.rec_by)));
  (a.log||[]).forEach(function(x){add(p,x.at||x.date,S('Work done',q3(x.qty),U.user(x.by)));});});
 U.rows('qc').forEach(function(c){var j=U.get('jobs',c.job_id);if(!j)return;[['Passed',c.passed],['On hold',c.hold]].forEach(function(k){if(num(k[1])>0)add(mine[j.project_id],c.rec_at||c.createdAt,function(){return{dept:'Quality Check',act:k[0],ref:'Job '+(j.no||''),what:item(j,c.lid),qty:q3(k[1]),by:U.user(c.by)||login(c.rec_by),one:'item'};});});});
 U.rows('dispatches').forEach(function(d){var p=mine[d.project_id],ref='Dispatch '+(d.no||'');
  add(p,d.rec_at||d.createdAt,function(){return{dept:'Delivery',act:'Delivered',ref:ref,who:(U.nm('delivery-modes',d.mode)||d.mode_type||'')+(d.party?' - '+(d.mode_type==='Outsource'?U.nm('vendors',d.party):U.user(d.party)):''),qty:q3((d.items||[]).reduce(function(s,x){return s+num(x.qty);},0)),by:U.user(d.delivered_by)||login(d.rec_by)};});
  if(d.receiving_at)add(p,d.receiving_at,function(){return{dept:'Delivery',act:'Receiving copy uploaded',ref:ref,by:U.user(d.receiving_by)||'Administrator'};});
  if(d.install_at)add(p,d.install_at,function(){return{dept:'Installation',act:'Certificate uploaded',ref:ref,by:U.user(d.install_by)};});});
 U.rows('installations').forEach(function(a){var p=mine[a.project_id],j=U.get('jobs',a.job_id),ref='Dispatch '+((U.get('dispatches',a.dispatch_id)||{}).no||''),S=function(act,qty,by){return function(){return{dept:'Installation',act:act,ref:ref,what:item(j,a.lid),who:team(a),qty:qty,by:by,one:'item'};};},g=given('installations',a);
  if(g>0)add(p,a.rec_at||a.createdAt,S('Work given',g,login(a.rec_by)));
  (a.log||[]).forEach(function(x){if(num(x.qty)>0)add(p,x.at||x.date,S('Installed',q3(x.qty),U.user(x.by)));else if(x.ppt)add(p,x.at||x.date,S('PPT uploaded',null,U.user(x.by)));});});
 U.rows('work_orders').forEach(function(w){if(w.opening||w.status==='Draft'||!w.no)return;var of={};(w.lines||[]).forEach(function(l){var p=l.project_id?mine[l.project_id]:proj(U.get(l.kind,l.source_id||l.id));if(p)(of[p.id]=of[p.id]||[]).push(l);});
  Object.keys(of).forEach(function(id){var l=of[id],W=function(act,by){return function(){return{dept:'Work Order',act:act,ref:w.no,what:some(l.length,'task'),who:U.nm('vendors',w.vendor_id),qty:q3(l.reduce(function(s,x){return s+num(x.quantity);},0)),by:by};};};
   add(mine[id],w.createdAt||w.date,W('Work Order made',w.prepared_by||login(w.created_by)));if(w.cancelled_at)add(mine[id],w.cancelled_at,W('Work Order canceled',''));});});
 return out.sort(function(a,b){return b.t-a.t||b.i-a.i;});
}
function details(r){return[r.ref,r.n>1?some(r.n,r.one):r.what,r.who,r.more].filter(Boolean).join(' · ');}
var COLS=[['Date & Time',function(r){return'<span class="nowrap">'+U.dmyt(r.at)+'</span>';}],['Project No.',function(r){return'<b class="nowrap">'+E(r.p.no)+'</b>';}],['Client Name',function(r){return E(U.nm('customers',r.customer_id));}],['Department',function(r){return'<span class="nowrap">'+E(r.dept)+'</span>';}],['Activity',function(r){return'<b>'+E(r.act)+'</b>';}],['Details',function(r){return E(details(r));}],['Qty',function(r){return r.qty==null?'':U.num(r.qty);},'numcell'],['Done By',function(r){return E(r.by);}]];
U.act('da-tab',function(k){U.st().dept=k;U.paint();});
U.page(KEY,function(){
 if(!J.base(['leads','recce','recce_updates','designs','design_updates','installations','work_orders',U.m('vendors'),U.m('machines'),U.m('users'),U.m('delivery-modes')]))return U.loading;
 var st=U.st(),T=U.today();
 // both dates are today at the start, after Clear, and on the next day when nobody chose another date
 if(st.from===undefined||(st.day&&st.day!==T&&st.from===st.day&&st.to===st.day)){st.from=st.to=T;st.day=T;}
 if(st.from>'2000'&&st.to>'2000'&&st.from>st.to){if(st.from!==st.was)st.to=st.from;else st.from=st.to;}st.was=st.from; // From after To: the other one follows
 var all=collect(st.from,st.to),people=U.fopts(st,'who',all,function(r){return r.by;},function(x){return x;});if(st.who)all=all.filter(function(r){return r.by===st.who;});
 var n={};all.forEach(function(r){n[r.dept]=(n[r.dept]||0)+1;});if(st.dept&&!n[st.dept])st.dept='';
 var tabs=DEPT.concat(Object.keys(n).filter(function(k){return DEPT.indexOf(k)<0;})).filter(function(k){return n[k];}),rows=all.filter(function(r){return(!st.dept||r.dept===st.dept)&&U.match(st,[r.p.no,r.dept,r.act,details(r),r.by].join(' '),r.day,r);});
 return'<section class="ld-card da-dates"><label><b>From</b><input type="date" data-uf="from" id="uf-from" value="'+E(st.from||'')+'"></label><label><b>To</b><input type="date" data-uf="to" id="uf-to" value="'+E(st.to||'')+'"></label></section>'
  +'<div class="ps-tabs">'+['' ].concat(tabs).map(function(k){return'<button type="button" data-a="da-tab" data-id="'+E(k)+'" aria-pressed="'+((st.dept||'')===k)+'"><span>'+E(k||'All')+'</span><b>'+(k?n[k]:all.length)+'</b></button>';}).join('')+'</div>'
  +U.bar(st,[{k:'who',label:'Done By',first:'All people',opts:people}],false)+U.table(COLS,rows,null,'No activity on these dates.')+U.count(rows.length,'activity','activities');
});
})();
