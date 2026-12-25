/* Designs in rows. One design record can hold many designs, one in each row (d.lines): k (its number), item_id, description (the words of the client), location, width, height, uom, qty and
   st: '' pending design, completed (waits for the client), approved, canceled. rv counts the revisions (R1, R2 …), ok is the approval entry the row belongs to, at / by / note are its last change.
   A design given before this has no rows; it keeps the older screens and popups in index.html.
   Rows are typed, or filled from an Excel or CSV sheet. A description that is no item of ours is matched once for all its rows.
   The status changes only through step(): one design_updates entry that names the rows. The server changes the design in the same save (designStep in api/index.php). */
(function(){'use strict';
var U=window.U,P=U.P,E=U.esc,FK='design.add',UNITS=['Foot','Inch','cm','Metre'],MAX=1000;
var num=function(v){return Number(v)||0;},txt=function(v){return String(v==null?'':v).trim();},key=function(v){return txt(v).toLowerCase().replace(/\s+/g,' ');},q3=function(v){return Math.round(num(v)*1000)/1000;};
var pl=function(n,w){return U.num(n)+' '+w+(n===1?'':'s');};
var ST={'':['Pending Design','p'],completed:['Pending Client Approval','c'],approved:['Client Approved','a'],canceled:['Canceled','x']},ORDER=['','completed','approved','canceled'];
var FROM={completed:[''],approved:['completed'],revised:['completed','approved'],canceled:['','completed','approved']};
function on(d){return!!(d&&Array.isArray(d.lines)&&d.lines.length);}
function st(l){return l.st||'';}
function allow(s,k){return!window.UmangAuth||!window.UmangAuth.allow||window.UmangAuth.allow(s,k);}
/* Item Name of a design comes from the Part Names master only (owner, 25/12/2026). A row also keeps the name itself (item), so the lists do not have to load thousands of names.
   Rows saved before that have an item of the Items master and keep it. */
function look(id){return U.nm('items',id);}
function iname(id){return look(id)||'Item';}
function rname(l){return look(l.item_id)||l.item||'Item';}
function partItems(cur){return U.goods(cur).map(function(x){return{id:x.id,name:x.name};});}
function names(ls){var o=[];ls.forEach(function(l){var n=rname(l);if(o.indexOf(n)<0)o.push(n);});return o;}
function short(ls){var n=names(ls);return n.length>2?n[0]+' + '+(n.length-1)+' more':n.join(', ');}
function live(d){return d.lines.filter(function(l){return l.st!=='canceled';});}
/* The numbers of a design from its rows. The server works them out again on every save. */
function numbers(ls,status){var c={completed:0,cancel:0,approved:0},q=0,it={};ls.forEach(function(l){if(l.st==='canceled'){c.cancel++;return;}q+=num(l.qty);it[l.item_id]=1;if(l.st)c.completed++;if(l.st==='approved')c.approved++;});
 var ids=Object.keys(it);return{count:ls.length,done:c,job_qty:q3(q),item_id:ids.length===1?ids[0]:'',uom:'',status:status==='Canceled'?status:ls.length>c.completed+c.cancel?'In Progress':c.completed>c.approved?'Pending Approval':'Completed'};}
var KEEP=['k','item_id','item','description','location','width','height','qty','uom','sh','st','ok','rv','at','by','note'];
function body(rows,seq,status){seq=num(seq);rows.forEach(function(r){seq=Math.max(seq,num(r.k));});
 var ls=rows.map(function(r){var o={};KEEP.forEach(function(k){if(r[k]!=null&&r[k]!=='')o[k]=r[k];});['width','height'].forEach(function(k){o[k]=num(r[k])>0?q3(r[k]):'';});o.qty=q3(r.qty);if(o.width==='')delete o.uom;o.description=txt(r.description);o.location=txt(r.location);var nm=look(o.item_id);if(nm)o.item=nm;o.k=String(o.k||++seq);return o;});
 return Object.assign({lines:ls,line_seq:seq},numbers(ls,status));}
function step(d,what,ks,v){var b={design_id:d.id,kind:what==='approved'?'approval':what==='revised'?'revise':'work',step:what,lines:ks,by:v.by||'',remarks:txt(v.remarks)};b[what==='canceled'?'cancel':what]=ks.length;
 return U.add('design_updates',b).then(function(r){if(window.UmangServer)return window.UmangServer.fresh?window.UmangServer.fresh():window.UmangServer.pollNow();
  var ls=d.lines.map(function(x){if(ks.indexOf(x.k)<0)return x;var y=Object.assign({},x);delete y.st;delete y.ok;if(what==='revised')y.rv=num(y.rv)+1;else y.st=what;if(what==='approved')y.ok=r.id;y.at=U.now();y.by=b.by;y.note=b.remarks;return y;});
  return U.upd('designs',d.id,Object.assign({lines:ls},numbers(ls,d.status)));});}
// the rows of one entry: of an approval those that are still approved by it, of any other entry those it names
function ofEntry(u,d){d=d||U.get('designs',u.design_id);if(!on(d))return[];return u.kind==='approval'?d.lines.filter(function(l){return l.ok===u.id;}):d.lines.filter(function(l){return(u.lines||[]).indexOf(l.k)>=0;});}

/* ================= the form: Assign Design ================= */
function units(){var h='';UNITS.forEach(function(x){h+='<option>'+x+'</option>';});return h;}
var UOPT=units();
function blank(r){return!r.st&&!r.item_id&&!txt(r.description)&&!txt(r.location)&&!txt(r.width)&&!txt(r.height)&&!txt(r.qty);}
// Width and Height may be left empty (owner, 25/12/2026); with one of them the other and the unit are needed
function missing(r){var o=[];if(r.st)return o;if(!r.item_id)o.push('item_id');var a=num(r.width),b=num(r.height);if(a||b){if(!(a>0))o.push('width');if(!(b>0))o.push('height');if(UNITS.indexOf(r.uom)<0)o.push('uom');}if(!(num(r.qty)>0))o.push('qty');return o;}
var ASK={item_id:'choose an item',width:'enter the width',height:'enter the height',uom:'choose the unit',qty:'enter the quantity'};
function used(v){return v.rows.filter(function(r){return!blank(r);});}
function countText(n,q){return pl(n,'design')+' · '+pl(q3(q),'piece');}
function countOf(rows){var n=0,q=0;rows.forEach(function(r){if(!blank(r)&&r.st!=='canceled'){n++;q+=num(r.qty);}});return countText(n,q);}
// descriptions without an item of ours, each once, the most used first
function groups(v){var m={},o=[];v.rows.forEach(function(r){var k=key(r.description);if(r.st||r.item_id||!k)return;if(m[k])m[k].n++;else o.push(m[k]={k:k,name:txt(r.description),n:1});});return o.sort(function(a,b){return b.n-a.n;});}
function noOf(v){var top=num(v.line_seq);v.rows.forEach(function(r){top=Math.max(top,num(r.k));});return v.rows.map(function(r){return r.k?String(r.k):String(++top);});}
var BIN='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>';
// "+" beside Item Name, for designers (owner, 25/12/2026) and for a person who may add to the Part Names master (the server checks it too)
var PLUS=false;
function plus(id,what){return'<button type="button" class="sel-plus dl-plus" data-a="dl-new" data-id="'+id+'" title="Add new item" aria-label="Add new item '+E(what)+'"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>';}
function rowHtml(v,r,i,no){
 var miss=v._chk&&!blank(r)?missing(r):[],bad=function(k){return miss.indexOf(k)>=0?' aria-invalid="true"':'';},w=' for design '+no;
 if(r.st)return'<tr data-i="'+i+'" class="dl-lk"><td></td><td class="dl-n">'+no+'</td><td>'+E(r.description)+'</td><td><b>'+E(rname(r))+'</b> '+tag(r)+'</td><td>'+E(r.location)+'</td><td>'+(num(r.width)?U.num(r.width):'')+'</td><td>'+(num(r.height)?U.num(r.height):'')+'</td><td>'+E(r.uom)+'</td><td>'+U.num(r.qty)+'</td><td></td></tr>';
 return'<tr data-i="'+i+'"'+(r.item_id||blank(r)?'':' class="dl-no"')+'><td><input type="checkbox" class="dl-t" data-f="_t" aria-label="Tick design '+no+'"'+(r._t?' checked':'')+'></td><td class="dl-n">'+no+'</td>'
 +'<td>'+(r.sh?'<div class="dl-d">'+E(r.description)+'</div>':'<input type="text" data-f="description" aria-label="Design Description'+w+'" value="'+E(r.description||'')+'" data-oninput="dl-ct">')+'</td>'
 +'<td>'+(PLUS?'<div class="sel-add">':'')+'<select data-f="item_id" data-lazy="design-items" data-onchange="dl-item" aria-label="Item Name'+w+'"'+bad('item_id')+'><option value="">Choose item</option>'+(r.item_id?'<option value="'+E(r.item_id)+'" selected>'+E(rname(r))+'</option>':'')+'</select>'+(PLUS?plus('r'+i,'for design '+no)+'</div>':'')+'</td>'
 +'<td><input type="text" data-f="location" aria-label="Location'+w+'" value="'+E(r.location||'')+'" data-oninput="dl-ct"></td>'
 +['width','height'].map(function(k){return'<td><input type="number" min="0" step="any" inputmode="decimal" data-f="'+k+'" aria-label="'+(k==='width'?'Width':'Height')+w+'" value="'+E(r[k]==null?'':r[k])+'" data-oninput="dl-ct"'+bad(k)+'></td>';}).join('')
 +'<td><select data-ss="1" class="dl-u'+(r.uom?'':' ph')+'" data-f="uom" data-onchange="dl-unit" aria-label="Unit'+w+'"'+bad('uom')+'><option value="">Unit</option>'+(r.uom?UOPT.replace('<option>'+r.uom+'<','<option selected>'+r.uom+'<'):UOPT)+'</select></td>'
 +'<td><input type="number" min="0" step="any" inputmode="decimal" data-f="qty" aria-label="Quantity'+w+'" value="'+E(r.qty==null?'':r.qty)+'" data-oninput="dl-ct"'+bad('qty')+'></td>'
 +'<td><button type="button" class="qi-del dl-x" data-a="dl-del" data-id="'+i+'" aria-label="Remove design '+no+'" title="Remove">'+BIN+'</button></td></tr>';}
function extra(v){PLUS=!U.ro()&&(allow('projects','m-part-names')||U.isDesigner(U.get(U.m('users'),U.meId())));
 var no=noOf(v),g=groups(v).length,left=v.rows.filter(function(r){return!blank(r)&&!r.st&&!r.item_id;}).length,rq=' <span class="req" aria-hidden="true">*</span>';
 return'<div class="dl-wrap" id="dl-wrap"><div class="dl-head"><h3>Designs'+rq+'<span id="dl-ct">'+countOf(v.rows)+'</span></h3><div class="dl-tools">'
 +(g?'<button type="button" class="mv-btn ghost sm dl-mi" data-a="dl-match">Match Items <i>'+g+'</i></button>':'')+'<button type="button" class="mv-btn ghost sm" data-a="dl-bulk">Update Ticked Designs</button><button type="button" class="mv-btn ghost sm" data-a="dl-template">Download Template</button><button type="button" class="mv-btn ghost sm" data-a="dl-add">+ Add Row</button></div></div>'
 +'<div class="dl-scroll"><table class="mv-table qi-table dl-table"><thead><tr><th><input type="checkbox" data-onchange="dl-all" aria-label="Tick all designs"></th><th></th><th>Design Description</th><th>Item Name'+rq+'</th><th>Location</th><th>Width</th><th>Height</th><th>Unit</th><th>Quantity'+rq+'</th><th><span class="sr-only">Remove</span></th></tr></thead><tbody>'
 +v.rows.map(function(r,i){return rowHtml(v,r,i,no[i]);}).join('')+'</tbody></table></div><div class="dl-foot" role="status">'+(left?'<p class="dl-left">'+pl(left,'design')+(left===1?' has':' have')+' no item yet.</p>':'')+(v._msg?'<p class="dl-msg'+(v._bad?' bad':'')+'">'+E(v._msg)+'</p>':'')+'</div></div>';}
function readRows(fm,v){
 var w=fm.querySelector('#dl-wrap');if(w&&v.rows)w.querySelectorAll('tbody tr[data-i]').forEach(function(tr){var r=v.rows[+tr.getAttribute('data-i')];if(!r||r.st)return;tr.querySelectorAll('[data-f]').forEach(function(e){var k=e.getAttribute('data-f');r[k]=k==='_t'?e.checked:txt(e.value);});});
 if(v._src!==v.src){v._src=v.src;var old=null;v.rows.forEach(function(r){if(r._new&&!r.item_id&&key(r.description)){old=old||past(U.srcCustomer(v.src));if(old[key(r.description)])r.item_id=old[key(r.description)];}});}
 var f=v.__f_doc;if(f&&f!==v._seen){v._seen=f;if(/\.(xlsx|csv|xls)$/i.test(f.name))fill(v,f);else v._msg='';}}
function state(){return P.forms[FK];}
function readForm(){var fm=document.getElementById('u-pform'),s=state();if(!fm||!s||P.formKey!==FK)return s&&s.v;s.v=U.read(fm,P.formCfg.fields(s.v),s.v);readRows(fm,s.v);return s.v;}
function paint(){var s=document.querySelector('.dl-scroll'),y=s?s.scrollTop:0;U.paint();s=document.querySelector('.dl-scroll');if(s)s.scrollTop=y;}
var oldForm=P.pages[FK],oldFields=[
 {k:'date',label:'Date',type:'date',req:1},{k:'src',label:'Lead or Project',type:'select',req:1,live:1,opts:U.srcOpts,first:'Choose a lead or project'},
 {k:'cust',label:'Customer',type:'static',value:function(v){return E(U.nm('customers',U.srcCustomer(v.src)))||'<span class="dim">Shown after you choose</span>';}},{k:'due',label:'Due Date',type:'date',req:1},
 {k:'designer',label:'Designer',type:'select',opts:function(v){return U.designers(v&&v.designer);},first:'Choose a designer',live:1,show:function(v){return!v.vendor_id||!!v.designer;}},{k:'vendor_id',label:'Outsourced To',type:'select',live:1,show:function(v){return!v.designer;}, // one or the other: the box not used is hidden
  opts:function(){return U.mact('vendors');},first:'Choose a vendor'},
 {k:'doc',label:'Document (Excel sheet, PDF or photo)',type:'file',accept:'.xlsx,.csv,.xls,.pdf,.jpg,.jpeg,.png,.webp'},{k:'remarks',label:'Remarks',type:'textarea',wide:false}];
U.page(FK,function(){
 var s=state();if(s&&s.v._id&&!on(U.get('designs',s.v._id)))return oldForm(); // given before designs were kept in rows
 if(!U.base(['designs',U.m('items'),U.m('part-names'),U.m('designation')]))return U.loading;
 if(s&&!s.v.rows)s.v.rows=(s.v.lines||[]).map(function(l){return Object.assign({},l);});
 if(s&&!s.v.rows.length)s.v.rows=[{},{},{}];
 return U.formPage(FK,{still:1,init:function(){return{date:U.today(),rows:[{},{},{}]};},title:function(v){return v._id?'Edit Design '+((U.get('designs',v._id)||{}).no||''):'Add Design';},fields:function(){return oldFields;},extra:extra,readExtra:readRows,
  validate:function(v){v._chk=1;v._msg='';
   if(!v.designer&&!v.vendor_id)return'Choose a designer or a vendor.';if(v.designer&&v.vendor_id)return'Choose a designer or a vendor, not both.';
   if(v._busy)return'The sheet is still being read. Please wait a moment.';
   var rows=used(v),no=noOf(v),bad=[];if(!rows.length)return'Add at least one design.';if(rows.length>MAX)return'One design can have at most '+MAX+' rows. Give the rest as another design.';
   v.rows.forEach(function(r,i){if(blank(r))return;var m=missing(r);if(m.length)bad.push([no[i],m]);});if(!bad.length)return U.designSrcErr(v);
   return bad.length===1?'Design '+bad[0][0]+': '+bad[0][1].map(function(k){return ASK[k];}).join(', ')+'.':pl(bad.length,'design')+' are not complete. The boxes to fill are marked red.';},
  save:async function(v){
   var d=v._id?U.get('designs',v._id):null,b=Object.assign({date:v.date,due:v.due,designer:v.designer||'',vendor_id:v.vendor_id||'',doc:v.doc||null,remarks:v.remarks||'',source_locked:!!v.source_locked,approval_required:true},U.srcFields(v),body(used(v),d&&d.line_seq,d&&d.status));
   if(d){if(window.UmangServer)b.line_base=num(v.line_seq);await U.upd('designs',d.id,b); // the last number this form knew, so a design added by someone else meanwhile stays
    return{go:v._back||'design.in-progress',msg:'Design '+d.no+' saved.'};}
   var fy=U.fy(v.date),n=await U.seq('design-'+fy,U.maxSeq('designs','seq',function(r){return r.fy===fy;}));
   Object.assign(b,{fy:fy,seq:n,no:'DSN-'+fy+'/'+n,assignedAt:U.now()});await U.add('designs',b);
   return{go:'design.in-progress',msg:'Design '+b.no+' added with '+pl(b.count,'design')+'.'};}});});
U.act('dl-ct',function(){var w=document.getElementById('dl-wrap');if(!w)return;var n=0,q=0;w.querySelectorAll('tbody tr').forEach(function(tr){if(tr.classList.contains('dl-lk'))return;var any=false,x=0;tr.querySelectorAll('[data-f]').forEach(function(e){var k=e.getAttribute('data-f');if(k==='_t'||k==='uom')return;if(txt(e.value))any=true;if(k==='qty')x=num(e.value);});if(!any&&tr.querySelector('.dl-d'))any=true;if(any){n++;q+=x;}});
 var v=state()&&state().v;if(v)v.rows.forEach(function(r){if(r.st&&r.st!=='canceled'){n++;q+=num(r.qty);}});document.getElementById('dl-ct').textContent=countText(n,q);});
U.act('dl-unit',function(e){e.classList.toggle('ph',!e.value);if(e.value)e.removeAttribute('aria-invalid');});
U.act('dl-all',function(e){document.querySelectorAll('#dl-wrap .dl-t').forEach(function(c){c.checked=e.checked;});});
// One item chosen in a row also fills the other rows with the same description that have no item yet.
U.act('dl-item',function(e){var i=+e.closest('tr').getAttribute('data-i'),v=readForm(),r=v&&v.rows[i];if(!r)return;var k=key(r.description);if(r.item_id&&k)v.rows.forEach(function(x){if(!x.st&&!x.item_id&&key(x.description)===k)x.item_id=r.item_id;});paint();var b=document.querySelector('#dl-wrap tr[data-i="'+i+'"] .ss-btn');if(b)b.focus();});
document.addEventListener('keydown',function(e){var t=e.target;if(e.key!=='Enter'||!t.matches||!t.matches('#dl-wrap tbody input:not([type=checkbox])'))return;e.preventDefault();var tr=t.closest('tr').nextElementSibling;while(tr&&!tr.querySelector('[data-f]'))tr=tr.nextElementSibling;var n=tr&&tr.querySelector('input[data-f="'+t.getAttribute('data-f')+'"]');if(n){n.focus();n.select();}}); // Enter goes to the same box of the next design
U.act('dl-add',function(){var v=readForm();if(!v)return;var last=v.rows[v.rows.length-1]||{};v.rows.push({uom:last.uom||''});var tb=document.querySelector('#dl-wrap tbody'),i=v.rows.length-1;tb.insertAdjacentHTML('beforeend',rowHtml(v,v.rows[i],i,noOf(v)[i]));var e=tb.lastElementChild.querySelector('[data-f="description"]');e.scrollIntoView({block:'nearest'});e.focus();});
U.act('dl-del',function(i){var v=readForm();if(!v)return;v.rows.splice(+i,1);if(!v.rows.length)v.rows=[{}];paint();});
window.UmangLazy=Object.assign(window.UmangLazy||{},{'design-items':function(sel){var cur=sel.value,h='<option value="">Choose item</option>';partItems(cur).forEach(function(x){h+='<option value="'+E(x.id)+'"'+(x.id===cur?' selected':'')+'>'+E(x.name)+'</option>';});sel.innerHTML=h;}});

/* ---- close matches: words may be misspelled, in another order, or some may be missing. A word that many of our items have ("Board", "Sign") counts little.
   What is found here is only a suggestion in Match Items; nothing is filled without the person pressing Save there. ---- */
function words(s){return key(s).replace(/[^a-z0-9]+/g,' ').split(' ').filter(function(w){return w&&!/^\d+(x\d*)*(ft|feet|in|inch|cm|mm|m)?$/.test(w);}).map(function(w){return(w.length>3?w.replace(/s$/,''):w).replace(/y/g,'i').replace(/ph/g,'f');});}
function same(a,b){if(a===b)return 1;var n=a.length,m=b.length,L=Math.max(n,m);if(Math.min(n,m)<5||Math.abs(n-m)>2||(Math.min(n,m)===5&&n===m))return 0;var p=[],pp=[],i,j,c;for(j=0;j<=m;j++)p[j]=j;for(i=1;i<=n;i++){c=[i];for(j=1;j<=m;j++){c[j]=Math.min(p[j]+1,c[j-1]+1,p[j-1]+(a[i-1]===b[j-1]?0:1));if(i>1&&j>1&&a[i-1]===b[j-2]&&a[i-2]===b[j-1])c[j]=Math.min(c[j],pp[j-2]+1);}pp=p;p=c;}var s=1-p[m]/L;return s>=.74?s:0;}
function finder(){var items=partItems().map(function(x){return{id:x.id,name:x.name,w:words(x.name)};}).filter(function(x){return x.w.length;}),df={};items.forEach(function(x){x.w.forEach(function(w,i){if(x.w.indexOf(w)===i)df[w]=(df[w]||0)+1;});});
 var wt=function(w){return 1/Math.sqrt(df[w]||1);},sum=function(l){return l.reduce(function(s,w){return s+wt(w);},0);};
 return function(text){var q=words(text),qj=q.join(''),qs=sum(q);if(!q.length)return[];
  return items.map(function(x){var hit=0,back=0;x.w.forEach(function(w){var b=0;q.forEach(function(t){b=Math.max(b,same(w,t));});hit+=b*wt(w);});q.forEach(function(t){var b=0,k=t;x.w.forEach(function(w){var z=same(w,t);if(z>b){b=z;k=w;}});back+=b*wt(k);});
   var s=.65*hit/sum(x.w)+.35*Math.min(1,back/qs);if(same(qj,x.w.join(''))>=.85)s=Math.max(s,.95);return{id:x.id,name:x.name,s:s};}).sort(function(a,b){return b.s-a.s;});};}
// One telling word in common is enough if no other item comes near ("Offer Banner": Flex Banner). Two that fit equally well: no suggestion.
function guess(l){var a=l[0]?l[0].s:0,d=a-(l[1]?l[1].s:0);return(a>=.6&&d>=.04)||(a>=.42&&d>=.1)?l[0].id:'';}

/* ---- "+": a new item for our master, over the form or over Match Items ---- */
function newItem(text,done){
 var el=document.createElement('div'),ret=document.activeElement,busy=false;el.className='qa-ov dl-newit';
 el.innerHTML='<form class="qa-card" role="dialog" aria-modal="true" aria-labelledby="dl-nt" novalidate><h2 id="dl-nt">Add New Item</h2><div class="field"><label for="dl-nn">Item Name <span class="req" aria-hidden="true">*</span></label><input type="text" id="dl-nn" data-spell="1" autocomplete="off" value="'+E(text)+'"></div><p class="dl-near" hidden></p><p class="mv-form-err" role="alert" hidden></p><div class="mv-actions"><button type="submit" class="mv-btn primary">Save</button><button type="button" class="mv-btn ghost" data-x="1">Cancel</button></div></form>';
 document.body.appendChild(el);var box=el.querySelector('input'),find=finder(),near=el.querySelector('.dl-near'),err=el.querySelector('.mv-form-err');
 var hint=function(){var l=find(box.value).filter(function(x){return x.s>=.5;}).slice(0,3).map(function(x){return x.name;});near.hidden=!l.length;near.textContent=l.length?'You already have: '+l.join(', '):'';},close=function(){document.removeEventListener('keydown',keys,true);el.remove();if(ret&&document.contains(ret))ret.focus();},say=function(m){err.hidden=!m;err.textContent=m;};
 var keys=function(e){if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();if(!busy)close();}else if(e.key==='Tab'){var f=[].slice.call(el.querySelectorAll('input,button')),i=f.indexOf(document.activeElement);e.preventDefault();e.stopImmediatePropagation();f[(i+(e.shiftKey?-1:1)+f.length)%f.length].focus();}};document.addEventListener('keydown',keys,true);
 box.addEventListener('input',hint);hint();box.dispatchEvent(new Event('input',{bubbles:true}));box.focus();box.select();el.addEventListener('click',function(e){if(!busy&&e.target.closest('[data-x]'))close();});
 el.firstChild.addEventListener('submit',async function(e){e.preventDefault();e.stopPropagation();if(busy)return;var name=txt(box.value).replace(/\s+/g,' ');if(!name){say('Enter the item name.');return;}
  var hit=U.rows(U.m('part-names')).filter(function(x){return key(x.name)===key(name);})[0];if(hit&&hit.category==='Charge'){say('“'+hit.name+'” is a charge in the Part Names master. Use another name.');return;}if(hit&&hit.status==='Inactive'){say('“'+hit.name+'” is inactive in the Part Names master. Make it active there.');return;}
  busy=true;say('');var b=el.querySelector('[type=submit]');b.disabled=true;b.textContent='Saving…';
  try{var id=hit?hit.id:(await U.add(U.m('part-names'),{name:name,status:'Active'})).id;for(var i=0;i<60&&!U.get(U.m('part-names'),id);i++)await new Promise(function(r){setTimeout(r,100);});close();done(id,hit?hit.name:name);}
  catch(x){busy=false;b.disabled=false;b.textContent='Save';say(U.err(x));}});}
function choose(sel,id,name){if(!sel)return;if(![].some.call(sel.options,function(o){return o.value===id;}))sel.add(new Option(name,id));sel.value=id;sel.dispatchEvent(new Event('change',{bubbles:true}));}
U.act('dl-new',function(id,btn){var sel=document.querySelector(id[0]==='m'?'#dl-m'+id.slice(1):'#dl-wrap tr[data-i="'+id.slice(1)+'"] [data-f="item_id"]'),tr=sel&&sel.closest('tr');if(!tr)return;var d=tr.querySelector(id[0]==='m'?'td:nth-child(2) b':'[data-f="description"],.dl-d'),sq=sel.id||'';
 newItem(txt(d&&(d.value!=null?d.value:d.textContent)),function(nid,name){choose(sq?document.getElementById(sq):document.querySelector('#dl-wrap tr[data-i="'+id.slice(1)+'"] [data-f="item_id"]'),nid,name);});});

/* ---- a list over the screen: every unknown description once ---- */
U.act('dl-match',function(){var v=readForm(),g=v&&groups(v);if(!g||!g.length)return;
 match({mod:'design',groups:g,head:'Design Description',count:'Designs',sub:'Choose your item once for each description. All designs with that description are filled.',plus:PLUS,
  done:function(pick){var s=state();if(s)s.v.rows.forEach(function(r){var id=pick[key(r.description)];if(id&&!r.st&&!r.item_id)r.item_id=id;});paint();}});});
// The list itself, for designs and for the items of a quotation (assets/quote-sheet.js).
var hearing=null;function unhear(){if(hearing)document.removeEventListener('change',hearing);hearing=null;}
function match(o){var g=o.groups;U.closeModal();unhear();var pick={},auto={},find=finder(),half=Math.ceil(g.length/2),two=g.length>8,done=function(){return Object.keys(pick).filter(function(k){return pick[k];}).length;};
 g.forEach(function(x){var id=guess(find(x.name));if(id){pick[x.k]=id;auto[x.k]=1;}});
 var part=function(l,from){return'<div class="dl-mt"><table class="mv-table" data-ops-export="1"><thead><tr><th></th><th>'+E(o.head)+'</th><th class="numcell">'+E(o.count)+'</th><th>Item Name</th></tr></thead><tbody>'+l.map(function(x,i){var id=pick[x.k]||'';return'<tr'+(id?'':' class="dl-no"')+'><td class="dl-n">'+(from+i+1)+'</td><td><b>'+E(x.name)+'</b>'+(auto[x.k]?'<span class="dl-au">Close match</span>':'')+'</td><td class="numcell">'+U.num(x.n)+'</td><td>'+(o.plus?'<div class="sel-add">':'')+'<select id="dl-m'+(from+i)+'" data-mi="'+(from+i)+'" data-lazy="design-items" aria-label="Item Name for '+E(x.name)+'"><option value="">Choose item</option>'+(id?'<option value="'+E(id)+'" selected>'+E(iname(id))+'</option>':'')+'</select>'+(o.plus?plus('m'+(from+i),'for '+x.name)+'</div>':'')+'</td></tr>';}).join('')+'</tbody></table></div>';};
 var hear=function(e){var i=e.target.getAttribute&&e.target.getAttribute('data-mi');if(i==null)return;pick[g[+i].k]=e.target.value;delete auto[g[+i].k];var au=e.target.closest('tr').querySelector('.dl-au');if(au)au.remove();e.target.closest('tr').classList.toggle('dl-no',!e.target.value);var c=document.getElementById('dl-md');if(c)c.textContent=done()+' of '+g.length+' done';};
 hearing=hear;document.addEventListener('change',hear);
 U.modal({mod:o.mod,wide:1,title:'Match Items',sub:E(o.sub)+(Object.keys(auto).length?'<br>Please check the names marked <b>Close match</b> before you save.':''),v:{},fields:[],
  extra:function(){return'<div class="dl-match'+(two?' two':'')+'"><span class="dl-md" id="dl-md">'+done()+' of '+g.length+' done</span>'+(two?part(g.slice(0,half),0)+part(g.slice(half),half):part(g,0))+'</div>';},
  save:async function(){unhear();setTimeout(function(){o.done(pick);},0);return'';}});}
U.act('dl-bulk',function(){var v=readForm();if(!v)return;var t=v.rows.filter(function(r){return r._t&&!r.st;});
 if(!t.length){v._msg='Tick the designs first. Use the box on top to tick all.';v._bad=1;paint();return;}
 U.modal({mod:'design',title:'Update Ticked Designs',sub:'<b>'+pl(t.length,'design')+'</b> ticked. Fill only what should change; an empty box changes nothing.',v:{},submit:'Update',
  fields:[{k:'item_id',label:'Item Name',type:'select',opts:function(x){return partItems(x&&x.item_id);},first:'No change'},{k:'location',label:'Location',type:'text'},{k:'width',label:'Width',type:'number',min:0,step:'any'},{k:'height',label:'Height',type:'number',min:0,step:'any'},{k:'uom',label:'Unit',type:'select',opts:function(){return UNITS.map(function(x){return{id:x,name:x};});},first:'No change'},{k:'qty',label:'Quantity',type:'number',min:0,step:'any'}],
  validate:function(x){return['item_id','location','width','height','uom','qty'].some(function(k){return txt(x[k]);})?null:'Fill at least one box.';},
  save:async function(x){t.forEach(function(r){['item_id','location','width','height','uom','qty'].forEach(function(k){if(txt(x[k]))r[k]=txt(x[k]);});r._t=false;});v._msg='';setTimeout(paint,0);return'';}});});

/* ================= the sheet ================= */
var HEAD=['Design Description','Item Name','Location','Width','Height','Unit','Quantity'],
 SAMPLE=[['Main Board','Front Sign Board','Guwahati Branch','10','3','Foot','1'],['Main Board','Front Sign Board','Tezpur Branch','12','3','Foot','1'],['Glow Board Small','','Guwahati Branch','4','4','Foot','2'],['Door Sticker','','Tezpur Branch','24','18','Inch','2'],['Flex Banner','Flex Banner','','6','3','Foot','50']];
U.act('dl-template',function(){U.saveBlob(new Blob(['\ufeff'+[HEAD].concat(SAMPLE).map(function(r){return r.join(',');}).join('\r\n')+'\r\n'],{type:'text/csv;charset=utf-8'}),'Design template.csv');});
var NAMES={description:['designdescription','description','clientdescription','itemdescription','particulars','particular'],item:['itemname','item'],location:['location','branch','branchname','place','site'],width:['width','w'],height:['height','h'],uom:['unit','units','uom','sizeunit'],qty:['quantity','qty','jobquantity','nos']};
var UNIT={foot:'Foot',feet:'Foot',ft:'Foot',"'":'Foot',inch:'Inch',inches:'Inch','in':'Inch','"':'Inch',cm:'cm',cms:'cm',centimetre:'cm',centimeter:'cm',metre:'Metre',meter:'Metre',metres:'Metre',meters:'Metre',mtr:'Metre',m:'Metre'};
function decode(b){if(b[0]===0xFF&&b[1]===0xFE)return new TextDecoder('utf-16le').decode(b);if(b[0]===0xFE&&b[1]===0xFF)return new TextDecoder('utf-16be').decode(b);try{return new TextDecoder('utf-8',{fatal:true}).decode(b);}catch(e){return new TextDecoder('windows-1252').decode(b);}}
function csv(t){t=t.replace(/^\ufeff/,'');var h=t.slice(0,(t.search(/[\r\n]/)+1||t.length+1)-1),sep=[',','\t',';'].map(function(c){return[h.split(c).length,c];}).sort(function(a,b){return b[0]-a[0];})[0][1],out=[],row=[],x='',q=false;
 for(var i=0;i<t.length;i++){var c=t[i];if(q){if(c==='"'){if(t[i+1]==='"'){x+='"';i++;}else q=false;}else x+=c;}else if(c==='"'&&!x)q=true;else if(c===sep){row.push(x);x='';}else if(c==='\n'||c==='\r'){if(c==='\r'&&t[i+1]==='\n')i++;row.push(x);out.push(row);row=[];x='';}else x+=c;}
 if(x||row.length){row.push(x);out.push(row);}return out;}
/* A real Excel file is a ZIP of XML files. Only the first sheet is read. */
async function xlsx(b){
 var v=new DataView(b.buffer,b.byteOffset,b.length),e=b.length-22;while(e>=0&&v.getUint32(e,true)!==0x06054b50)e--;if(e<0)throw 0;
 var n=v.getUint16(e+10,true),p=v.getUint32(e+16,true),at={},dec=new TextDecoder();for(var i=0;i<n;i++){var nl=v.getUint16(p+28,true);at[dec.decode(b.subarray(p+46,p+46+nl))]={m:v.getUint16(p+10,true),s:v.getUint32(p+20,true),o:v.getUint32(p+42,true)};p+=46+nl+v.getUint16(p+30,true)+v.getUint16(p+32,true);}
 var get=async function(name){var f=at[name];if(!f)return null;var o=f.o+30+v.getUint16(f.o+26,true)+v.getUint16(f.o+28,true),d=b.subarray(o,o+f.s);if(f.m===8){if(typeof DecompressionStream==='undefined')throw{old:1};d=new Uint8Array(await new Response(new Blob([d]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer());}return new DOMParser().parseFromString(dec.decode(d),'application/xml');};
 var tag=function(x,t){return Array.prototype.slice.call(x.getElementsByTagNameNS('*',t));},text=function(x){return tag(x,'t').filter(function(t){return t.parentNode.localName!=='rPh';}).map(function(t){return t.textContent;}).join('');};
 var wb=await get('xl/workbook.xml'),rel=await get('xl/_rels/workbook.xml.rels'),path='xl/worksheets/sheet1.xml';
 if(wb&&rel){var sh=tag(wb,'sheet').filter(function(s){return!/hidden/i.test(s.getAttribute('state')||'');})[0]||tag(wb,'sheet')[0],id=sh&&(sh.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id')||sh.getAttribute('r:id')),r=tag(rel,'Relationship').filter(function(x){return x.getAttribute('Id')===id;})[0];if(r){var g=r.getAttribute('Target');path=g[0]==='/'?g.slice(1):'xl/'+g;}}
 var ss=await get('xl/sharedStrings.xml'),shared=ss?tag(ss,'si').map(text):[],sheet=await get(path);if(!sheet)throw 0;
 return tag(sheet,'row').map(function(row){var o=[],c=-1;tag(row,'c').forEach(function(x){var m=/^([A-Z]+)/.exec(x.getAttribute('r')||'');if(m){c=0;for(var i=0;i<m[1].length;i++)c=c*26+m[1].charCodeAt(i)-64;c--;}else c++;var t=x.getAttribute('t'),w=tag(x,'v')[0],s=w?w.textContent:'';
  o[c]=t==='s'?shared[+s]||'':t==='inlineStr'?text(x):t==='str'||t==='b'||t==='e'?(t==='e'?'':s):s===''?'':String(+(+s).toPrecision(12));});for(var i=0;i<o.length;i++)if(o[i]==null)o[i]='';return o;});}
// The row with the headings can stand below a title. Without the headings of the template the sheet is only kept as the document.
function columns(rows){for(var r=0;r<Math.min(rows.length,15);r++){var at={},n=0,sz=0;rows[r].forEach(function(c,i){var k=String(c).toLowerCase().replace(/[^a-z]/g,'');if(/^(size|dimension)/.test(k)&&k!=='sizeunit')sz=1;Object.keys(NAMES).forEach(function(f){if(at[f]==null&&NAMES[f].indexOf(k)>=0){at[f]=i;n++;}});});if((at.width!=null)===(at.height!=null)&&(at.width!=null||!sz)&&at.qty!=null&&(at.description!=null||at.item!=null))return{at:at,from:r+1};}return null;}
// "10", "1,200", and also "10 ft" or 10' : the number, and the unit if it is written with it
function unitOf(x){return UNIT[txt(x).toLowerCase().replace(/[.\s]/g,'').replace(/[’′]/g,"'").replace(/[”″]|''/g,'"')]||'';}
function number(x){var m=/^(\d[\d,]*\.?\d*|\.\d+)\s*(.*)$/.exec(txt(x));if(!m||(m[2]&&!unitOf(m[2])))return['',''];return[String(q3(m[1].replace(/,/g,''))),m[2]?unitOf(m[2]):''];}
// what this client's descriptions were matched with in earlier designs
function past(cust){var m={},ok={};partItems().forEach(function(x){ok[x.id]=1;});if(cust)U.by('designs','customer_id',cust).filter(function(d){return d.customer_id===cust&&on(d);}).sort(function(a,b){return String(a.createdAt).localeCompare(String(b.createdAt));}).forEach(function(d){d.lines.forEach(function(l){var k=key(l.description);if(k&&ok[l.item_id])m[k]=l.item_id;});});return m;}
function toRows(sheet,cust){
 var c=columns(sheet);if(!c)return null;var ours={},old=past(cust),odd={},n=0,lost=0,out=[],skip=SAMPLE.map(function(r){return r.join('|').toLowerCase();});partItems().forEach(function(x){ours[key(x.name)]=x.id;});
 sheet.slice(c.from).forEach(function(r){var g=function(f){return c.at[f]==null?'':txt(r[c.at[f]]);};if(!r.some(function(x){return txt(x);}))return;
  if(skip.indexOf([g('description'),g('item'),g('location'),g('width'),g('height'),g('uom'),g('qty')].join('|').toLowerCase())>=0)return; // the example rows of the template
  var ds=g('description'),it=g('item'),id=ours[key(it)]||'';if(!ds)ds=it;else if(it&&!id&&key(it)!==key(ds))ds+=' ('+it+')';if(!id)id=ours[key(ds)]||'';if(!id)id=old[key(ds)]||'';
  var raw=g('uom'),w=number(g('width')),h=number(g('height')),u=unitOf(raw)||(raw?'':w[1]||h[1]);if(raw&&!u){odd[raw]=1;n++;}[w,h].forEach(function(z){if(z[1]&&z[1]!==u)z[0]='';}); // a side in another unit is left to be filled by hand
  var x={sh:1,_new:1,description:ds,item_id:id,location:g('location'),width:w[0],height:h[0],uom:u,qty:number(g('qty'))[0]};if(/^(grand |sub ?-?)?total\b/i.test(ds)&&!x.width&&!x.height)return;if(!ds&&!x.width&&!x.height&&!x.qty)return;if(!x.width&&!x.height&&/[1-9]/.test(g('width')+g('height')))lost++;out.push(x);});
 return{rows:out,odd:Object.keys(odd),n:n,lost:lost};}
async function fill(v,f){
 var say=function(m,bad){var s=state();if(!s||s.v._seen!==f)return false;s.v._busy=0;s.v._msg=m;s.v._bad=bad?1:0;return s.v;};v._busy=1;v._msg='Reading '+f.name+' …';v._bad=0;
 try{
  var b=new Uint8Array(await f.arrayBuffer()),sheet;if(b[0]===0xD0&&b[1]===0xCF){if(say('This is an old Excel file (.xls), which can’t be read here. In Excel, save it as .xlsx or CSV and choose it again.',1))paint();return;}
  sheet=b[0]===0x50&&b[1]===0x4B?await xlsx(b):csv(decode(b));readForm();var cur=state()&&state().v,x=cur&&toRows(sheet,U.srcCustomer(cur.src));
  if(!x){if(say('The headings of this sheet are not those of the template, so no designs were filled. The file is only kept as the document.',1))paint();return;}
  if(!x.rows.length){if(say('No designs were found in this sheet.',1))paint();return;}
  if(x.rows.length>MAX){if(say('This sheet has '+U.num(x.rows.length)+' designs. One design can have at most '+U.num(MAX)+' rows. Please split the sheet.',1))paint();return;}
  if(!(cur=say('')))return;var have={},same=0,sig=function(r){return[key(r.description),key(r.location),num(r.width),num(r.height),r.uom,num(r.qty)].join('|');};
  cur.rows=cur.rows.filter(function(r){return!r._new&&!blank(r);});cur.rows.forEach(function(r){if(r.sh)have[sig(r)]=(have[sig(r)]||0)+1;});x.rows=x.rows.filter(function(r){var k=sig(r);if(!have[k])return true;have[k]--;same++;return false;}); // the same list given again adds only what is new
  cur.rows=cur.rows.concat(x.rows);cur._chk=0;
  cur._msg=(x.rows.length||!same?pl(x.rows.length,'design')+' filled from '+f.name+'.':'')+(same?' '+pl(same,'design')+' of this sheet '+(same===1?'is':'are')+' already here and '+(same===1?'was':'were')+' not added again.':'')+(x.odd.length?' '+pl(x.n,'design')+(x.n===1?' has':' have')+' the unit '+x.odd.slice(0,4).join(', ')+', which is not used here. Choose Foot, Inch, cm or Metre.':'');if(x.lost)cur._msg+=' The size of '+pl(x.lost,'design')+' can’t be read. Please fill it by hand.';cur._bad=x.odd.length||x.lost?1:0;paint();
 }catch(e){if(say(e&&e.old?'This browser can’t read Excel files. Save the sheet as CSV and choose it again.':'This sheet can’t be read. Save it again as .xlsx or CSV.',1))paint();}}

/* ================= one design opened: all its designs with their status ================= */
var DV=null;
function tag(l){var s=ST[st(l)];return'<span class="dl-tag '+s[1]+'">'+s[0]+'</span>'+(num(l.rv)?'<span class="dl-rv">R'+num(l.rv)+'</span>':'');}
function jobOf(l){return l.st==='approved'&&l.ok&&U.PJ&&U.PJ.lineJob?U.PJ.lineJob(l.ok)||(DV?U.PJ.lineJob('D:'+DV.id+':'+l.k):null):null;}
function mayDo(what){return!U.ro()&&allow('design',what==='approved'||what==='revised'?'client-approval':'in-progress');}
function can(l,what){return FROM[what].indexOf(st(l))>=0&&!jobOf(l);}
var ICON={completed:'<path d="m5 12 5 5L20 7"/>',approved:'<path d="M7 11v9H4v-9zM7 11l4-8a2.500 2.500 0 0 1 2.500 2.500V9H19a2 2 0 0 1 2 2.300l-1.200 7A2 2 0 0 1 17.800 20H7"/>',revised:'<path d="M4 4v6h6M4.500 10A8 8 0 1 1 4 14"/>',canceled:'<path d="M6 6l12 12M18 6 6 18"/>'};
var WORD={completed:'Design Completed',approved:'Client Approved',revised:'Revise',canceled:'Cancel'},STEPS=['completed','approved','revised','canceled'];
function ico(what,k){return'<button type="button" class="dl-ic '+what+'" data-dv="step" data-id="'+what+'|'+E(k)+'" title="'+WORD[what]+'" aria-label="'+WORD[what]+', design '+E(k)+'"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+ICON[what]+'</svg></button>';}
function find(l){return[l.k,rname(l),l.description,l.location,l.note].join(' ').toLowerCase();}
function shown(d){var q=DV.q.toLowerCase().split(/\s+/).filter(Boolean);return d.lines.filter(function(l){return(DV.tab==='*'||st(l)===DV.tab)&&(!q.length||q.every(function(w){return find(l).indexOf(w)>=0;}));});}
function closeView(){var el=document.getElementById('dl-view'),r=DV&&DV.ret;DV=null;if(el)el.remove();document.body.classList.remove('dl-open');if(r&&r.focus&&document.contains(r))r.focus();}
function view(id,tab){var d=U.get('designs',id);if(!on(d))return false;['design_updates','jobs',U.m('items')].forEach(function(c){U.watch(c);});closeView();
 DV={id:id,tab:tab==null?'*':tab,q:'',t:{},ret:document.activeElement};var el=document.createElement('div');el.id='dl-view';el.className='dl-view m-design';el.setAttribute('role','dialog');el.setAttribute('aria-modal','true');el.setAttribute('aria-label','Design');document.body.appendChild(el);document.body.classList.add('dl-open');draw();var x=el.querySelector('[data-dv="close"]');if(x)x.focus();return true;}
function off(d){return d.status==='Canceled'||!!(U.parentCanceled&&U.parentCanceled(d));}
function acts(d){return off(d)?[]:STEPS.filter(mayDo);}
function free(l){return st(l)!=='canceled'&&!jobOf(l);}
var DASH='<span class="dim">—</span>';
// name, what stands in it, class of the cell, text for Excel
var COLS=[['No.',function(l){return E(l.k);},'dl-n',function(l){return Number(l.k)||l.k;}],['Status',function(l){var j=jobOf(l);return'<span class="nowrap">'+tag(l)+'</span>'+(j?'<span class="dl-job">Job '+E(j.no)+'</span>':'');},'',function(l){return ST[st(l)][0]+(num(l.rv)?' R'+num(l.rv):'');}],['Design Description',function(l){return E(l.description);},'',function(l){return l.description||'';}],['Item Name',function(l){return E(rname(l));},'strong',function(l){return rname(l);}],['Location',function(l){return E(l.location);},'',function(l){return l.location||'';}],
 ['Size',function(l){return U.dsize(l);},'',function(l){return num(l.width)?l.width+' x '+l.height+' '+l.uom:'';}],['Quantity',function(l){return U.num(l.qty);},'numcell',function(l){return num(l.qty);}],['Remarks',function(l){return l.note?'<span class="cell-wrap">'+E(l.note)+'</span>':'';},'',function(l){return l.note||'';}],
 ['Last Update',function(l){return l.at?'<span class="nowrap">'+U.dmyt(l.at)+'</span><span class="dl-by">'+E(U.user(l.by))+'</span>':'';},'',function(l){return l.at?U.dmyt(l.at)+' '+U.user(l.by):'';}]];
function barHtml(d){
 var a=acts(d),tick=d.lines.filter(function(l){return DV.t[l.k];});
 return'<input type="search" id="dv-q" placeholder="Search" aria-label="Search designs" value="'+E(DV.q)+'"><span class="dl-say'+(DV.bad?' bad':'')+'" role="status">'+(off(d)?(d.status==='Canceled'?'This design is canceled.':'The lead or project of this design is canceled.'):tick.length?'<b>'+pl(tick.length,'design')+' ticked</b>':DV.msg?'<b class="ok">'+E(DV.msg)+'</b>':a.length?'Tick designs to change many together':'')+'</span>'
 +(a.length?'<div class="dl-vk">'+a.map(function(w){var c=tick.filter(function(l){return can(l,w);}).length;return'<button type="button" class="mv-btn '+(w==='completed'?'primary':'ghost')+' sm '+w+'" data-dv="step" data-id="'+w+'|*"'+(c?'':' disabled')+'>'+WORD[w]+(c&&c<tick.length?' ('+U.num(c)+')':'')+'</button>';}).join('')+'</div>':'');}
function draw(){
 var el=document.getElementById('dl-view'),d=DV&&U.get('designs',DV.id);if(!el||!DV)return;if(!on(d)){closeView();return;}
 var box=el.querySelector('.dl-vs'),y=box?box.scrollTop:0,q=document.activeElement&&document.activeElement.id==='dv-q'?document.activeElement.selectionStart:null,n={};ORDER.forEach(function(s){n[s]=0;});d.lines.forEach(function(l){n[st(l)]++;});
 var rows=shown(d),a=acts(d),all=rows.filter(free);
 var tile=function(k,name,c,cls){return'<button type="button" class="dl-tile '+cls+(DV.tab===k?' on':'')+'" data-dv="tab" data-id="'+k+'" aria-pressed="'+(DV.tab===k)+'"><b>'+U.num(c)+'</b><span>'+name+'</span></button>';},fact=function(t,x){return x?t+' <b>'+E(x)+'</b>':'';};
 var h='<div class="dl-card"><div class="dl-vh"><div><h2>Design '+E(d.no)+'</h2><p>'+[fact('Project',U.projNo(d.project_id)),d.project_id?'':fact('Lead',U.leadNo(d.lead_id)),'<b>'+E(U.nm('customers',d.customer_id))+'</b>',fact('Designer',U.user(d.designer)||U.nm('vendors',d.vendor_id)),fact('Due',U.dmy(d.due)),fact('Remarks',d.remarks)].filter(Boolean).join(' · ')+'</p></div>'
 +'<div class="dl-vt">'+(d.doc?U.fileLink(d.doc,'Document'):'')+'<button type="button" class="app-excel" data-dv="excel" title="Download Excel" aria-label="Download Excel">'+U.excelIcon+'</button><button type="button" class="mv-btn ghost sm" data-dv="hist">History</button>'+'<button type="button" class="icon-btn" data-dv="close" aria-label="Close" title="Close">×</button></div></div>'
 +'<div class="dl-tiles">'+tile('*','All Designs',d.lines.length,'all')+ORDER.map(function(s){return tile(s,ST[s][0],n[s],ST[s][1]);}).join('')+'</div><div class="dl-vb">'+barHtml(d)+'</div>'
 +'<div class="dl-vs"><table class="mv-table lead-table" data-ops-export="1"><thead><tr>'+(a.length?'<th class="pick"><input type="checkbox" data-dv-all="1" aria-label="Tick all designs in this list"'+(all.length&&all.every(function(l){return DV.t[l.k];})?' checked':'')+'></th>':'')+COLS.map(function(c){return'<th scope="col" class="'+c[2]+'">'+c[0]+'</th>';}).join('')+(a.length?'<th class="act">Action</th>':'')+'</tr></thead><tbody>'
 +(rows.length?rows.map(function(l){return'<tr class="'+(DV.t[l.k]?'dl-on':st(l)==='canceled'?'dl-xx':'')+'">'+(a.length?'<td class="pick">'+(free(l)?'<input type="checkbox" class="dv-t" data-k="'+E(l.k)+'" aria-label="Tick design '+E(l.k)+'"'+(DV.t[l.k]?' checked':'')+'>':'')+'</td>':'')+COLS.map(function(c){return'<td class="'+c[2]+'">'+(c[1](l)||DASH)+'</td>';}).join('')+(a.length?'<td class="act"><span class="dl-ics">'+a.filter(function(w){return can(l,w);}).map(function(w){return ico(w,l.k);}).join('')+'</span></td>':'')+'</tr>';}).join(''):'<tr><td colspan="'+(COLS.length+(a.length?2:0))+'" class="mv-nomatch">'+(DV.q?'No design matches.':'No designs here.')+'</td></tr>')+'</tbody></table></div></div>';
 el.innerHTML=h;box=el.querySelector('.dl-vs');box.scrollTop=y;if(q!=null){var s=document.getElementById('dv-q');s.focus();try{s.setSelectionRange(q,q);}catch(e){}}}
// after a tick only the bar, that row and the box on top change; a long list is not built again
function ticked(){var el=document.getElementById('dl-view'),d=U.get('designs',DV.id),free1=shown(d).filter(free);DV.msg='';DV.bad=0;el.querySelector('.dl-vb').innerHTML=barHtml(d);el.querySelectorAll('.dv-t').forEach(function(c){var o=!!DV.t[c.getAttribute('data-k')];if(c.checked!==o)c.checked=o;c.closest('tr').classList.toggle('dl-on',o);});var t=el.querySelector('[data-dv-all]');if(t)t.checked=free1.length>0&&free1.every(function(l){return DV.t[l.k];});}
function ask(what,ks){
 var d=U.get('designs',DV.id),go=d.lines.filter(function(l){return ks.indexOf(l.k)>=0&&can(l,what);}).map(function(l){return l.k;});if(!go.length)return;var rest=ks.length-go.length,one=go.length===1&&d.lines.find(function(l){return l.k===go[0];});
 var need=what==='revised'||what==='canceled',lab={completed:'Remarks',approved:'Customer Remarks',revised:'What does the client want changed?',canceled:'Why is it canceled?'}[what];
 U.modal({mod:'design',small:1,title:WORD[what],sub:(one?'Design <b>'+E(one.k)+'</b> · '+E([one.description,rname(one),one.location].filter(Boolean).join(' · ')):'<b>'+pl(go.length,'design')+'</b>')+(rest>0?'<br>'+pl(rest,'other ticked design')+' can’t get this step now.':'')+(what==='revised'?'<br>'+(one?'It goes':'They go')+' back to Pending Design.':''),
  v:{by:what==='completed'?d.designer||'':''},fields:[{k:'by',label:'Update By',type:'select',req:1,opts:function(){return U.mact('users');},first:'Choose a person'},{k:'remarks',label:lab,type:'textarea',req:need?1:0}],
  save:async function(v){await step(U.get('designs',d.id),what,go,v);if(DV){DV.t={};DV.bad=0;DV.msg=pl(go.length,'design')+{completed:' completed. Now waiting for the client’s approval.',approved:' approved by the client.',revised:' sent back to Pending Design.',canceled:' canceled.'}[what];draw();}return'';}});}
function history(){var d=U.get('designs',DV.id),W={completed:'Design Completed',approved:'Client Approved',revised:'Revise',canceled:'Canceled'},l=U.by('design_updates','design_id',d.id).filter(function(u){return u.design_id===d.id;}).sort(function(a,b){return String(b.createdAt).localeCompare(String(a.createdAt));});
 U.info('History of '+E(d.no),E(U.nm('customers',d.customer_id)),'<div class="mv-table-wrap"><table class="mv-table"><thead><tr><th>Date</th><th>Change</th><th>Designs</th><th>Design No.</th><th>Update By</th><th>Remarks</th></tr></thead><tbody>'+(l.length?l.map(function(u){var k=u.lines||[];return'<tr><td class="nowrap">'+U.dmyt(u.createdAt)+'</td><td>'+E(W[u.step]||'')+'</td><td>'+U.num(k.length)+'</td><td><span class="cell-wrap">'+E(k.length>12?k.slice(0,12).join(', ')+' …':k.join(', '))+'</span></td><td>'+E(U.user(u.by))+'</td><td><span class="cell-wrap">'+E(u.remarks)+'</span></td></tr>';}).join(''):'<tr><td colspan="6" class="mv-nomatch">No updates yet.</td></tr>')+'</tbody></table></div>','design');}
document.addEventListener('click',function(e){var el=document.getElementById('dl-view');if(!DV||!el||!el.contains(e.target))return;var b=e.target.closest('[data-dv]');if(!b||b.disabled)return;var a=b.getAttribute('data-dv'),id=b.getAttribute('data-id');
 if(a==='close')closeView();else if(a==='tab'){DV.tab=id;DV.t={};DV.msg='';draw();}else if(a==='hist')history();else if(a==='excel'){var x0=U.get('designs',DV.id);U.saveBlob(U.xlsx([COLS.map(function(c){return c[0];})].concat(shown(x0).map(function(l){return COLS.map(function(c){return c[3](l);});}))),'Design '+String(x0.no).replace(/[^\w.-]+/g,'-')+'.xlsx');}
 else if(a==='step'){var p=id.split('|');ask(p[0],p[1]==='*'?Object.keys(DV.t).filter(function(k){return DV.t[k];}):[p[1]]);}});
document.addEventListener('change',function(e){if(!DV||!e.target.closest('#dl-view'))return;var t=e.target;if(t.classList.contains('dv-t')){if(t.checked)DV.t[t.getAttribute('data-k')]=1;else delete DV.t[t.getAttribute('data-k')];ticked();}
 else if(t.hasAttribute('data-dv-all')){shown(U.get('designs',DV.id)).forEach(function(l){if(!free(l))return;if(t.checked)DV.t[l.k]=1;else delete DV.t[l.k];});ticked();}});
document.addEventListener('input',function(e){if(DV&&e.target.id==='dv-q'){DV.q=e.target.value;DV.t={};draw();}});
document.addEventListener('keydown',function(e){if(DV&&e.key==='Escape'&&!U.modalOpen()&&!document.querySelector('.ss-pop')&&!document.querySelector('.bv'))closeView();},true); // before the popup closes itself on the same key
window.addEventListener('hashchange',function(){if(DV)closeView();});
U.onChange(function(){if(DV)draw();});

/* What the other screens ask about a design with rows. waiting: one row of Pending Client Approval. */
U.DL={match:match,sheet:{xlsx:xlsx,csv:csv,decode:decode,number:number,unitOf:unitOf,key:key,txt:txt},iname:iname,on:on,UNITS:UNITS,body:body,step:step,view:view,item:function(d){return short(live(d).length?live(d):d.lines);},find:function(d){return d.lines.map(function(l){return[rname(l),l.description,l.location].join(' ');}).join(' ');},
 ofEntry:ofEntry,saidItem:function(u,d){return on(d)?short(d.lines.filter(function(l){return(u.lines||[]).indexOf(l.k)>=0;})):'';},entryItem:function(u,d){return short(ofEntry(u,d));},entryQty:function(u,d){return q3(ofEntry(u,d).reduce(function(s,l){return s+num(l.qty);},0));},approved:function(u,d){return ofEntry(u,d).length;},
 waiting:function(d){var w=d.lines.filter(function(l){return l.st==='completed';}),k=d.done||{},last=w.slice().sort(function(a,b){return String(b.at).localeCompare(String(a.at));})[0]||{};return{u:{id:'',createdAt:last.at||'',by:'',remarks:w.length===1?last.note:''},d:d,completed:num(k.completed),approved:num(k.approved),waiting:w.length};},
 word:function(u){return{completed:'Work',approved:'Client approval',revised:'Revise ('+num(u.revised)+')',canceled:'Canceled'}[u.step]||'Work';}};

var css='@media(min-width:1024px){body:has(#dl-wrap) .side,body:has(#dl-wrap) .crumb-row,body:has(#dl-wrap) .content>h1{display:none!important}body:has(#dl-wrap) #mod-view.wrap{max-width:none;padding:10px}body:has(#dl-wrap) #mod-view .shell{grid-template-columns:minmax(0,1fr)!important;gap:0}body:has(#dl-wrap) #mod-view .content{gap:0}'
+'#u-pform:has(#dl-wrap){height:calc(100vh - 20px);height:calc(100dvh - 20px);min-height:520px;box-sizing:border-box;padding:11px 18px 12px;gap:8px;position:relative}#u-pform:has(#dl-wrap)>.mv-grid{grid-template-columns:repeat(20,minmax(0,1fr));gap:7px 14px}'
+[3,6,4,3,4,4,7,9].map(function(n,i){return'#u-pform:has(#dl-wrap)>.mv-grid>.field:nth-child('+(i+1)+'){grid-column:span '+n+'}';}).join('')
+'#u-pform:has(#dl-wrap)>.mv-grid>.field:nth-child(6):nth-last-child(2){grid-column:span 8}#u-pform:has(#dl-wrap)>.mv-grid>.field:nth-child(7):last-child{grid-column:span 12}'
+'#u-pform:has(#dl-wrap)>.mv-actions{justify-content:flex-end;flex-direction:row-reverse;justify-content:flex-start}.dl-wrap{flex:1;min-height:0}.dl-scroll{flex:1;min-height:0}.dl-foot{position:absolute;left:20px;right:210px;bottom:12px;height:42px;display:flex;flex-direction:column;justify-content:center}#u-pform:has(#dl-wrap) #up_doc~.mf-hint.picked{display:none}}'
+'#u-pform:has(#dl-wrap) .field{gap:3px}#u-pform:has(#dl-wrap)>.mv-grid :is(input,.ss-btn,.static-val){min-height:38px}#u-pform:has(#dl-wrap)>.mv-grid textarea{min-height:38px;height:38px;padding:8px 11px;resize:vertical}#u-pform:has(#dl-wrap)>.mv-grid input[type=file]{padding:5px 8px}'
+'.dl-wrap{display:flex;flex-direction:column;gap:7px}.dl-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.dl-head h3{margin:0;font-size:15.5px}.dl-head h3 #dl-ct{margin-left:10px;font-size:13px;font-weight:500;color:var(--muted)}.dl-tools{display:flex;gap:8px;flex-wrap:wrap}'
+'.dl-mi{color:#b91c1c!important;border-color:#e8a3a3!important;gap:8px}.dl-mi i{font-style:normal;background:#dc2626;color:#fff;border-radius:999px;min-width:22px;height:20px;display:inline-flex;align-items:center;justify-content:center;font-size:12px;padding:0 6px;box-sizing:border-box}'
+'.dl-foot{font-size:13px;line-height:1.35}.dl-foot p{margin:0}.dl-msg{color:#166534}.dl-msg.bad{color:#92400e}.dl-left{color:#b91c1c;font-weight:600}'
+'.dl-scroll{overflow:auto;border:1px solid var(--line,var(--border));border-radius:12px;background:#fff}.dl-table.qi-table{min-width:940px;border:0}.dl-table thead th{position:sticky;top:0;z-index:2;background:#fbfaff;padding:9px 7px}.dl-table td{padding:4px 7px!important;vertical-align:middle}.dl-table .dl-n,.dl-n{color:var(--muted);text-align:center}.dl-table td:first-child,.dl-table th:first-child{width:34px;text-align:center}.dl-table td:nth-child(2){width:36px}'
+'.dl-table th:nth-child(3){width:19%}.dl-table th:nth-child(4){width:22%}.dl-table th:nth-child(5){width:19%}.dl-table th:nth-child(8){width:92px}.dl-table td:last-child{width:46px;text-align:center}.dl-d{font-size:13.5px;overflow-wrap:anywhere;padding:0 4px}.dl-table tr.dl-no td,.dl-mt tr.dl-no td{background:#fff3f2}.dl-table tr.dl-lk td{background:#f7f8fb;color:#4a5468;padding:9px 11px!important;font-size:13.5px}'
+'.mv-form .dl-table input:not([type=checkbox]),.mv-form .dl-table .ss-btn,.mv-form .dl-table select.dl-u{min-height:36px;font-size:13.5px}.dl-table select.dl-u{width:100%;border:1.5px solid var(--line,var(--border));border-radius:8px;background:#fff url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2712%27 height=%278%27 fill=%27none%27 stroke=%27%2364748b%27 stroke-width=%272%27%3E%3Cpath d=%27m1 1 5 5 5-5%27/%3E%3C/svg%3E") no-repeat right 8px center;padding:0 22px 0 9px;font-family:inherit;color:inherit;appearance:none;-webkit-appearance:none}.dl-table select.dl-u.ph{color:var(--muted)}.dl-table input[type=checkbox],.dl-view input[type=checkbox]{width:17px;height:17px;min-height:0;padding:0;accent-color:var(--c)}'
+'.dl-table [aria-invalid=true],.dl-table [aria-invalid=true]+.ss-btn{border-color:#dc2626!important;background:#fff5f5}.dl-table tr.dl-no .ss-val.ph,.dl-mt tr.dl-no .ss-val.ph{color:#b91c1c}.dl-table tr.dl-no .ss-btn,.dl-mt tr.dl-no .ss-btn{border-color:#dc2626!important}.dl-table .qi-del.dl-x{background:#dc2626!important;color:#fff!important}.dl-table .qi-del.dl-x:hover{background:#b91c1c!important}'
+'.dl-table .dl-plus,.dl-mt .dl-plus{width:32px;min-height:36px;border-radius:8px}.dl-table .sel-add,.dl-mt .sel-add{gap:6px}.dl-au{display:inline-block;margin-left:8px;font-size:12px;font-weight:600;color:#1d4ed8;background:#e8f0ff;border:1px solid #9dbcf5;border-radius:999px;padding:0 8px;white-space:nowrap}.dl-newit .qa-card{--c:var(--design,#6d28d9)}.dl-near{margin:0;font-size:13.5px;color:#92400e}'
+'#u-modal .fu-card:has(.dl-match){max-width:min(720px,96vw)}#u-modal .fu-card:has(.dl-match.two){max-width:min(1230px,96vw)}#u-modal .fu-card:has(.dl-match){position:relative;padding-bottom:16px}.dl-match{display:grid;gap:16px;align-items:start;max-height:calc(100dvh - 190px);overflow:auto}@media(min-width:900px){.dl-match.two{grid-template-columns:1fr 1fr}}.dl-md{position:absolute;top:17px;right:70px;font-weight:700;font-size:13.5px;color:#15803d;background:#e6f7ec;border:1px solid #92d3a8;border-radius:999px;padding:3px 13px}.dl-mt{border:1px solid var(--line,var(--border));border-radius:12px;overflow:hidden;background:#fff}.dl-mt .mv-table{border:0;min-width:0}.dl-mt .mv-table th{padding:8px 10px}.dl-mt td{padding:4px 9px!important;vertical-align:middle}.dl-mt th:last-child{width:46%}.dl-mt .ss-btn{min-height:36px}'
+'body.dl-open{overflow:hidden}.dl-view{--c:var(--design,#6d28d9);position:fixed;inset:0;z-index:80;padding:10px;background:linear-gradient(120deg,#2fc8bd,#3b78d6 45%,#5b3fd4);box-sizing:border-box}.dl-card{height:100%;box-sizing:border-box;background:linear-gradient(120deg,#f0fdfa,#f1f6ff 45%,#f6f1ff);color:var(--text);border-radius:14px;border-top:4px solid var(--c);padding:13px 18px;display:flex;flex-direction:column;gap:11px;box-shadow:0 14px 40px rgba(20,10,70,.35)}'
+'.dl-vh{display:flex;justify-content:space-between;gap:14px;align-items:flex-start}.dl-vh h2{margin:0;font-size:18px}.dl-vh p{margin:3px 0 0;color:var(--muted);font-size:14px}.dl-vh p b{color:var(--text)}.dl-vt{display:flex;gap:8px;align-items:center}.dl-vt .icon-btn{font-size:24px}.dl-vt .app-excel{margin:0;position:static}'
+'.dl-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}.dl-tile{all:unset;box-sizing:border-box;cursor:pointer;border:1px solid;border-radius:12px;padding:9px 15px;display:flex;align-items:center;gap:12px}.dl-tile b{font-size:24px;line-height:1.1;font-variant-numeric:tabular-nums}.dl-tile span{font-size:14px;font-weight:600;line-height:1.2}.dl-tile:focus-visible{outline:3px solid var(--focus);outline-offset:2px}'
+'.dl-tile.all{color:#5a2aa8;background:#f1ebff;border-color:#c3acec}.dl-tile.p,.dl-tag.p{color:#b45309;background:#fff4e0;border-color:#f3c27a}.dl-tile.c,.dl-tag.c{color:#1d4ed8;background:#e8f0ff;border-color:#9dbcf5}.dl-tile.a,.dl-tag.a{color:#15803d;background:#e6f7ec;border-color:#92d3a8}.dl-tile.x,.dl-tag.x{color:#64748b;background:#eef1f5;border-color:#c3cbd6}'
+'.dl-tile.all.on{background:#5a2aa8;border-color:#5a2aa8;color:#fff}.dl-tile.p.on{background:#b45309;border-color:#b45309;color:#fff}.dl-tile.c.on{background:#1d4ed8;border-color:#1d4ed8;color:#fff}.dl-tile.a.on{background:#15803d;border-color:#15803d;color:#fff}.dl-tile.x.on{background:#64748b;border-color:#64748b;color:#fff}'
+'.dl-vb{display:flex;align-items:center;gap:14px;flex-wrap:wrap;font-size:14px}.dl-vb input[type=search]{font:inherit;width:220px;height:36px;border:1px solid var(--line,var(--border));border-radius:9px;padding:0 11px;background:#fff;box-sizing:border-box}.dl-vk{margin-left:auto;display:flex;gap:8px;flex-wrap:wrap}.dl-vk .canceled{color:#b91c1c;border-color:#f0a9a9}.dl-vk .mv-btn:disabled{opacity:.45;cursor:default}.dl-say{color:var(--muted)}.dl-say b{color:var(--text)}.dl-say b.ok{color:#15803d}'
+'.dl-vs{flex:1;min-height:0;overflow:auto;border:1px solid var(--line,#cfc3ee);border-radius:12px;background:#fff}.dl-view .mv-table{border:0;width:100%}.dl-view .mv-table td{vertical-align:middle;padding:7px 12px}.dl-view .mv-table th{position:sticky;top:0;z-index:2;background:#fbfaff;color:var(--c);padding:10px 12px}.dl-view .mv-table .dl-n{width:34px}.dl-tag{display:inline-block;border:1px solid;border-radius:999px;padding:2px 10px;font-size:12.5px;font-weight:600;white-space:nowrap}.dl-rv{display:inline-block;margin-left:6px;font-size:12px;font-weight:700;color:#b45309;border:1px solid #f3c27a;background:#fff;border-radius:6px;padding:1px 6px}.dl-job,.dl-by{display:block;font-size:12px;color:var(--muted)}.dl-view tr.dl-on td{background:#f1ebff}.dl-view tr.dl-xx td{color:#8a93a3}'
+'.dl-view .mv-table td.act{text-align:left}.dl-view .cell-wrap{min-width:120px}.dl-ics{display:inline-flex;gap:6px}.dl-ic{all:unset;box-sizing:border-box;cursor:pointer;width:32px;height:32px;border:1px solid;border-radius:8px;background:#fff;display:inline-grid;place-items:center}.dl-ic:hover{filter:brightness(.95)}.dl-ic:focus-visible{outline:3px solid var(--focus);outline-offset:2px}.dl-ic.completed{color:#6d28d9;border-color:#cdb7f3}.dl-ic.approved{color:#15803d;border-color:#a9d8b8}.dl-ic.revised{color:#b45309;border-color:#ecc994}.dl-ic.canceled{color:#dc2626;border-color:#f2b3b3}'
+'@media(max-width:1023px){.dl-view{padding:0}.dl-card{border-radius:0;padding:12px;overflow:auto}.dl-vs{overflow-x:auto;flex:none}.dl-tiles{grid-template-columns:1fr 1fr;gap:8px}.dl-tile{padding:8px 11px}.dl-tile b{font-size:20px}.dl-tile span{font-size:13px}.dl-vb input[type=search]{width:100%}.dl-vk{margin-left:0}.dl-scroll{max-height:70vh}}@media(max-width:719px){.dl-card{position:relative}.dl-vh{flex-direction:column;gap:8px}.dl-vh>div:first-child{padding-right:48px}.dl-vt [data-dv=close]{position:absolute;right:6px;top:8px}.dl-tile.x{grid-column:1/-1}}';
var se=document.createElement('style');se.textContent=css;document.head.appendChild(se);
})();
