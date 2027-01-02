/* Material Requisition: raised here on the same form as the Inventory Management System (IMS),
   using IMS masters, sent straight to the IMS, and its status read back from there. */
(function(){'use strict';
var U=window.U,P=U.P,E=U.esc,num=function(v){return Number(v)||0;};
var C='material_requisitions',FK='requisition.raise';
function ready(){return U.base([C]);}
function fail(m){var e=new Error(m);e.msg=m;return e;}
function ims(cmd,extra){if(!window.UmangServer||!window.UmangServer.ims)return Promise.reject(fail('The Inventory connection needs the connected database service.'));return window.UmangServer.ims(Object.assign({cmd:cmd},extra||{}));}

// ---------- IMS masters (loaded once per visit, refreshable) ----------
var M=null,MLOAD=null,MERR='';
function useMasters(d){M=d;M.byItemName={};(d.items||[]).forEach(function(it){var s={};try{s=JSON.parse(it.specificationsJson||'{}')||{};}catch(e){}it.specs=s;(M.byItemName[it.itemNameId]=M.byItemName[it.itemNameId]||[]).push(it);});U.render();}
/* First the lists kept on this device, then those of our server (sent only if they are newer), and once an hour new ones from the IMS. The form waits for none but the first there is. */
function loadMasters(fresh){if(MLOAD)return MLOAD;MERR='';var kept=window.UmangServer&&window.UmangServer.imsKept;
 MLOAD=(async function(){try{
  if(!M&&!fresh&&kept){var k=await kept.get();if(k&&k.at&&k.items)useMasters(k);}
  for(var turn=0;turn<2;turn++){var ask={};if(fresh)ask.fresh=1;if(M&&M.at)ask.have=M.at;var d=await ims('masters',ask);
   if(!d.same){if(kept&&d.at){var c=Object.assign({},d);delete c.stale;kept.put(JSON.parse(JSON.stringify(c)));}useMasters(d);}
   if(!d.stale)break;fresh=true;}
 }catch(e){if(!M)MERR=(e&&(e.msg||e.message))||'Could not load data from the Inventory system.';}
 MLOAD=null;if(MERR)U.render();})();return MLOAD;}
U.act('mr-reload',function(){M=null;loadMasters(true);U.render();});
function by(list,id){return(list||[]).find(function(x){return String(x.id)===String(id);})||null;}
function nm(list,id){var r=by(list,id);return r?r.name:'';}
function opts(list,label){return(list||[]).map(function(r){return{id:String(r.id),name:label?label(r):r.name};}).sort(function(a,b){return String(a.name).localeCompare(String(b.name));});}
function specName(id){return nm(M.specifications,id)||id;}
function specIds(itemNameId){var n=by(M.itemNames,itemNameId);return n&&Array.isArray(n.specificationIds)?n.specificationIds.map(String).filter(Boolean):[];}
function low(v){return String(v==null?'':v).trim().toLocaleLowerCase();}
// Values offered for one specification: only those of items that still match the specifications already picked.
function specValues(row,sid){var c=(M.byItemName[row.item_name_id]||[]),out=[];c.forEach(function(it){var ok=Object.keys(row.specs||{}).every(function(k){return k===sid||!row.specs[k]||low(it.specs[k])===low(row.specs[k]);});var v=String(it.specs[sid]==null?'':it.specs[sid]).trim();if(ok&&v&&out.indexOf(v)<0)out.push(v);});return out.sort();}
function resolveItem(row){var c=M.byItemName[row.item_name_id]||[];if(!c.length)return null;var ids=specIds(row.item_name_id);if(!ids.length||c.length===1)return c[0];if(ids.some(function(s){return!String((row.specs||{})[s]||'').trim();}))return null;return c.find(function(it){return ids.every(function(s){return low(it.specs[s])===low(row.specs[s]);});})||null;}
function specText(it){return it?Object.keys(it.specs).map(function(k){var v=String(it.specs[k]==null?'':it.specs[k]).trim();return v?specName(k)+': '+v:'';}).filter(Boolean).join('\n'):'';}

// ---------- item rows ----------
function sel(cls,id,label,list,val,first,live){return '<select class="'+cls+'" id="'+id+'" aria-label="'+E(label)+'"'+(live?' data-live="1"':'')+'><option value="">'+E(first)+'</option>'+list.map(function(o){var v=typeof o==='string'?o:o.id,t=typeof o==='string'?o:o.name;return '<option value="'+E(v)+'"'+(String(v)===String(val||'')?' selected':'')+'>'+E(t)+'</option>';}).join('')+'</select>';}
var INAMES=null;
function rowHtml(r,i){r=r||{specs:{}};var ids=r.item_name_id?specIds(r.item_name_id):[],unit=(by(M.itemNames,r.item_name_id)||{}).unitName||'',it=r.item_name_id?resolveItem(r):null;
 var spec=r.item_name_id?(ids.length?'<div class="mr-specs">'+ids.map(function(sid){return '<label class="mr-spec"><span>'+E(specName(sid))+'</span>'+sel('mr-sv','mr_sv_'+i+'_'+sid,specName(sid)+' for item '+(i+1),specValues(r,sid),(r.specs||{})[sid],'Select value…',1)+'</label>';}).join('')+'</div>':'<span class="dim">No specifications</span>')+(ids.length&&!it&&ids.every(function(s){return(r.specs||{})[s];})?'<p class="mr-nomatch">No item in the Inventory matches these specifications.</p>':''):'<span class="dim">Select the item first</span>';
 return '<tr class="mr-row" data-i="'+i+'"><td>'+sel('mr-in','mr_in_'+i,'Item '+(i+1),INAMES,r.item_name_id,'Search item…',1)+'</td><td>'+spec+'</td><td><input class="mr-qty" type="number" min="0" step="any" aria-label="Quantity '+(i+1)+'" value="'+E(r.qty||'')+'">'+(unit?'<span class="mr-unit">'+E(unit)+'</span>':'')+'</td><td><button type="button" class="mv-btn ghost sm" data-a="mr-del" data-id="'+i+'" aria-label="Remove item '+(i+1)+'">✕</button></td></tr>';}
function itemsHtml(v){INAMES=opts(M.itemNames);var l=v.items||[],n=Math.max(l.length,1),h='';for(var i=0;i<n;i++)h+=rowHtml(l[i],i);
 return '<div class="mr-items-head"><h3 class="mi-h">Items</h3><button type="button" class="mv-btn ghost sm" data-a="mr-add" data-id="">+ Add Item</button></div><div class="mv-table-wrap"><table class="mv-table mr-table"><thead><tr><th scope="col">Item</th><th scope="col">Specification</th><th scope="col" class="mr-qcol">Qty</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead><tbody id="mr-body">'+h+'</tbody></table></div><p class="mf-hint">Fill every specification of an item so the exact Inventory item is found.</p><div class="mf-field mr-remarks"><label for="mr_remarks">Remarks</label><textarea id="mr_remarks" name="mr_remarks" rows="3">'+E(v.remarks||'')+'</textarea></div>';}
function readItems(fm,v){if(fm.elements.mr_remarks)v.remarks=fm.elements.mr_remarks.value;var rows=fm.querySelectorAll('tr.mr-row');if(!rows.length)return;var old=v.items||[];v.items=Array.prototype.map.call(rows,function(r,k){var i=+r.getAttribute('data-i'),inm=r.querySelector('.mr-in').value,prev=old[i]||{},specs={};
  if(inm&&inm===prev.item_name_id)r.querySelectorAll('.mr-sv').forEach(function(s){var sid=s.id.split('_').slice(3).join('_');if(s.value)specs[sid]=s.value;});
  return{item_name_id:inm,specs:specs,qty:r.querySelector('.mr-qty').value};});}
U.act('mr-add',function(){var f=P.forms[FK];if(!f)return;U.render();f=P.forms[FK];f.v.items=(f.v.items&&f.v.items.length?f.v.items:[{specs:{}}]).concat([{specs:{}}]);U.paint();});
U.act('mr-del',function(i){var f=P.forms[FK];if(!f)return;U.render();f=P.forms[FK];var l=f.v.items||[];if(l.length>1)l.splice(+i,1);else l[0]={specs:{}};U.paint();});

// ---------- raise ----------
// No department is asked here; the IMS needs one, so it is set from the request type.
function autoDept(type){var want=type==='Vendor'?'vendor':'signage',d=(M.departments||[]).find(function(x){return low(x.name)===want;});return d?d.name:(type==='Vendor'?'VENDOR':'SIGNAGE');}
/* The project list shows this app's own open projects first, then the older ones kept in the Inventory system.
   The IMS accepts only a project it already has, so for one of ours that it does not have, the project and customer go in the remarks it receives. */
function ourProject(v){var id=String(v||'');return id.indexOf('u:')===0?U.get('projects',id.slice(2)):null;}
function custName(p){return U.nm('customers',p.customer_id)||'';}
// In the Inventory system the name begins with our number: "26-27/39 - (Customer)". Not "26-27/390", and not "26/27 - 39" of the old app, which is another project.
function hasNo(name,no){var a=low(name),b=low(no);return!!b&&a.indexOf(b)===0&&!/^\d/.test(a.slice(b.length));}
function imsProject(p){return(M.projects||[]).find(function(x){return hasNo(x.name,p.no);})||null;}
function imsCustomer(p){var n=low(custName(p));return n?(M.customers||[]).find(function(c){return low(c.name)===n;})||null:null;}
function projectOpts(v,cust){
 var ours=U.rows('projects').filter(function(p){return('u:'+p.id===v.ims_proj)||(p.no&&p.status!=='Completed'&&p.status!=='Canceled'&&(!cust||low(custName(p))===low(cust.name)));}).sort(function(a,b){return String(b.fy||'').localeCompare(String(a.fy||''))||num(b.seq)-num(a.seq);});
 var have={};U.rows('projects').forEach(function(p){have[low(p.no)]=1;});
 return ours.map(function(p){return{id:'u:'+p.id,name:p.no+(custName(p)?' · '+custName(p):'')};}).concat(opts((M.projects||[]).filter(function(p){return!have[low(p.name)]&&!have[(/^\d\d-\d\d\/\d+/.exec(low(p.name))||[''])[0]]&&(!cust||low(p.clientName)===low(cust.name));})));}
/* Requested By and Entered By offer all active users of this app (owner, 02/01/2027: "Show all user Name"), and who is only a user of the Inventory system. One who is in both stands there once, with the id of the Inventory system.
   Our users are added there by themselves (api/ims_users.php). One who is not there yet when the form is open goes with his id of this app, and the server adds him when the requisition is sent. */
function people(){var ims={},is={},o=[],have={},took={};(M.users||[]).forEach(function(u){ims[low(u.name)]=String(u.id);is[u.id]=1;});
 U.mact('users').forEach(function(u){var k=low(u.name),x=(M.mine||{})[u.id];x=x&&is[x]?String(x):ims[k]||'';if(!k||have[k])return;have[k]=1;if(x&&took[x])return;if(x)took[x]=1;o.push({id:x||'a:'+u.id,name:u.name});});(M.users||[]).forEach(function(u){var k=low(u.name);if(k&&!have[k]&&!took[u.id]){have[k]=1;o.push({id:String(u.id),name:u.name});}});
 return o.sort(function(a,b){return String(a.name).localeCompare(String(b.name));});}
function person(id){id=String(id||'');var mine=id.indexOf('a:')===0;return{ims:mine?'':id,app:mine?id.slice(2):'',name:nm(people(),id)};}
var TYPES=[{id:'Inhouse',name:'Inhouse'},{id:'Vendor',name:'Vendor'}];
U.page(FK,function(){U.watch('projects');U.watch(U.m('customers'));U.watch(U.m('users'));if(!ready())return U.loading;
 if(!M){if(!MLOAD&&!MERR)loadMasters();return MERR?'<div class="mv-note warn"><p>'+E(MERR)+'</p><p><button type="button" class="mv-btn primary" data-a="mr-reload" data-id="">Try again</button></p></div>':'<p class="mv-note">Loading items and masters from the Inventory system…</p>';}
 return U.formPage(FK,{init:function(){return{date:U.today(),request_type:'Inhouse',items:[{specs:{}}]};},title:function(){return'';},submit:'Request Material',
  fields:function(v){
  // Picking one of our projects fills its customer; picking another customer afterwards clears the project.
  var mine=ourProject(v.ims_proj);
  if(mine&&v._proj!==v.ims_proj){var ic=imsCustomer(mine);v.ims_cust=ic?String(ic.id):'';v._cust=v.ims_cust;}
  else if(mine&&v._cust!==(v.ims_cust||'')){v.ims_proj='';mine=null;}
  v._proj=v.ims_proj||'';v._cust=v.ims_cust||'';
  var cust=by(M.customers,v.ims_cust);if(!v.ims_firm&&!v._firmTouched){var f0=(M.firms||[])[0];if(f0)v.ims_firm=String(f0.id);}var fs=(M.stores||[]).filter(function(s){return String(s.firmId)===String(v.ims_firm);});// No store is asked here: the IMS needs one, so the firm's first store is sent; the store team picks the real store when issuing.
  v.ims_store=fs.length?String(fs[0].id):'';v._firmTouched=1;if(!v.request_type)v.request_type='Inhouse';return[
   {k:'date',label:'Date',type:'date'},
   {k:'ims_firm',label:'Firm',type:'select',live:1,opts:function(){return opts(M.firms);}},
   {k:'ims_cust',label:'Customer',type:'select',live:1,hint:mine&&!v.ims_cust&&custName(mine)?custName(mine)+' is not in the Inventory system yet. The name goes with the requisition in the remarks.':'',opts:function(){return opts(M.customers);}},
   {k:'ims_proj',label:'Project',type:'select',live:1,req:1,opts:function(){return projectOpts(v,cust);}},
   {k:'request_type',label:'Request By Type',type:'select',live:1,opts:function(){return TYPES;}},
   {k:'requested_by',label:v.request_type==='Vendor'?'Requested By (Vendor)':'Requested By',type:'select',req:1,opts:function(){return v.request_type==='Vendor'?opts((M.suppliers||[]).filter(function(s){return s.isVendor===undefined||s.isVendor===null||!!+s.isVendor||s.isVendor===true;})):people();}},
   {k:'entered_by',label:'Entered By',type:'select',req:1,opts:people}];},
  extra:itemsHtml,readExtra:readItems,
  validate:function(v){if(!v.date)return'Enter the date.';if(!v.ims_firm)return'Choose the firm — the Inventory system needs it.';if(!v.ims_store)return'This firm has no store in the Inventory system. Add one there first.';var l=(v.items||[]).filter(function(r){return r.item_name_id||num(r.qty);});if(!l.length)return'Add at least one item.';for(var i=0;i<l.length;i++){var r=l[i],n=nm(M.itemNames,r.item_name_id);if(!r.item_name_id)return'Choose the item on every row that has a quantity.';if(!resolveItem(r))return'Fill all specifications of '+n+' (or pick values that exist in the Inventory).';if(!(num(r.qty)>0))return'Enter a quantity above zero for '+n+'.';}},
  save:async function(v){var rows=(v.items||[]).filter(function(r){return r.item_name_id;}).map(function(r){var it=resolveItem(r);return{itemId:String(it.id),quantity:num(r.qty),specification:specText(it),name:nm(M.itemNames,r.item_name_id),unit:(by(M.itemNames,r.item_name_id)||{}).unitName||''};});
   var mine=ourProject(v.ims_proj),there=mine&&imsProject(mine),note=mine&&!there?'Project: '+mine.no+(custName(mine)?', '+custName(mine):''):'';
   var vend=v.request_type==='Vendor',asks=vend?{ims:'',app:'',name:''}:person(v.requested_by),types=person(v.entered_by),dept=autoDept(v.request_type),req={date:v.date,firmId:v.ims_firm,storeId:v.ims_store,department:dept,customerId:v.ims_cust||'',projectId:mine?(there?String(there.id):''):v.ims_proj||'',requestByType:v.request_type,requestByUserId:asks.ims,requestByApp:asks.app,requestBySupplierId:vend?v.requested_by:'',enteredByUserId:types.ims,enteredByApp:types.app,remarks:[String(v.remarks||'').trim(),note].filter(Boolean).join('\n'),items:rows.map(function(r){return{itemId:r.itemId,quantity:r.quantity,specification:r.specification};})};
   var reqBy=vend?nm(M.suppliers,v.requested_by):asks.name;
   var added=await U.add(C,{no:'',ims_ref:req,date:v.date,firm:nm(M.firms,v.ims_firm),store:nm(M.stores,v.ims_store),department:dept,customer:nm(M.customers,v.ims_cust)||(mine?custName(mine):''),project:mine?mine.no:nm(M.projects,v.ims_proj),project_id:mine?mine.id:'',customer_id:mine?mine.customer_id||'':'',request_type:v.request_type,requested_by:reqBy,entered_by:types.name,remarks:v.remarks||'',
    items:rows.map(function(r){return{ims_item_id:r.itemId,name:r.name,specification:r.specification,qty:r.quantity,unit:r.unit,issued:0};}),status:'Not Sent'});
   // Saved here first; the IMS then gives the one requisition number used in both places.
   try{var res=await ims('send',{id:added.id});return{go:'requisition.pending',msg:'Requisition '+res.requestNo+' sent to the Inventory system.'};}
   catch(e){return{go:'requisition.not-sent',msg:'Saved here but not sent to Inventory: '+((e&&(e.msg||e.message))||'connection problem')};}}});});

// ---------- send / status with the IMS ----------
var SENDING={};
U.act('mr-send',async function(id){if(SENDING[id])return;SENDING[id]=1;U.flash('Sending to the Inventory system…');try{var res=await ims('send',{id:id});U.flash('Requisition '+res.requestNo+' sent to the Inventory system.');}catch(e){U.flash((e&&(e.msg||e.message))||'Could not send.');}finally{delete SENDING[id];}});
var LAST=0,SYNC=false;
async function sync(force){if(SYNC||(!force&&Date.now()-LAST<60000))return;var open=U.rows(C).filter(function(r){return r.ims_id&&r.status==='Pending';});if(!open.length){LAST=Date.now();if(force)U.flash('Nothing pending at Inventory.');return;}SYNC=true;
 try{var d=await ims('status',{ids:open.map(function(r){return r.ims_id;})});LAST=Date.now();
  var removed=0;
  for(var i=0;i<open.length;i++){var r=open[i],s=(d.status||{})[r.ims_id];if(!s)continue;var up={};
   if(s.items){var items=(r.items||[]).map(function(it){var m=s.items.find(function(x){return x.itemId===it.ims_item_id;});return m?Object.assign({},it,{issued:m.issued}):it;});if(JSON.stringify(items)!==JSON.stringify(r.items))up.items=items;}
   if(s.status&&s.status!=='Pending'&&s.status!=='Not found'){up.status='Closed';up.closed_at=U.now();up.ims_status=s.status;up.items=(up.items||r.items||[]).map(function(it){return Object.assign({},it,{issued:Math.max(num(it.issued),num(it.qty))});});}
   // Deleted in the Inventory system: remove it here too (after a second check, so a passing glitch can't delete anything).
   if(s.status==='Not found'){if(r.missing){await U.del(C,r.id);removed++;continue;}up.missing=true;}if(s.status!=='Not found'&&r.missing)up.missing=false;
   if(Object.keys(up).length)await U.upd(C,r.id,up);}
  if(removed)U.flash(removed+' requisition'+(removed>1?'s were':' was')+' deleted in the Inventory system, so '+(removed>1?'they were':'it was')+' removed here too.');else if(force)U.flash('Status updated from the Inventory system.');}
 catch(e){if(force)U.flash((e&&(e.msg||e.message))||'Could not reach the Inventory system.');}
 finally{SYNC=false;}}
U.act('mr-sync',function(){sync(true);});
U.act('mr-cancel',function(id){var r=U.get(C,id);if(!r||r.ims_id)return;U.modal({mod:'requisition',title:'Cancel requisition',fields:[{k:'cancel_reason',label:'Reason',type:'textarea',req:1}],submit:'Cancel Requisition',
 save:async function(v){await U.upd(C,id,{status:'Canceled',cancel_reason:v.cancel_reason,canceled_on:U.today()});return'Requisition canceled.';}});});
// ---------- lists ----------
function itemsCell(r){return '<div class="mi-list">'+(r.items||[]).map(function(m){var done=num(m.issued);return '<div><b>'+E(m.name)+'</b> <span class="dim">'+U.num(m.qty)+(m.unit?' '+E(m.unit):'')+(done?' · issued '+U.num(done):'')+'</span>'+(m.specification?'<div class="dim mr-spec-t">'+E(m.specification).replace(/\n/g,' · ')+'</div>':'')+'</div>';}).join('')+'</div>';}
function list(filter,empty,withSync){return function(){if(!ready())return U.loading;if(withSync)sync(false);var st=U.st(),base=U.rows(C).filter(filter),pick=function(k,f){return U.fopts(st,k,base,function(r){return r[f];},String);},firms=pick('firm','firm'),depts=pick('dept','department');
 var rows=base.filter(function(r){return(!st.firm||r.firm===st.firm)&&(!st.dept||r.department===st.dept)&&U.match(st,[r.no,r.customer,r.project,r.requested_by,r.store,r.department,(r.items||[]).map(function(m){return m.name+' '+m.specification;}).join(' ')].join(' '),r.date,r);}).sort(function(a,b){return String(b.sent_at||b.createdAt||'').localeCompare(String(a.sent_at||a.createdAt||''));});
 var cols=[['Req. No.',function(r){return '<b class="nw">'+E(r.no||'—')+'</b>'+(r.missing?'<div class="mr-late">Not found in Inventory · will be removed</div>':'');}],['Date',function(r){return U.dtc(r);}],['Firm',function(r){return E(r.firm);}],['Department',function(r){return E(r.department);}],['Customer · Project',function(r){return E(r.customer||'—')+'<div class="dim">'+E(r.project)+'</div>';}],['Items',itemsCell],['Requested By',function(r){return E(r.requested_by)+'<div class="dim">'+E(r.request_type)+'</div>';}],['Status',function(r){return U.pill(r.status==='Closed'?'Issued':r.status==='Pending'?'Pending at IMS':r.status)+(r.status==='Not Sent'&&r.send_error?'<div class="mr-late">'+E(r.send_error)+'</div>':'');}]];
 if(!U.ro())cols.push(['Action',function(r){return r.status==='Not Sent'?U.btn('mr-send',r.id,'Send Again',true)+U.btn('mr-cancel',r.id,'Cancel'):'';},'act']);
 return U.bar(st,[{k:'firm',label:'Firm',first:'All firms',opts:firms},{k:'dept',label:'Department',first:'All departments',opts:depts}],true)
  +(withSync?'<p>'+U.btn('mr-sync','','Refresh status from Inventory')+'</p>':'')+U.table(cols,rows,null,base.length?'No requisition matches these filters.':empty)+U.count(rows.length,'requisition');};}
U.page('requisition.not-sent',list(function(r){return r.status==='Not Sent';},'Every requisition has reached the Inventory system.'));
U.page('requisition.pending',list(function(r){return r.status==='Pending';},'No requisitions are pending at Inventory.',true));
U.page('requisition.closed',list(function(r){return r.status==='Closed';},'No requisitions have been fully issued yet.'));
U.page('requisition.all',list(function(){return true;},'No requisitions yet. Use Raise Requisition.',true));
})();
