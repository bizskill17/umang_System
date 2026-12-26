/* The item sheet of a quotation (owner, 25/12/2026): Particulars, Width, Height, Quantity, Unit, Rate, GST %.
   The words of the client go into Description as they are. Our item is chosen by itself when the words are a name of Part Names, or were matched for this client before;
   the rest is chosen once for each description in Match Items, the same list as in a design (U.DL.match). A name is never added to Part Names from a sheet.
   A box that can't be read stays empty and is marked, no row is left out. */
(function(){'use strict';
var U=window.U,P=U.P,D=U.DL.sheet,txt=D.txt,key=D.key,num=function(v){return Number(v)||0;};
var HEAD=['Particulars','Width','Height','Quantity','Unit','Rate','GST %'],
 SAMPLE=[['Main Board','10','3','1','Foot','450','18'],['Door Sticker','24','18','2','Inch','60','18'],['Roll-up Standee','','','5','Nos','1200','18']];
var NAMES={words:['particulars','particular','itemparticulars'],more:['description','itemdescription','designdescription','clientdescription'],item:['itemname','item','items'],width:['width','w'],height:['height','h'],qty:['quantity','qty'],uom:['unit','units','uom'],rate:['rate','rates','unitrate','price','unitprice','ratepersqft','ratesqft','raters','rateinr'],gst:['gst','gstrate','gstpercent','gstpercentage']};
function state(){return P.forms['quotations.add'];}
U.act('q-download-template',function(){U.saveBlob(new Blob(['\ufeff'+[HEAD].concat(SAMPLE).map(function(r){return r.join(',');}).join('\r\n')+'\r\n'],{type:'text/csv;charset=utf-8'}),'Quotation template.csv');});
function columns(rows){for(var r=0;r<Math.min(rows.length,15);r++){var at={};rows[r].forEach(function(c,i){var k=String(c).toLowerCase().replace(/[^a-z]/g,'');Object.keys(NAMES).forEach(function(f){if(at[f]==null&&NAMES[f].indexOf(k)>=0)at[f]=i;});});if(at.qty!=null&&(at.words!=null||at.more!=null||at.item!=null))return{at:at,from:r+1};}return null;}
// "₹ 1,200.50/-", "Rs. 450 per sq ft" and 450 : the number; anything else is not read
function money(x){var m=/^(?:(?:₹|rs\.?|inr)\s*)?(\d[\d,]*\.?\d*|\.\d+)\s*(?:\/-?|per\b.*|\/\s*[a-z].*)?$/i.exec(txt(x));return m?String(+m[1].replace(/,/g,'')):'';}
// what the descriptions of this client were matched with in earlier quotations
function past(cust){var m={};if(cust)U.rows('quotations').filter(function(q){return q.customer_id===cust;}).sort(function(a,b){return String(a.createdAt).localeCompare(String(b.createdAt));}).forEach(function(q){(q.items||[]).forEach(function(l){var k=key(l.description);if(k&&l.item_id&&!U.isCharge(l))m[k]=l.item_id;});});return m;}
function toItems(sheet,cust){
 var c=columns(sheet);if(!c)return null;var ours={},fees={},old=past(cust),units={},gsts={},odd={},n={unit:0,qty:0,rate:0,gst:0,size:0},out=[],sum=function(r){return r.join('|').toLowerCase();},skip=SAMPLE.map(sum),live={},run=U.mact('uom').map(function(x){return x.name;}).filter(U.runInch)[0]||'';
 U.goods('').forEach(function(x){ours[key(x.name)]=x.id;live[x.id]=1;});U.goods('',true).forEach(function(x){fees[key(x.name)]=x.id;});U.mact('uom').forEach(function(x){units[key(x.name)]=x.name;});U.mact('gst').forEach(function(x){gsts[+x.name]=String(x.name);});
 sheet.slice(c.from).forEach(function(r){var g=function(f){return c.at[f]==null?'':txt(r[c.at[f]]);};if(!r.some(function(x){return txt(x);}))return;
  var words=g('words'),more=g('more'),it=g('item'),said=[words||it,more].filter(Boolean).join(' - '),w=D.number(g('width')),h=D.number(g('height')),q=D.number(g('qty')),raw=g('uom');
  if(skip.indexOf(sum([words,g('width'),g('height'),g('qty'),raw,g('rate'),g('gst')]))>=0||(key(words)==='example item'&&!g('width')&&!g('height')&&g('qty')==='1'))return; // the example rows of the template, also of the older one
  if(!said&&!g('width')&&!g('height')&&!g('qty'))return;if(/^(grand |sub ?-?)?total\b/i.test(said)&&!w[0]&&!h[0]&&!raw)return;
  var find=function(m){return m[key(it)]||m[key(words)]||m[key(more)]||m[key(said)]||'';},id=find(ours),fee=id?'':find(fees);if(!id&&!fee&&live[old[key(said)]])id=old[key(said)];
  var u=units[key(raw)]||units[key(D.unitOf(raw))]||(U.runInch(raw)?run:'')||(raw?'':units[key(w[1]||h[1])]||''),rate=money(g('rate')),tax=/^\s*(\d*\.?\d+)\s*%?\s*$/.exec(g('gst')),gst='';
  if(tax){tax=+tax[1];if(tax>0&&tax<1)tax=Math.round(tax*10000)/100;gst=gsts[tax]||'';} // Excel keeps 18% as 0.18
  [w,h].forEach(function(z){if(z[1]&&units[key(z[1])]!==u&&!(z[1]==='Inch'&&U.runInch(u)))z[0]='';}); // a side in another unit is filled by hand
  var x={item_id:id||fee,description:said,width:w[0],height:h[0],qty:q[0],uom:u,rate:rate,gst_pct:gst,make:'Production'};
  if(fee){var lump=!g('qty');delete x.make;Object.assign(x,{kind:'charge',basis:lump?'lump':'qty',width:'',height:''},lump?{qty:'1',uom:''}:{});}
  if(raw&&!u&&x.basis!=='lump'){n.unit++;odd[raw]=1;}if(!(num(x.qty)>0))n.qty++;if(rate==='')n.rate++;if(g('gst')&&!gst)n.gst++;if(!fee&&((g('width')&&!x.width)||(g('height')&&!x.height)))n.size++;
  x._sig=[key(said),g('width'),g('height'),g('qty'),key(raw),g('rate'),g('gst')].join('|');out.push(x);});
 return{rows:out,n:n,odd:Object.keys(odd)};}
function rowsText(n){return U.num(n)+(n===1?' row':' rows');}
async function fill(f){
 var st=state(),say=function(m,bad,items){if(state()!==st)return;if(items)st.v.items=items;else U.render();st.v._qs={m:m,bad:bad?1:0};U.paint();};if(!st)return;
 try{
  var b=new Uint8Array(await f.arrayBuffer());if(b[0]===0xD0&&b[1]===0xCF)return say('This is an old Excel file (.xls), which can’t be read here. In Excel, save it as .xlsx or CSV and upload it again.',1);
  var sheet=b[0]===0x50&&b[1]===0x4B?await D.xlsx(b):D.csv(D.decode(b));if(state()!==st)return;U.render();var x=toItems(sheet,U.srcCustomer(st.v.src));
  if(!x)return say('The headings of this sheet are not those of the template, so nothing was filled. Press Download for the template.',1);if(!x.rows.length)return say('No items were found in this sheet.',1);
  var have={},same=0,rows=(st.v.items||[]).filter(function(i){return i.item_id||i.description||i.qty||i.rate||i.width||i.height;});rows.forEach(function(i){if(i._sig)have[i._sig]=(have[i._sig]||0)+1;});
  var add=x.rows.filter(function(i){if(!have[i._sig])return true;have[i._sig]--;same++;return false;}); // the same sheet given again adds only what is new
  var n=x.n,o=[];if(add.length){if(n.rate)o.push(rowsText(n.rate)+' without a rate');if(n.qty)o.push(rowsText(n.qty)+' without a quantity');if(n.unit)o.push(rowsText(n.unit)+' with a unit that is not in our list ('+x.odd.slice(0,4).join(', ')+')');if(n.size)o.push(rowsText(n.size)+' with a size that can’t be read');if(n.gst)o.push(rowsText(n.gst)+' with a GST % that is not in our list');}
  say((add.length?U.num(add.length)+(add.length===1?' item':' items')+' filled from '+f.name+'.':'')+(same?' '+rowsText(same)+' of this sheet '+(same===1?'is':'are')+' already here and '+(same===1?'was':'were')+' not added again.':'')+(o.length?' Please fill by hand: '+o.join(', ')+'.':''),o.length,rows.concat(add));
 }catch(e){say(e&&e.old?'This browser can’t read Excel files. Save the sheet as CSV and upload it again.':'This sheet can’t be read. Save it again as .xlsx or CSV.',1);}}
U.act('q-upload-template',function(){var i=document.getElementById('q-template-file');if(!i)return;i.value='';i.onchange=function(){if(i.files&&i.files[0])fill(i.files[0]);};i.click();});
// descriptions without an item of ours, each once, the most used first
function groups(items){var m={},o=[];(items||[]).forEach(function(r){var k=key(r.description);if(!k||r.item_id||U.isCharge(r))return;if(m[k])m[k].n++;else o.push(m[k]={k:k,name:txt(r.description),n:1});});return o.sort(function(a,b){return b.n-a.n;});}
U.act('q-match',function(){U.render();var st=state(),g=st?groups(st.v.items):[];if(!g.length)return;
 U.DL.match({mod:'quotations',groups:g,head:'Description',count:'Rows',sub:'Choose your item once for each description. All rows with that description are filled.',plus:!U.ro(),done:function(pick){var s=state();if(s)s.v.items.forEach(function(r){var id=pick[key(r.description)];if(id&&!r.item_id&&!U.isCharge(r))r.item_id=id;});U.paint();}});});
U.QS={left:function(items){return groups(items).length;},
 button:function(items){var n=groups(items).length;return'<button type="button" class="mv-btn ghost sm dl-mi" id="q-match" data-a="q-match"'+(n?'':' hidden')+'>Match Items <i>'+n+'</i></button>';},
 note:function(v){return v._qs?'<p class="qs-msg'+(v._qs.bad?' bad':'')+'" role="status">'+U.esc(v._qs.m)+'</p>':'';},
 empty:function(it,k){return!!it._sig&&(k==='rate'?it.rate===''||it.rate==null:k==='qty'?!(num(it.qty)>0):k==='uom'?!it.uom:k==='width'||k==='height'?!it[k]&&(U.runInch(it.uom)&&!U.isCharge(it)?!it.width&&!it.height:!!it[k==='width'?'height':'width']):k==='item_id'?!it.item_id:false);}};
var s=document.createElement('style');s.textContent='.qs-msg{margin:0;font-size:13.5px;line-height:1.4;color:#166534}.qs-msg.bad{color:#92400e}#q-match[hidden]{display:none}.qi-table [aria-invalid=true],.qi-table [aria-invalid=true]~.ss-btn{border-color:#dc2626!important;background:#fff5f5}';document.head.appendChild(s);
})();
