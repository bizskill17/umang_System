/* Shared operations: navigation, uploads, reporting and management views. */
(function () {
  'use strict';
  var U = window.U, P = U.P, E = U.esc;
  var active = function (r) { return r.status !== 'Completed' && r.status !== 'Canceled' && r.status !== 'Approved'; };
  var n = function (v) { return Number(v) || 0; };
  var sourceSuccess = function (s) { return s === 'Success' || s === 'Quotation Approved'; };
  U.loading = '<p class="mv-note ops-loading" role="status"><span class="ops-spinner"></span>Loading…</p>';
  var busyCount = 0;
  function busy(on, label) {
    busyCount = Math.max(0, busyCount + (on ? 1 : -1));
    var el = document.getElementById('ops-busy');
    if (!el) { el = document.createElement('div'); el.id = 'ops-busy'; el.setAttribute('role', 'status'); el.innerHTML = '<span class="ops-spinner"></span><span></span>'; document.body.appendChild(el); }
    el.hidden = !busyCount; el.lastElementChild.textContent = label || 'Working…';
  }
  U.busy = busy;
  async function working(fn, label) { busy(true, label); try { return await fn(); } finally { busy(false); } }
  ['add', 'upd', 'del', 'savePdf'].forEach(function (key) { var original = U[key]; U[key] = function () { var args = arguments; return working(function () { return original.apply(U, args); }, key === 'savePdf' ? 'Opening PDF…' : 'Saving…'); }; });

  // All application uploads use this path, including master logos and screenshots. A box takes the kinds of its own accept list; without one: PDF and photos.
  U.optimiseFile = async function (file, accept, mb) {
    if (!file || !file.size) throw U.fail('Choose a non-empty file.');
    if (file.size > (mb || 20) * 1024 * 1024) throw U.fail('Files can be up to ' + (mb || 20) + ' MB.');
    var kinds = String(accept || '.pdf,.jpg,.jpeg,.png,.webp').toLowerCase().split(/\s*,\s*/), ext = (/\.[a-z0-9]+$/i.exec(file.name) || [''])[0].toLowerCase();
    if (kinds.indexOf(ext) < 0) throw U.fail('Unsupported file type. Use ' + kinds.join(', ').replace(/\./g, '').toUpperCase() + '.');
    if (/\.pdf$/i.test(file.name)) {
      if (file.size > 20 * 1024 * 1024) return file;
      try { var original = new Uint8Array(await file.arrayBuffer());
        if (/\/ByteRange/.test(new TextDecoder('latin1').decode(original))) return file;
        var lib=await U.loadPdfLib(), pdfDocument=await lib.PDFDocument.load(original), compact=await pdfDocument.save({useObjectStreams:true});
        if(compact.length<file.size)return new File([compact],file.name,{type:'application/pdf'});
      } catch(error) { /* Encrypted or specialised PDFs retain their original bytes. */ }
      return file;
    }
    if (!/\.(jpe?g|jfif|png|webp|bmp)$/i.test(file.name)) return file;
    var url = URL.createObjectURL(file), im = new Image();
    try {
      await new Promise(function (resolve, reject) { im.onload = resolve; im.onerror = reject; im.src = url; });
      var scale = Math.min(1, 2200 / Math.max(im.width, im.height));
      var canvas = document.createElement('canvas'); canvas.width = Math.max(1, Math.round(im.width * scale)); canvas.height = Math.max(1, Math.round(im.height * scale));
      canvas.getContext('2d').drawImage(im, 0, 0, canvas.width, canvas.height);
      var blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/webp', 0.88); });
      if (blob && blob.size < file.size) return new File([blob], file.name.replace(/\.[^.]+$/, '.webp'), {type:'image/webp'});
      return file;
    } catch (e) { throw U.fail('This image could not be read. Choose a JPG, PNG or WebP image.'); }
    finally { URL.revokeObjectURL(url); }
  };
  U.imageForPdf = async function(file) {
    var response=await fetch(window.UmangBlobURL(file.id));if(!response.ok)throw U.fail('Cannot read the item photo.');
    var blob=await response.blob(),url=URL.createObjectURL(blob),image=new Image();
    try{await new Promise(function(resolve,reject){image.onload=resolve;image.onerror=reject;image.src=url;});var canvas=document.createElement('canvas');canvas.width=image.width;canvas.height=image.height;canvas.getContext('2d').drawImage(image,0,0);var png=await new Promise(function(resolve){canvas.toBlob(resolve,'image/png');});return await png.arrayBuffer();}finally{URL.revokeObjectURL(url);}
  };
  var upload = U.upload;
  U.upload = function (file, accept, big) { // big: { mb, name } of a box that takes big files; closing the form stops the upload
    var inForm = U.modalOpen();
    return working(async function () { var f = await U.optimiseFile(file, accept, big && big.mb); return upload(f, big && { big: big.name, step: function (x) { if (inForm && !U.modalOpen()) throw U.fail('The upload was stopped.'); var el = document.getElementById('ops-busy'); if (el && f.size > 4 * 1024 * 1024) el.lastElementChild.textContent = 'Uploading ' + file.name + ' · ' + Math.floor(x * 100) + '%'; } }); }, 'Optimising and uploading…');
  };

  // Respect inherited sources on every redraw and in U.read, not just visually.
  var fields = U.fields;
  U.fields = function (fs, v, prefix) {
    var locked = !!(v.source_locked || v._fixedSrc); if(locked && (v.src||'').indexOf('L:')===0){var lead=U.get('leads',v.src.slice(2));if(lead){if(lead.firm_id)v.firm_id=lead.firm_id;if(lead.owner_id)v.sales_person=lead.owner_id;}}
    if (locked) fs = fs.map(function (f) {
      var inherited = f.k === 'src' || ((f.k === 'firm_id' || f.k === 'sales_person') && (v.src || '').indexOf('L:') === 0 && v[f.k]);
      return inherited ? Object.assign({}, f, {readonly:true, hint:'Inherited from the source record.'}) : f;
    });
    return fields(fs, v, prefix);
  };
  var read = U.read;
  U.read = function (form, fs, v) {
    var out = read(form, fs, v);
    if (v.source_locked || v._fixedSrc) ((v.src||'').indexOf('L:')===0?['src', 'firm_id', 'sales_person']:['src']).forEach(function (k) { if (v[k]) out[k] = v[k]; });
    return out;
  };
  var openForm = U.formPage;
  U.formPage = function (key, cfg) {
    if (key === 'projects.add' && P.slug !== 'quotations') P.projectCreateReturn = null;
    return openForm(key, cfg);
  };
  U.page('quotations.create-project', function () {
    if (!P.forms['projects.add'] || !P.forms['projects.add'].v.quotation_id) return '<p class="mv-note">Select a successful quotation from <a href="#quotations.pending-create">Pending Create Project</a>.</p>';
    return P.pages['projects.add']();
  });

  // Quick customer creation is a dialog; the parent form stays mounted with its values.
  function customerAdd(select) {
    if (U.modalOpen()) return;
    if (document.getElementById('u-pform')) U.render();
    U.need(['customer-category','customer-subcategory','city','state'].map(U.m));
    U.modal({title:'Add Customer', fields:[
      {k:'name',label:'Customer Name',type:'text',req:1},
      {k:'category_id',label:'Category',type:'select',req:1,live:1,opts:function () {return U.mact('customer-category');}},
      {k:'subcategory_id',label:'Subcategory',type:'select',req:1,opts:function (v) {return U.mact('customer-subcategory').filter(function(x){return !(x.category_ids||[]).length||x.category_ids.indexOf(v.category_id)!==-1;});}},
      {k:'state_id',label:'State',type:'select',req:1,live:1,opts:function () {return U.mact('state');}},
      {k:'city_id',label:'City',type:'select',req:1,opts:function(v) {return U.mact('city').filter(function(c){return c.state_id === v.state_id;});}},
      {k:'mobile',label:'Mobile',type:'text',req:1},{k:'address',label:'Address',type:'textarea'}
    ], validate:function(v) {if (!/^\d{10}$/.test(v.mobile)) return 'Enter a 10-digit mobile number.';}, save:async function(v) {
      v.subcategory_ids = [v.subcategory_id]; delete v.subcategory_id; v.status = 'Active';
      var added = await U.add(U.m('customers'),v);
      // Update local lookup immediately; the server snapshot subsequently replaces it.
      U.data[U.m('customers')] = U.mrows('customers').concat([Object.assign({id:added.id},v)]);
      var target = document.getElementById(select.id);
      if (target) { var option = new Option(/^(lf_customer_id|up_customer_id)$/.test(target.id)&&window.UmangCustName?window.UmangCustName(v):v.name,added.id,true,true); if(option.text!==v.name)option.setAttribute('data-bold',v.name); target.add(option); target.value = added.id; target.dispatchEvent(new Event('change',{bubbles:true})); }
      return 'Customer created and selected.';
    }});
  }

  // Real .xlsx files: minimal OOXML packaged in a stored ZIP, without external dependencies.
  var encoder = new TextEncoder(), crcTable;
  function crc(bytes) { if (!crcTable) crcTable = Array.from({length:256},function(_,i){for(var j=0;j<8;j++) i=i&1?0xedb88320^(i>>>1):i>>>1;return i>>>0;}); var c=0xffffffff; bytes.forEach(function(b){c=crcTable[(c^b)&255]^(c>>>8);});return (c^0xffffffff)>>>0; }
  function zip(files) {
    var parts=[], directory=[], offset=0;
    Object.keys(files).forEach(function(name){var nm=encoder.encode(name), data=encoder.encode(files[name]), c=crc(data), h=new Uint8Array(30+nm.length), v=new DataView(h.buffer);
      v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint32(14,c,true);v.setUint32(18,data.length,true);v.setUint32(22,data.length,true);v.setUint16(26,nm.length,true);h.set(nm,30);parts.push(h,data);
      var d=new Uint8Array(46+nm.length), w=new DataView(d.buffer);w.setUint32(0,0x02014b50,true);w.setUint16(4,20,true);w.setUint16(6,20,true);w.setUint32(16,c,true);w.setUint32(20,data.length,true);w.setUint32(24,data.length,true);w.setUint16(28,nm.length,true);w.setUint32(42,offset,true);d.set(nm,46);directory.push(d);offset+=h.length+data.length;
    });
    var size=directory.reduce(function(t,d){return t+d.length;},0), end=new Uint8Array(22), e=new DataView(end.buffer);e.setUint32(0,0x06054b50,true);e.setUint16(8,directory.length,true);e.setUint16(10,directory.length,true);e.setUint32(12,size,true);e.setUint32(16,offset,true);return new Blob(parts.concat(directory,[end]),{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
  }
  function xml(s) {return String(s == null?'':s).replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g,'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'}[c];});}
  function column(i) {var s='';for(i++;i;i=Math.floor((i-1)/26))s=String.fromCharCode(65+(i-1)%26)+s;return s;}
  U.xlsx = function (rows) {
    var ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    var sheet='<worksheet xmlns="'+ns+'"><sheetData>'+rows.map(function(row,r){return '<row r="'+(r+1)+'">'+row.map(function(val,c){var ref=column(c)+(r+1);return typeof val==='number'&&isFinite(val)?'<c r="'+ref+'"><v>'+val+'</v></c>':'<c r="'+ref+'" t="inlineStr"><is><t xml:space="preserve">'+xml(val)+'</t></is></c>';}).join('')+'</row>';}).join('')+'</sheetData></worksheet>';
    return zip({'[Content_Types].xml':'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
      '_rels/.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
      'xl/workbook.xml':'<workbook xmlns="'+ns+'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
      'xl/_rels/workbook.xml.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>', 'xl/worksheets/sheet1.xml':sheet});
  };
  U.saveBlob = async function(blob,name) { if(U.downloads) return U.downloads.save({filename:name,data:blob});var url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(function(){URL.revokeObjectURL(url);},4000); };
  function plain(html) {var div=document.createElement('div');div.innerHTML=String(html==null?'':html).replace(/<br\s*\/?>/gi,' ');div.querySelectorAll('input,select,svg').forEach(function(x){x.remove();});return div.textContent.trim().replace(/\s*\n\s*/g,' ');}
  var asText=false;
  function cellValue(value) {if(asText)return plain(value).replace(/\s+/g,' ');if(typeof value==='number')return value;var text=plain(value), ungroup=text.replace(/^₹\s*/,'').replace(/,/g,'');return /^-?\d+(\.\d+)?$/.test(ungroup)&&!/^0\d/.test(ungroup)?Number(ungroup):text;}
  U.excelIcon = '<svg width="23" height="23" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 3h11a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H9" fill="#e7f4ec" stroke="#168047" stroke-width="1.5"/><path d="M13 7h6M13 11h6M13 15h6M16 6v12" stroke="#168047" stroke-width="1.2"/><path d="M2 6l10-2v16L2 18z" fill="#168047"/><path d="M5 9l4 6M9 9l-4 6" stroke="white" stroke-width="1.8" stroke-linecap="round"/></svg>';
  U.excelButton = function (id) { return '<button type="button" class="app-excel ops-excel" data-ops="excel"'+(id?' data-export-id="'+id+'"':'')+' title="Download Excel" aria-label="Download Excel">'+U.excelIcon+'</button>'; };
  var table=U.table, exports=new Map(), exportSeq=0;
  U.table=function(cols,rows,rowCls,empty,allRows,allCols){ // allRows, allCols: what Excel and PDF hold, where the screen shows less
    if(U._look)return table(cols,rows);
    // the client and project filters are applied here once, so the screen, Excel and PDF hold the same rows
    var all=allRows||rows,main=!U._tblDone;if(U._inPage&&U._ownF){var st=U.st();rows=U.pickRows(rows);if(allRows)all=U.pickRows(allRows);else all=rows;if((st.xc||st.xp)&&main)U._ownN=rows.length;}
    U._picked=true;var h=table(cols,rows,rowCls,empty);U._picked=false;if(U._ownN!=null){U._onlyN=U._onlyN==null?U._ownN:U._onlyN;U._ownN=null;}
    var id=String(++exportSeq), filtered=U.onlyRows(all);cols=allCols||cols;
    var keep=cols.map(function(c,i){return /action/i.test(plain(c[0]))||c[2]==='act'||c[2]==='pick'? -1:i;}).filter(function(i){return i>=0;});
    exports.set(id,{cols:cols,rows:filtered,keep:keep});if(exports.size>120)exports.delete(exports.keys().next().value);
    return '<div class="ops-table" data-export="'+id+'">'+U.excelButton(id)+h+'</div>';
  };
  var excelTables = new WeakMap(), excelGroups = new WeakMap();
  function exportRows(button) {
    var owner=button.closest('[data-export]'), snapshot=exports.get(button.dataset.exportId||(owner&&owner.dataset.export)), rows;
    if(snapshot)rows=[snapshot.keep.map(function(i){return plain(snapshot.cols[i][0]);})].concat(snapshot.rows.map(function(r,index){return snapshot.keep.map(function(i){return cellValue(snapshot.cols[i][1](r,index));});}));
    else {var wrap=button.parentElement,t=excelTables.get(button)||(button.hasAttribute('data-master-export')?document.querySelector('#master-view table'):wrap.querySelector('table')),header=t.tHead&&t.tHead.rows[0],omit=[];var FP=window.UmangPager&&UmangPager.full,fk=t.getAttribute('data-pgfull');if(fk&&FP&&FP[fk]){var tmp=document.createElement('div');tmp.innerHTML=FP[fk]();t=tmp.querySelector('table')||t;}if(header)Array.from(header.cells).forEach(function(c,i){if(/^actions?$/i.test(c.textContent.trim())||c.classList.contains('act'))omit.push(i);});rows=Array.from(t.rows).map(function(r){return Array.from(r.cells).filter(function(c,i){return omit.indexOf(i)<0&&!c.classList.contains('act');}).map(function(c){return cellValue(c.innerHTML);});});}
    return rows;
  }
  async function exportTable(button) {
    var group=excelGroups.get(button), rows=[];
    if(group)group.forEach(function(b,i){var t=excelTables.get(b),card=t&&t.closest('.ld-card,.dash-card'),label=card&&card.querySelector('h3,.ld-card-title');rows.push([label?label.textContent.trim():'Table '+(i+1)]);rows=rows.concat(exportRows(b),[[]]);});
    else rows=exportRows(button);
    await U.saveBlob(U.xlsx(rows),(location.hash.slice(1)||'report').replace(/[^\w.-]/g,'-')+'.xlsx');
  }

  /* PDF of the list on screen: the same rows and columns as the Excel file, on wide pages with the headings repeated. */
  U.pdfIcon='<svg width="23" height="23" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 2h10l5 5v15H5z" fill="#fdecec" stroke="#b91c1c" stroke-width="1.5" stroke-linejoin="round"/><path d="M15 2v5h5" stroke="#b91c1c" stroke-width="1.5" stroke-linejoin="round"/><rect x="2" y="11" width="16" height="8" rx="1.5" fill="#b91c1c"/><path d="M4.6 17v-4h1.1a1.1 1.1 0 0 1 0 2.4H4.6M8.7 13v4h.8a1.6 1.6 0 0 0 1.6-1.7v-.6A1.6 1.6 0 0 0 9.5 13zM13.2 17v-4h2.3M13.2 15h1.9" stroke="#fff" stroke-width=".9"/></svg>';
  async function listPdf(button){
    var group=excelGroups.get(button),parts=[];asText=true;
    try{if(group)group.forEach(function(b,i){var t=excelTables.get(b),card=t&&t.closest('.ld-card,.dash-card'),label=card&&card.querySelector('h3,.ld-card-title');parts.push([label?label.textContent.trim():'Table '+(i+1),exportRows(b)]);});else parts.push(['',exportRows(button)]);}finally{asText=false;}
    var L=await U.loadPdfLib(),doc=await L.PDFDocument.create(),F=await doc.embedFont(L.StandardFonts.Helvetica),B=await doc.embedFont(L.StandardFonts.HelveticaBold);
    var clean=function(s){return String(s==null?'':s).replace(/\u20b9\s*/g,'').replace(/[\u2018\u2019]/g,"'").replace(/[\u201c\u201d]/g,'"').replace(/[\u2013\u2014\u2212]/g,'-').replace(/\u00d7/g,'x').replace(/[^\x20-\x7e\xa0-\xff]/g,' ').trim();};
    var title=document.getElementById('page-title').textContent.trim(),mod=(document.getElementById('crumb-mod')||{}).textContent||'';
    var most=Math.max.apply(null,parts.map(function(p){return(p[1][0]||[]).length;})),big=most>12,W=big?1190.55:841.89,H=big?841.89:595.28,M=28,S=7.5,LH=9.6,navy=L.rgb(0,.227,.376),soft=L.rgb(.35,.41,.46),hair=L.rgb(.8,.84,.87),ink=L.rgb(.1,.1,.1),page,y,wid={};
    function tw(t,f,s){var k=(f===B?'b':'f')+t,v=wid[k];if(v===undefined)v=wid[k]=f.widthOfTextAtSize(t,1);return v*s;}
    function fold(t,f,w){var out=[],cur='';t.split(/\s+/).forEach(function(x){while(tw(x,f,S)>w&&x.length>1){if(cur){out.push(cur);cur='';}var n=x.length;while(n>1&&tw(x.slice(0,n),f,S)>w)n--;out.push(x.slice(0,n));x=x.slice(n);}var j=cur?cur+' '+x:x;if(cur&&tw(j,f,S)>w){out.push(cur);cur=x;}else cur=j;});out.push(cur);return out;}
    function add(){page=doc.addPage([W,H]);y=H-M;}
    add();page.drawText(clean(title),{x:M,y:y-13,size:15,font:B,color:navy});var by=clean(mod+'   '+new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Kolkata',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}).format(new Date()).replace(',',''));page.drawText(by,{x:W-M-F.widthOfTextAtSize(by,8.5),y:y-11,size:8.5,font:F,color:soft});y-=24;
    for(var pi=0;pi<parts.length;pi++){
      var rows=parts[pi][1].map(function(r){return r.map(clean);}),head=rows.shift()||[];rows=rows.filter(function(r){return r.length===head.length;});
      // a column with nothing in any row is left out
      var use=head.map(function(h,i){return i;}).filter(function(i){return!rows.length||rows.some(function(r){return r[i]&&r[i]!=='-';});});
      head=use.map(function(i){return head[i];});rows=rows.map(function(r){return use.map(function(i){return r[i];});});if(!head.length)continue;
      var num=head.map(function(h,i){return rows.length&&rows.every(function(r){return r[i]===''||r[i]==='-'||/^-?[\d,]+(\.\d+)?%?$/.test(r[i]);})&&!/no\.?$|number|mobile/i.test(h);});
      var want=head.map(function(h,i){var m=Math.min(70,tw(h,B,S)),longest=0;rows.slice(0,600).forEach(function(r){longest=Math.max(longest,tw(r[i],F,S));});return Math.max(m,Math.min(170,longest))+9;}),floor=head.map(function(h,i){var m=0;h.split(' ').forEach(function(w){m=Math.max(m,tw(w,B,S));});return Math.min(want[i],Math.max(m,24)+9);}),sum=function(a){return a.reduce(function(x,z){return x+z;},0);},room=W-2*M,t=sum(want);
      var cw=want;if(t>room){var f=sum(floor),k=f>=room?0:(room-f)/(t-f);cw=want.map(function(w,i){return f>=room?floor[i]*room/f:floor[i]+(w-floor[i])*k;});}else cw=want.map(function(w){return w*Math.min(1.35,room/t);});
      var draw=function(lines,font,color){var x=M;lines.forEach(function(c,i){c.forEach(function(ln,q){if(ln)page.drawText(ln,{x:num[i]?x+cw[i]-4-tw(ln,font,S):x+4,y:y-9-q*LH,size:S,font:font,color:color});});x+=cw[i];});};
      var wide=sum(cw),hl=head.map(function(h,i){return fold(h,B,cw[i]-8);}),hh=Math.max.apply(null,hl.map(function(c){return c.length;}))*LH+6;
      var top=function(){page.drawRectangle({x:M,y:y-hh,width:wide,height:hh,color:L.rgb(.92,.95,.97)});draw(hl,B,navy);y-=hh;};
      if(y-hh-40<M)add();if(parts[pi][0]&&parts.length>1){y-=8;page.drawText(clean(parts[pi][0]),{x:M,y:y-9,size:10,font:B,color:navy});y-=16;}top();
      if(!rows.length){page.drawText('No records.',{x:M+4,y:y-12,size:8.5,font:F,color:soft});y-=20;}
      for(var ri=0;ri<rows.length;ri++){
        var cells=rows[ri].map(function(v,i){return fold(v,F,cw[i]-8).slice(0,40);}),h=Math.max.apply(null,cells.map(function(c){return c.length;}))*LH+5;
        if(y-h<M+6){add();top();}draw(cells,F,ink);y-=h;page.drawLine({start:{x:M,y:y},end:{x:M+wide,y:y},thickness:.5,color:hair});
        if(ri%250===249)await new Promise(function(r){setTimeout(r,0);});
      }
      var c=rows.length.toLocaleString('en-IN')+(rows.length===1?' record':' records');y-=14;if(y<M)add();page.drawText(c,{x:M,y:Math.max(y,M-6),size:8,font:F,color:soft});y-=10;
    }
    var pages=doc.getPages();pages.forEach(function(p,i){var t='Page '+(i+1)+' of '+pages.length;p.drawText(t,{x:W-M-F.widthOfTextAtSize(t,7.5),y:14,size:7.5,font:F,color:soft});});
    await U.savePdf(await doc.save(),(location.hash.slice(1)||'report').replace(/[^\w.-]/g,'-')+'.pdf');
  }

  // Read-only detail and sheet PDFs use the existing PDF layout helper.
  function pdfButton(kind,id,label){return '<button type="button" class="mv-btn ghost sm" data-ops="'+kind+'" data-id="'+E(id)+'">'+label+'</button>';}
  function pair(c,label,value) {if(value!==''&&value!=null)c.para(label+': '+value,c.M,c.W-2*c.M,{size:9});}
  function heading(c,text){c.need(35);c.y-=10;c.para(text,c.M,c.W-2*c.M,{bold:true,size:12});c.y-=4;}
  U.related = function (coll,p) {return U.rows(coll).filter(function(r){return r.project_id===p.id||(p.lead_id&&r.lead_id===p.lead_id)||(coll==='quotations'&&r.id===p.quotation_id);});};
  /* Project Sheet, printed like the paper form: project no. and "<Category> Work of <Customer>" on top, then one bordered table. */
  function sheetTable(c,p){
    var q=p.quotation_id?U.get('quotations',p.quotation_id)||{}:{},cu=U.get(U.m('customers'),p.customer_id)||{},ct=U.sheetContact(p);
    var mv=function(x){return U.multiVal(x).join(', ');},amt=q.total?'Rs. '+Number(q.total).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}):'';
    var X=c.M,TW=c.W-2*c.M,PAD=5,S=9,LH=S*1.35,cw=[TW*0.255,TW*0.245,TW*0.255,TW*0.245];
    function lines(t,bold,w){return c.wrap(t==null?'':String(t),bold?c.B:c.F,S,w-2*PAD);}
    // One row of cells: [{t, w, bold, size, center}]
    function row(cells,minH){var hs=cells.map(function(k){return lines(k.t,k.bold,k.w).length*(k.size||S)*1.35;}),h=Math.max(minH||0,Math.max.apply(null,hs)+2*PAD);
      c.need(h);var top=c.y,x=X;cells.forEach(function(k){c.box(x,top-h,k.w,h);var sz=k.size||S,yy=top-PAD-sz;lines(k.t,k.bold,k.w).forEach(function(ln){var f=k.bold?c.B:c.F,tx=k.center?x+(k.w-f.widthOfTextAtSize(ln,sz))/2:x+PAD;c.text(ln,tx,{y:yy,size:sz,bold:k.bold});yy-=sz*1.35;});x+=k.w;});c.y=top-h;}
    // A full-width row: "LABEL : value", the value wrapping under itself.
    // below: the value starts on the next line, across the full width (for long text such as Material Details).
    function wide(label,val,minH,below){var lb=label+' :',lw=below?0:c.B.widthOfTextAtSize(c.wrap(lb,c.B,S,1e4)[0],S)+5,vw=TW-2*PAD-lw,vl=String(val==null?'':val).trim()?c.wrap(String(val).trim(),c.F,S,vw):[],h=Math.max(minH||0,(Math.max(1,vl.length)+(below?1:0))*LH+2*PAD);
      c.need(h);var top=c.y;c.box(X,top-h,TW,h);c.text(lb,X+PAD,{y:top-PAD-S,bold:1});var yy=top-PAD-S-(below?LH:0);vl.forEach(function(ln){c.text(ln,X+PAD+lw,{y:yy});yy-=LH;});c.y=top-h;}
    row([{t:U.nm('customers',p.customer_id),w:TW,size:13,center:1}],26);
    [['GST',cu.gstin_uin,'QUOTATION NUMBER',q.no],['CONTACT PERSON',ct.name,'QUOTATION DATE',q.date?U.dmy(q.date):''],['CONTACT NUMBER',ct.mobile,'QUOTATION / PO AMOUNT',amt+(p.po_no?(amt?'\n':'')+'PO: '+p.po_no:'')],
     ['CATEGORY',U.nm('lead-category',p.lead_category_id),'START DATE',U.dmy(p.date)],['SUB-CATEGORY',U.subNames(p),'COMPLETION TARGET DATE',U.dmy(p.due)],['PROJECT OWNER',U.user(p.owner),'PROJECT CONTROLLER',U.user(p.controller)]]
     .forEach(function(r){row([{t:r[0],w:cw[0],bold:1},{t:r[1]||'',w:cw[1]},{t:r[2],w:cw[2],bold:1},{t:r[3]||'',w:cw[3]}],24);});
    row([{t:'PROJECT REMARKS',w:cw[0],bold:1},{t:p.remarks||'',w:TW-cw[0]}],32);
    wide('BILLING NAME & DETAILS',p.billing_name);
    wide('OUTSOURCE APPLICABLE (YES/NO)',p.outsource);
    wide('VENDOR NAME',U.sheetVendors(p));
    wide('VENDOR JOB TYPE',mv(p.outsource_job));
    wide('INSTALLATION LOCATION',p.install_location);
    wide('RECCE PPT ASSIGNED TO',U.user(p.recce_ppt_by)||p.recce);
    wide('JOB TYPE',mv(p.job_type));
    wide('PRINTING RELATED NOTES',p.note_printing);
    wide('FABRICATION RELATED NOTES',p.note_fabrication);
    wide('DELIVERY RELATED NOTES',p.note_delivery);
    wide('TENTATIVE DELIVERY DATE OF MATERIAL',p.material_date?U.dmy(p.material_date):'');
    wide('INSTALLATION RELATED NOTES',p.note_installation);
    wide('INSTALLATION CERTIFICATE REQUIRED OR NOT',p.install_cert);
    wide('BILLING TYPE',p.billing_type);
    wide('MATERIAL DETAILS (IF ANY SPECIAL OR SPECIFIC CLIENT REQUIREMENT)',p.material,44,1);
    wide('ADDITIONAL REMARKS',p.notes,56,1);
    (p.sheet_documents||[]).forEach(function(f,i){if(!i)c.y-=4;c.para('Attachment: '+f.name,X,TW,{size:8,gray:1});});
    // Signature box at the bottom right.
    c.need(70);c.y-=26;var sw=TW*0.47,sx=X+TW-sw,top=c.y;c.box(sx,top-48,sw,48);c.text('SIGNATURE:',sx+PAD,{y:top-PAD-S-2,bold:1,size:10});c.hline(sx+PAD,sx+PAD+c.B.widthOfTextAtSize('SIGNATURE:',10),top-PAD-S-4,0.6);c.y=top-48;
  }
  function sheetHead(c,p){var cat=U.nm('lead-category',p.lead_category_id),cus=U.nm('customers',p.customer_id),title=(cat?cat+(/work$/i.test(cat.trim())?' ':' Work ')+'of ':'Work of ')+cus;
    var cx=function(t,f,s){return (c.W-f.widthOfTextAtSize(c.wrap(t,f,s,1e4)[0],s))/2;};
    c.need(70);var t1='Project No : '+(p.no||'');c.text(t1,cx(t1,c.F,17),{size:17});c.y-=26;
    c.wrap('('+title+')',c.F,14,c.W-2*c.M).forEach(function(ln){c.text(ln,cx(ln,c.F,14),{size:14});c.y-=19;});c.y-=10;}
  async function projectPdf(id,sheetOnly) {
    var p=U.get('projects',id);if(!p)return;
    var bytes=await U.makePdf(function(c){
      sheetHead(c,p);sheetTable(c,p);
      if(sheetOnly)return;
      heading(c,'Project Details');[['Firm',U.nm('firm',p.firm_id)],['Status',p.status],['Lead',U.leadNo(p.lead_id)],['Sheet Status',p.sheet_status]].forEach(function(x){pair(c,x[0],x[1]);});
      ['designs','recce','quotations'].forEach(function(coll){var rs=U.related(coll,p);if(!rs.length)return;heading(c,'Related '+coll);c.table([['No.',120],['Date',85],['Status',170],['Value / Units',140]],rs.map(function(r){return[r.no||'',U.dmy(r.date),r.status||'',coll==='quotations'?U.num(r.total):U.num(r.count||r.units)];}));});
      var jobs=U.by('jobs','project_id',id).filter(function(j){return j.project_id===id;});
      if(jobs.length){heading(c,'Jobs');c.table([['Job',110],['Date',85],['Target',85],['Status',120],['Items',115]],jobs.map(function(j){return[j.no,U.dmy(j.date),U.dmy(j.target),j.status,(j.items||[]).length];}));}
      var ds=U.by('dispatches','project_id',id).filter(function(d){return d.project_id===id;});if(ds.length){heading(c,'Delivery History');c.table([['Dispatch',160],['Date',90],['Quantity',100],['Remarks',165]],ds.map(function(d){return[d.no,U.dmy(d.date),(d.items||[]).reduce(function(t,i){return t+n(i.qty);},0),d.remarks||''];}));}
    });await U.savePdf(bytes,(sheetOnly?'Project-Sheet-':'Project-')+p.no.replace(/[\/\\]/g,'-')+'.pdf');
  }
  // Job Order: the old AppSheet layout, with each job item on a grey line and its parts and steps below it.
  async function jobBytes(id) {var j=U.get('jobs',id);if(!j)return null;var p=U.get('projects',j.project_id)||{},fm=U.get(U.m('firm'),p.firm_id)||{},cu=U.get(U.m('customers'),j.customer_id||p.customer_id)||{};
    var bytes=await U.makePdf(function(c){var X=c.M,TW=c.W-2*c.M,PAD=4,S=8.5,cx=function(t,f,s){return X+(TW-f.widthOfTextAtSize(t,s))/2;};
      c.need(120);c.text('JOB ORDER',cx('JOB ORDER',c.B,16),{size:16,bold:1});c.y-=18;
      if(fm.cin)c.text('CIN: '+fm.cin,X,{size:8,bold:1});if(fm.gst)c.text('GST: '+fm.gst,X+TW,{size:8,bold:1,right:1});c.y-=17;
      var fn=fm.name||'';c.text(fn,cx(fn,c.B,15),{size:15,bold:1});c.y-=14;
      c.wrap(String(fm.address||'').replace(/\s*\n\s*/g,', '),c.F,10,TW).forEach(function(ln){c.text(ln,cx(ln,c.F,10),{size:10});c.y-=13;});c.y-=4;
      c.text('Sl. No : '+(j.no||''),X,{size:10});c.text('Date : '+U.dmy(j.date),X+TW,{size:10,bold:1,right:1});c.y-=24;
      var info=function(rows){rows.forEach(function(r){var lw=c.B.widthOfTextAtSize(r[0],10);c.text(r[0],X,{size:10,bold:1});c.wrap(': '+(r[1]||''),c.F,10,TW-90).forEach(function(ln,k){c.text(ln,X+Math.max(lw+4,82),{size:10,y:c.y});c.y-=12.5;});});};
      info([['Project Owner',U.user(p.owner)],['Project Controller',U.user(p.controller)]]);c.y-=8;
      info([['Designer',U.jobDesigner(j)],['Party Name',U.nm('customers',j.customer_id||p.customer_id)],['Project No',p.no],['Address',cu.address]]);c.y-=12;
      var cols=[['Sl No.',0.07],['Particulars',0.22],['Specification',0.21],['Location',0.13],['Qty',0.08],['Sqft/Nos',0.1],['Steps',0.19]].map(function(x){return{t:x[0],w:TW*x[1]};});
      function row(vals,o){o=o||{};var ls=vals.map(function(v,i){return c.wrap(v==null?'':String(v),o.bold?c.B:c.F,S,cols[i].w-2*PAD);}),h=Math.max.apply(null,ls.map(function(l){return l.length;}))*S*1.35+2*PAD;
        c.need(h);var top=c.y,x=X;ls.forEach(function(l,i){c.box(x,top-h,cols[i].w,h,0.7,o.fill);var yy=top-PAD-S;l.forEach(function(ln){c.text(ln,x+PAD,{y:yy,size:S,bold:o.bold});yy-=S*1.35;});x+=cols[i].w;});c.y=top-h;}
      row(cols.map(function(k){return k.t;}),{bold:1});
      var size=function(w,h,u){return w||h?(!U.runInch(u)||w&&h?'':w?'Width ':'Height ')+[w,h].filter(Boolean).join(' x ')+(u?' '+u:''):'';},area=function(w,h,q,u){var a=U.qCalc({width:w,height:h,qty:q,uom:u}).area;return a===''?'':U.num(a);};
      (j.items||[]).forEach(function(it,i){var ps=U.PJ.partsOf(it),one=ps.length===1;
        row([i+1,(U.nm('items',it.item_id)||'')+(it.description?'\n'+it.description:''),size(it.width,it.height,it.uom),it.location||'',U.num(it.qty),area(it.width,it.height,it.qty,it.uom)||(U.perInch(it)?'Nos':it.uom||''),one?(ps[0].steps||[]).join(', '):ps.length?'':'Readymade'],{fill:0.86,bold:0});
        if(ps.length>1||one&&n(ps[0].pcs)>1)ps.forEach(function(pt,k){var u=pt.unit||'Inch';row([(i+1)+'.'+(k+1),(pt.name||'')+(pt.note?'\n'+pt.note:''),u==='Nos'?'':size(pt.width,pt.height,u),'',U.num(pt.qty)+(n(pt.pcs)>1?'\n('+U.num(pt.qty*pt.pcs)+' pcs)':''),u==='Nos'?'Nos':area(pt.width,pt.height,pt.qty*(n(pt.pcs)||1),u),(pt.steps||[]).join(', ')]);});
      });
      c.need(40);c.y-=22;var sg='Signature';c.text(sg,X+TW,{size:10,bold:1,right:1});c.hline(X+TW-c.B.widthOfTextAtSize(sg,10),X+TW,c.y-2,0.7);c.y-=10;
    });return bytes;}
  async function jobPdf(id) {var j=U.get('jobs',id),bytes=await jobBytes(id);if(bytes)await U.savePdf(bytes,'Job-Order-'+String(j.no||'').replace(/[\/\\\s]+/g,'-')+'.pdf');}
  U.jobPdf = jobPdf;
  // After a job is made its PDF goes with the "Job Created" WhatsApp messages (owner, 26/12/2026). It runs behind the screen; if it can't be made, the messages go as text.
  U.jobToWhatsApp = async function(id) {var S=window.UmangServer;if(!S||!S.jobPdf)return;var bytes=null;
    try{var need=['jobs','projects'].concat(['firm','customers','users','items','part-names'].map(U.m));need.forEach(U.watch);for(var i=0;i<100&&!(U.has.apply(U,need)&&U.get('jobs',id));i++)await new Promise(function(r){setTimeout(r,200);});bytes=await jobBytes(id);}catch(e){bytes=null;}
    for(var k=0;k<3;k++){try{await S.jobPdf(id,bytes);return;}catch(e){if(e&&e.code!=='unavailable')bytes=null;await new Promise(function(r){setTimeout(r,2000);});}}};

  U.page('projects.pending-delivery',function(){
    if(!U.base(['jobs','qc','dispatches',U.m('items')]))return U.loading;
    var st=U.st(), rows=U.PJ.jobItemsFlat(function(r){return r.p.status!=='Canceled'&&r.j.status!=='Canceled';}).map(function(r){var done=U.by('qc','job_id',r.j.id).filter(function(q){return q.job_id===r.j.id&&q.lid===r.it.lid;}).reduce(function(t,q){return t+n(q.passed);},0),sent=U.PJ.dispatched(r.j.id,r.it.lid);return Object.assign(r,{passed:done,delivered:sent,pending:Math.max(0,U.PJ.deliverable(r.j,r.it))});}).filter(function(r){return r.pending>0&&U.match(st,[r.p.no,U.jobItemNo(r.j,r.it),U.nm('customers',r.p.customer_id),r.it.description].join(' '),r.p.date,r);});
    return U.bar(st,[],true)+U.table([['Project',function(r){return E(r.p.no);}],['Job Item No.',function(r){return E(U.jobItemNo(r.j,r.it));}],['Customer',function(r){return E(U.nm('customers',r.p.customer_id));}],['Item',function(r){return E(U.nm('items',r.it.item_id)+' '+(r.it.description||''));}],['QC Passed',function(r){return r.passed;}],['Delivered',function(r){return r.delivered;}],['Pending Delivery',function(r){return r.pending;}],['Action',function(r){return U.btn('p-deliver',r.p.id,'Create Delivery',true);},'act']],rows,null,'No QC-passed items awaiting delivery.')+U.count(rows.length,'item');
  });

  // skip(kind, id, vendor): leaves a task out before its details are worked out.
  function outsourceRows(skip){
    var list=[],keep=function(kind,r,v){return!!v&&!(skip&&skip(kind,r.id,v));};
    ['recce','designs'].forEach(function(coll){U.rows(coll).filter(function(r){return keep(coll,r,r.vendor_id);}).forEach(function(r){list.push({id:coll+':'+r.id,source:coll==='recce'?'Recce':'Design',no:r.no,customer_id:r.customer_id,project_id:r.project_id,vendor:r.vendor_id,date:r.date,at:r.assignedAt||r.createdAt,due:r.target||r.due,status:r.status,owner:r.assigned_to||r.designer,remarks:r.remarks,route:coll==='recce'?'recce.master':'design.master'});});});
    U.rows('job_assign').filter(function(a){return keep('job_assign',a,a.vendor_id);}).forEach(function(a){var j=U.get('jobs',a.job_id)||{},p=U.get('projects',j.project_id)||{};list.push({id:'assignment:'+a.id,source:a.stage,no:U.jobItemNo(j,U.jobPart(j,a.lid,a.stage)),customer_id:p.customer_id,project_id:p.id,vendor:a.vendor_id,date:a.date,at:a.assignedAt||a.createdAt,due:a.target||j.target,status:a.closed||n(a.completed)>=n(a.qty)?'Completed':'In Progress',owner:a.assignee,remarks:U.num(a.completed)+' / '+U.num(a.qty),route:'projects.'+U.PJ.slug(a.stage)+'-master'});});
    // The Project Sheet's outsource fields are notes only: they never become Work Order tasks.
    U.rows('installations').filter(function(a){return keep('installations',a,a.vendor_id);}).forEach(function(a){var j=U.get('jobs',a.job_id)||{},p=U.get('projects',a.project_id)||{};list.push({id:'installation:'+a.id,source:'Installation',no:U.jobItemNo(j,U.jobPart(j,a.lid)),customer_id:p.customer_id,project_id:p.id,vendor:a.vendor_id,date:a.date,at:a.createdAt,due:a.target,status:a.closed||n(a.done)>=n(a.qty)?'Completed':'In Progress',owner:'',remarks:U.num(a.done)+' / '+U.num(a.qty),route:'projects.installation-master'});});
    U.rows('dispatches').filter(function(d){return d.mode_type==='Outsource'&&(!skip||keep('dispatches',d,d.party));}).forEach(function(d){list.push({id:'delivery:'+d.id,source:'Delivery',no:d.no,customer_id:d.customer_id,project_id:d.project_id,vendor:d.party,date:d.date,at:d.createdAt,due:d.date,status:'Completed',owner:d.delivered_by,remarks:d.remarks,route:'projects.delivered'});});return list;
  }
  U.outsourceRows = outsourceRows;
  ['all','pending','completed'].forEach(function(view){U.page('outsource.'+view,function(){if(!U.base(['recce','designs','projects','job_assign','jobs','dispatches']))return U.loading;var st=U.st(),all=outsourceRows().filter(function(r){return view==='all'||(view==='pending'?active(r):r.status==='Completed');}),vends=U.fopts(st,'vendor',all,function(r){return r.vendor;},function(id){return U.nm('vendors',id)||id;}),deps=U.fopts(st,'department',all,function(r){return r.source;},null,['Recce','Design'].concat(U.PJ.STAGES,['Project','Delivery','Installation']).map(function(x){return{id:x,name:x};})),rows=all.filter(function(r){return(!st.vendor||r.vendor===st.vendor)&&(!st.department||r.source===st.department)&&U.match(st,[r.source,r.no,r.remarks,U.nm('vendors',r.vendor),U.nm('customers',r.customer_id)].join(' '),r.date,r);});return U.bar(st,[{k:'vendor',label:'Vendor',first:'All vendors',opts:vends},{k:'department',label:'Department',first:'All departments',opts:deps}],true)+U.table([['Department',function(r){return E(r.source);}],['Reference',function(r){return '<a href="#'+r.route+'">'+E(r.no)+'</a>';}],['Project',function(r){return E(U.projNo(r.project_id));}],['Customer',function(r){return E(U.nm('customers',r.customer_id));}],['Vendor',function(r){return E(U.nm('vendors',r.vendor)||r.vendor);}],['Assigned',function(r){return'<span class="nowrap">'+U.dt(r.date,r.at)+'</span>';}],['Due',function(r){return U.dmy(r.due);}],['Status',function(r){return U.pill(r.status);}],['Overdue Days',function(r){return active(r)?daysLate(r.due):0;}],['Responsible',function(r){return E(U.user(r.owner));}],['Details',function(r){return E(r.remarks);}]],rows)+U.count(rows.length,'task');});});

  // Pending outsourced work split into tabs: one per department, or one per vendor.
  var OS_DEPTS=['Recce','Design','Printing','Laser','Fabrication','Cutting','Project'];
  U.act('os-tab',function(id){U.st().tab=id||'';U.render();});
  ['department','vendor'].forEach(function(kind){U.page('outsource.pending-'+kind,function(){
    if(!U.base(['recce','designs','projects','job_assign','jobs','dispatches']))return U.loading;
    var st=U.st(),key=kind==='department'?'source':'vendor',vname=function(v){return U.nm('vendors',v)||v||'No vendor';};
    var open=outsourceRows().filter(function(r){return active(r)&&U.match(st,[r.source,r.no,r.remarks,vname(r.vendor),U.nm('customers',r.customer_id)].join(' '),r.date,r);});
    var counts={};open.forEach(function(r){var k=r[key]||'';counts[k]=(counts[k]||0)+1;});
    var tabs=[{id:'',name:kind==='department'?'All departments':'All vendors',n:open.length}];
    if(kind==='department'){OS_DEPTS.concat(Object.keys(counts).filter(function(d){return OS_DEPTS.indexOf(d)===-1;})).forEach(function(d){if(counts[d]||d===st.tab)tabs.push({id:d,name:d||'Other',n:counts[d]||0});});}
    else Object.keys(counts).sort(function(a,b){return vname(a).localeCompare(vname(b));}).forEach(function(v){tabs.push({id:v,name:vname(v),n:counts[v]});});
    if(st.tab&&!tabs.some(function(t){return t.id===st.tab;}))st.tab='';
    var cur=st.tab||'',rows=open.filter(function(r){return!cur||(r[key]||'')===cur;});
    var bar='<div class="os-tabs" role="tablist" aria-label="'+(kind==='department'?'Departments':'Vendors')+'">'+tabs.map(function(t){var on=t.id===cur;return '<button type="button" role="tab" aria-selected="'+on+'" class="os-tab'+(on?' on':'')+(t.n?'':' zero')+'" data-a="os-tab" data-id="'+E(t.id)+'">'+E(t.name)+'<span class="os-n">'+t.n+'</span></button>';}).join('')+'</div>';
    var cols=[['Department',function(r){return E(r.source);}],['Reference',function(r){return '<a href="#'+r.route+'">'+E(r.no)+'</a>';}],['Project',function(r){return E(U.projNo(r.project_id));}],['Customer',function(r){return E(U.nm('customers',r.customer_id));}],['Vendor',function(r){return E(vname(r.vendor));}],['Assigned',function(r){return'<span class="nowrap">'+U.dt(r.date,r.at)+'</span>';}],['Due',function(r){return U.dmy(r.due);}],['Status',function(r){return U.pill(r.status);}],['Overdue Days',function(r){return daysLate(r.due);}],['Responsible',function(r){return E(U.user(r.owner));}],['Details',function(r){return E(r.remarks);}]];
    if(cur)cols=cols.filter(function(c){return c[0]!==(kind==='department'?'Department':'Vendor');});
    return U.bar(st,[],true)+bar+U.table(cols,rows,null,cur?'No pending tasks for '+(kind==='department'?cur:vname(cur))+'.':'No pending outsourced tasks.')+U.count(rows.length,'task');
  });});

  function daysLate(date){if(!date||date>=U.today())return 0;return Math.max(0,Math.floor((Date.parse(U.today()+'T00:00:00Z')-Date.parse(date.slice(0,10)+'T00:00:00Z'))/86400000));}
  U.opsLate=daysLate;
  // Dashboards share filters, actionable records, ageing and workload summaries.
  var dashboardConfig={leads:{coll:'leads',owner:'owner_id',due:function(r){return(r.last_fu||{}).next_date||r.date;},route:'master'},recce:{coll:'recce',owner:'assigned_to',due:function(r){return r.target;},route:'master'},design:{coll:'designs',owner:'designer',due:function(r){return r.due;},route:'master'},quotations:{coll:'quotations',owner:'sales_person',due:function(r){return r.next_fu||r.expiry||r.assigned_date;},route:'master'},projects:{coll:'projects',owner:'owner',due:function(r){return r.due;},route:'master'}};
  Object.keys(dashboardConfig).forEach(function(slug){U.page(slug+'.dashboard',function(){
    var cfg=dashboardConfig[slug];if(!U.base(['leads','recce','designs','quotations','projects','jobs','job_assign','qc','dispatches',U.m('lead-sources')]))return U.loading;
    var st=U.st(),all=U.rows(cfg.coll).filter(function(r){return(!st.who||r[cfg.owner]===st.who||r.assigned_to===st.who||r.controller===st.who)&&(!st.status||r.status===st.status)&&U.match(st,[r.no,r.lead_no,U.nm('customers',r.customer_id),r.remarks].join(' '),r.date||r.assigned_date||(r.createdAt||'').slice(0,10));}),open=all.filter(active),late=open.filter(function(r){return daysLate(cfg.due(r))>0;}),tiles=[['Total Records',all.length,cfg.route,all],['Open',open.length,cfg.route,open],['Overdue',late.length,cfg.route,late],['Completed / Successful',all.filter(function(r){return r.status==='Completed'||r.status==='Approved';}).length,cfg.route,all.filter(function(r){return r.status==='Completed'||r.status==='Approved';})]];
    if(slug==='projects'){var noJobs=open.filter(function(p){return U.PJ.openLines(p).length;});var noQ=open.filter(U.PJ.needQuote);tiles.push(['Projects Pending Quotation',noQ.length,'pending-quotation',noQ],['Pending Job Creation',noJobs.length,'pending-jobs',noJobs],['Projects In Progress',open.filter(U.PJ.working).length,'in-progress'],['Pending Create Project',U.PJ.approvedFree().length,'pending-create']);}
    if(slug==='projects'){
      var ids=new Set(all.map(function(p){return p.id;})),jobs=U.rows('jobs').filter(function(j){return ids.has(j.project_id)&&j.status!=='Canceled';}),ready=0;
      jobs.forEach(function(j){(j.items||[]).forEach(function(it){var passed=U.by('qc','job_id',j.id).filter(function(q){return q.job_id===j.id&&q.lid===it.lid;}).reduce(function(t,q){return t+n(q.passed);},0),sent=0;U.rows('dispatches').forEach(function(d){(d.items||[]).forEach(function(i){if(i.job_id===j.id&&i.lid===it.lid)sent+=n(i.qty);});});if(passed>sent)ready++;});});
      tiles.push(['Jobs in Progress',jobs.filter(active).length,'jobs-in-progress'],['Pending Delivery Items',ready,'pending-delivery'],['Quality Check Due',U.PJ.jobItemsFlat(function(r){return ids.has(r.p.id)&&r.j.status!=='Completed'&&U.PJ.qcDue(r.j,r.it)>0;}).length,'quality-check-due']);
    }
    if(slug==='quotations'){var pending=all.filter(function(q){return U.PJ.approvedFree().some(function(x){return x.id===q.id;});}),approved=all.filter(function(q){return q.status==='Approved';});tiles.push(['Pending Create Project',pending.length,'pending-create',pending],['Pipeline Value',U.inr(open.reduce(function(t,q){return t+n(q.total);},0))||'₹0','master',open],['Success Rate',all.length?Math.round(approved.length/all.length*100)+'%':'0%','master',approved]);}
    if(slug==='leads'){var quotes=U.rows('quotations'),converted=all.filter(function(l){return quotes.some(function(q){return q.lead_id===l.id&&q.status==='Approved';});}),unassigned=open.filter(function(l){return!l.assigned_to;});tiles.push(['Unassigned',unassigned.length,'pending-assignee',unassigned],['Conversion Rate',all.length?Math.round(converted.length/all.length*100)+'%':'0%','master',converted],['No Follow-up Recorded',open.filter(function(l){return!l.last_fu;}).length,'master',open.filter(function(l){return!l.last_fu;})]);}
    if(slug==='recce')tiles.push(['Pending PPT',all.filter(function(r){return r.ppt_by&&!r.ppt;}).length,'pending-ppt']);
    if(slug==='design')tiles.push(['Pending Approval',all.filter(function(d){return n((d.done||{}).completed)>n((d.done||{}).approved);}).length,'client-approval']);
    var statusOpts=Array.from(new Set(U.rows(cfg.coll).map(function(r){return r.status;}).filter(Boolean))).sort().map(function(x){return{id:x,name:x};});
    var html=U.bar(st,[{k:'who',label:'Employee',first:'All employees',opts:U.mact('users')},{k:'status',label:'Status',first:'All statuses',opts:statusOpts}],true)+'<p class="mf-hint">Date filters use record creation dates. Overdue uses the next follow-up or target date. Click a figure to inspect its records.</p>'+U.kpis(slug,tiles);
    var stages={};all.forEach(function(r){var key=r.status||'Unspecified',group=stages[key]||(stages[key]={status:key,count:0,value:0,units:0});group.count++;group.value+=n(r.total||r.estimate);group.units+=n(r.count||r.units);});
    html+='<section class="ld-card"><h3>Pipeline by Stage</h3>'+U.table([['Stage',function(r){return E(r.status);}],['Records',function(r){return r.count;}],[slug==='leads'?'Estimate Value':slug==='quotations'?'Quotation Value':'Designs / Sites',function(r){return slug==='leads'||slug==='quotations'?r.value:r.units;}]],Object.values(stages))+'</section>';
    var age=[0,0,0,0];open.forEach(function(r){var d=daysLate(cfg.due(r));if(d)age[d<=7?0:d<=15?1:d<=30?2:3]++;});
    html+='<section class="ld-card"><h3>Overdue Ageing</h3>'+U.table([['1–7 Days',function(){return age[0];}],['8–15 Days',function(){return age[1];}],['16–30 Days',function(){return age[2];}],['Over 30 Days',function(){return age[3];}]],[{}])+'</section>';
    var workload={};all.forEach(function(r){var id=r[cfg.owner]||r.assigned_to||'unassigned',w=workload[id]||(workload[id]={id:id,total:0,open:0,overdue:0});w.total++;if(active(r))w.open++;if(active(r)&&daysLate(cfg.due(r)))w.overdue++;});
    html+='<section class="ld-card"><h3>Team Workload</h3>'+U.table([['Employee',function(w){return E(U.user(w.id)||'Unassigned');}],['Total',function(w){return w.total;}],['Open',function(w){return w.open;}],['Overdue',function(w){return w.overdue;}]],Object.values(workload))+'</section>';
    if(slug==='leads'){var sources={};all.forEach(function(l){var id=l.lead_source_id||'',s=sources[id]||(sources[id]={id:id,count:0,won:0});s.count++;if(U.by('quotations','lead_id',l.id).some(function(q){return q.lead_id===l.id&&q.status==='Approved';}))s.won++;});html+='<section class="ld-card"><h3>Lead Sources</h3>'+U.table([['Source',function(s){return E(U.nm('lead-sources',s.id)||'Unspecified');}],['Leads',function(s){return s.count;}],['Converted',function(s){return s.won;}]],Object.values(sources))+'</section>';}
    var priorities=open.slice().sort(function(a,b){return daysLate(cfg.due(b))-daysLate(cfg.due(a));});
    html+='<section class="ld-card"><h3>Open Work — Oldest Overdue First</h3>'+U.table([['Reference',function(r){return E(r.no||r.lead_no||'Awaiting number');}],['Customer',function(r){return E(U.nm('customers',r.customer_id));}],['Status',function(r){return U.pill(r.status);}],['Responsible',function(r){return E(U.user(r[cfg.owner]||r.assigned_to));}],['Due',function(r){return U.dmy(cfg.due(r));}],['Overdue Days',function(r){return daysLate(cfg.due(r));}],['Action',function(r){if(slug==='projects')return U.btn('p-view',r.id,'View');if(slug==='quotations')return U.btn('q-view',r.id,'View');if(slug==='design')return U.btn('design-history',r.id,'View');if(slug==='recce')return U.btn('recce-history',r.id,'View');return '<a href="#leads.master">Open Leads</a>';},'act']],priorities,null,'No open work for these filters.')+'</section>';return html;
  });});
  // The original Leads renderer owns its dashboard route. Yield that route to shared pages.
  (window.UmangPages||[]).forEach(function(handler){var has=handler.has;if(has('leads','dashboard')&&!has('design','dashboard'))handler.has=function(slug,key){return slug==='leads'&&key==='dashboard'?false:has(slug,key);};});

  // Add UI controls to legacy tables and dialogs, which predate U.table.
  var queued=false;
  function positionExcel() {
    var title=document.getElementById('page-title'),head=title.closest('.export-title-row');
    if(!head){head=document.createElement('div');head.className='export-title-row';title.before(head);head.appendChild(title);}
    var roots=['master-view','leads-live','mod-live'].map(function(id){return document.getElementById(id);}),root=roots.find(function(r){return !r.hidden&&r.offsetParent!==null;});
    head.querySelectorAll('[data-ops="excel"]').forEach(function(b){var members=excelGroups.get(b)||[b];if(!root||b.dataset.exportRoot!==root.id||members.some(function(m){var t=excelTables.get(m);return t?!t.isConnected:!m._excelHost||!m._excelHost.isConnected;}))b.remove();});
    if(!root)return;
    var icons=Array.from(root.querySelectorAll('[data-ops="excel"]:not([data-excel-group])')).concat(Array.from(head.querySelectorAll('[data-ops="excel"]:not([data-excel-group])')));
    icons.forEach(function(b){var owner=b.closest('[data-export]'),t=excelTables.get(b)||(owner?owner.querySelector('table'):b.hasAttribute('data-master-export')?root.querySelector('table'):null);if(t)excelTables.set(b,t);b._excelHost=b._excelHost||b.parentElement;b.dataset.exportRoot=root.id;});
    var previous=root.querySelector('[data-excel-group]')||head.querySelector('[data-excel-group]'),button;
    if(icons.length>1){button=previous||document.createRange().createContextualFragment(U.excelButton()).firstElementChild;button.dataset.excelGroup='1';button.dataset.exportRoot=root.id;button.title='Download Excel — all tables in this view';button.setAttribute('aria-label','Download Excel — all tables in this view');excelGroups.set(button,icons);icons.forEach(function(b){b.hidden=true;});}
    else {if(previous)previous.remove();button=icons[0];if(button)button.hidden=false;}
    head.parentElement.querySelectorAll('[data-ops="list-pdf"]').forEach(function(b){if(b._xl!==button)b.remove();});
    if(!button)return;
    var invoice=location.hash.slice(1).split('.')[0]==='invoices',filter=root.querySelector('.mv-bar .mv-ficon');
    if(!invoice&&filter){if(filter.nextElementSibling!==button)filter.after(button);}
    else if(button.parentElement!==head)head.appendChild(button);
    var pdf=button.nextElementSibling;
    if(!pdf||pdf._xl!==button){head.parentElement.querySelectorAll('[data-ops="list-pdf"]').forEach(function(b){b.remove();});pdf=document.createElement('button');pdf.type='button';pdf.className=button.className;pdf.classList.remove('master-excel');pdf.classList.add('list-pdf');pdf.dataset.ops='list-pdf';pdf.title='Download PDF';pdf.setAttribute('aria-label','Download PDF');pdf.innerHTML=U.pdfIcon;pdf._xl=button;button.after(pdf);}
    if(pdf.disabled!==button.disabled&&!pdf.hasAttribute('aria-busy')&&!button.hasAttribute('aria-busy'))pdf.disabled=button.disabled;
  }
  function enhance(){queued=false;
    document.querySelectorAll('.mv-table-wrap').forEach(function(w){if(w.dataset.mobileScroll)return;w.dataset.mobileScroll='1';w.setAttribute('tabindex','0');w.setAttribute('role','region');w.setAttribute('aria-label','Scrollable data table');var hint=document.createElement('p');hint.className='mobile-table-hint';hint.textContent='Swipe the table sideways to view all columns.';w.before(hint);});
    document.querySelectorAll('table.mv-table').forEach(function(t){if(t.closest('#master-view')||t.closest('#qi-wrap')||t.closest('#u-pform')||t.closest('[data-export]')||t.closest('.detail-view')||t.dataset.opsExport)return;t.dataset.opsExport='1';var holder=document.createElement('div');holder.innerHTML=U.excelButton();var b=holder.firstElementChild;excelTables.set(b,t);t.parentElement.prepend(b);});
    positionExcel();
    document.querySelectorAll('select').forEach(function(sel){if(sel.closest('#u-modal')||sel.disabled||!(/customer_id$/.test(sel.name||sel.id)||/cust|customer/.test(sel.name||sel.dataset.uf||sel.id)&&Array.from(sel.options).some(function(o){return U.mrows('customers').some(function(c){return c.id===o.value;});})))return;if(sel.dataset.opsPlus||!U.mayAdd('customers'))return;sel.dataset.opsPlus='1';var parent=sel,ss=sel._ssBtn,wrap=document.createElement('div');wrap.className='sel-add';parent.before(wrap);wrap.append(parent);if(ss)wrap.append(ss);var b=document.createElement('button');b.type='button';b.className='sel-plus';b.textContent='+';b.title='Add Customer';b.setAttribute('aria-label','Add Customer');b.dataset.ops='customer';b.dataset.select=sel.id;wrap.append(b);});
    
    document.querySelectorAll('[data-a="j-view"]').forEach(function(b){if(b.parentElement.querySelector('[data-ops="job-pdf"]'))return;var n=makeButton('job-pdf',b.dataset.id,'Job PDF');if(b.classList.contains('ico-act')){var w=document.createElement('span');w.innerHTML=window.UmangIcons.buttons(n.outerHTML);n=w.firstElementChild;}b.after(n);});
    var modal=document.querySelector('#u-modal .pd-acts');if(modal&&!modal.querySelector('[data-ops="project-pdf"]')){var st=modal.querySelector('[data-a^="p-"]'),ref=modal.closest('#u-modal').dataset.projectId||(st&&st.dataset.id);if(ref){modal.insertAdjacentHTML('beforeend',pdfButton('project-pdf',ref,'Project Details PDF')+pdfButton('project-sheet',ref,'Project Sheet PDF'));var p=U.get('projects',ref);if(p){var rel='';[['designs','Design','design-history'],['recce','Recce','recce-history'],['quotations','Quotation','q-view']].forEach(function(def){var rows=U.related(def[0],p);if(!rows.length)return;rel+='<section class="ld-card"><div class="ld-card-title"><span>Related '+def[1]+'s</span><b>'+rows.length+'</b></div><div class="mv-table-wrap"><table class="mv-table"><thead><tr><th>Reference</th><th>Status</th><th>Documents</th><th>Action</th></tr></thead><tbody>';rows.forEach(function(r){rel+='<tr><td>'+E(r.no||'')+'</td><td>'+U.pill(r.status)+'</td><td>'+U.fileLinks([r.doc,r.ppt].filter(Boolean),'Link')+'</td><td>'+U.btn(def[2],r.id,'View')+'</td></tr>';});rel+='</tbody></table></div></section>';});modal.closest('.fu-card').querySelector('#u-mform').before(document.createRange().createContextualFragment(rel));}}}
    relInvoices();
    document.querySelectorAll('button:disabled').forEach(function(b){if(/Saving|Making PDF|Uploading|Loading/.test(b.textContent)&&!b.querySelector('.ops-spinner'))b.insertAdjacentHTML('afterbegin','<span class="ops-spinner"></span>');});
    document.querySelectorAll('p.mv-note,p.mf-hint').forEach(function(p){if(/^Loading/.test(p.textContent.trim())&&!p.querySelector('.ops-spinner'))p.insertAdjacentHTML('afterbegin','<span class="ops-spinner"></span>');});
  }
  // Related Invoices of Project Details (owner, 31/12/2026), below the other Related tables, for people who may open Invoices. They may arrive after the popup is open.
  function mayInvoices(){var A=window.UmangAuth||{};return !!A.full||!Array.isArray(A.allowed)||A.allowed.some(function(k){return k.indexOf('invoices.')===0;});}
  function relInvoices(){var m=document.getElementById('u-modal'),id=m&&m.dataset.projectId,form=m&&m.querySelector('#u-mform');if(!id||!form||!m.querySelector('.pd-acts')||m.querySelector('[data-rel="invoices"]')||!mayInvoices()||!U.need(['invoices']))return;
    var rows=U.by('invoices','project_id',id).filter(function(i){return i.project_id===id;}).sort(function(a,b){return String(a.date).localeCompare(String(b.date))||String(a.createdAt||'').localeCompare(String(b.createdAt||''));});if(!rows.length)return;
    form.before(document.createRange().createContextualFragment('<section class="ld-card" data-rel="invoices"><div class="ld-card-title"><span>Related Invoices</span><b>'+rows.length+'</b></div><div class="mv-table-wrap"><table class="mv-table"><thead><tr><th>Invoice No.</th><th>Date</th><th style="text-align:right">Amount</th><th style="text-align:right">Balance</th><th>Payment Status</th><th>Documents</th></tr></thead><tbody>'+rows.map(function(i){var off=i.status==='Canceled';
      return'<tr><td><b class="nowrap">'+E(i.no||'')+'</b></td><td>'+U.dtc(i)+'</td><td class="numcell nowrap">'+U.money(i.after)+'</td><td class="numcell nowrap">'+(off?'':U.money(U.INV.bal(i)))+'</td><td>'+(off?U.pill('Canceled','off'):U.pill(i.payment,i.payment==='Fully Paid'?'on':'warn'))+'</td><td>'+U.fileLink(i.pdf,'Link')+'</td></tr>';}).join('')+'</tbody></table></div></section>'));}
  function makeButton(kind,id,label){var d=document.createElement('span');d.innerHTML=pdfButton(kind,id,label);return d.firstElementChild;}
  new MutationObserver(function(){if(!queued){queued=true;requestAnimationFrame(enhance);}}).observe(document.body,{childList:true,subtree:true});
  document.addEventListener('click',function(e){var action=e.target.closest('#u-modal [data-a]');if(action&&action.dataset.a.indexOf('p-')!==0&&P.acts[action.dataset.a]){P.acts[action.dataset.a](action.dataset.id,action);return;}var b=e.target.closest('[data-ops]');if(!b)return;e.preventDefault();var act=b.dataset.ops;if(act==='customer'){customerAdd(document.getElementById(b.dataset.select));return;}working(async function(){b.disabled=true;if(act==='excel'||act==='list-pdf')b.setAttribute('aria-busy','true');try{if(act==='excel')await exportTable(b);if(act==='list-pdf')await listPdf(b._xl);if(act==='project-sheet'||act==='project-pdf')await projectPdf(b.dataset.id,act==='project-sheet');if(act==='job-pdf')await jobPdf(b.dataset.id);}catch(error){U.flash(U.err(error));}finally{b.disabled=false;b.removeAttribute('aria-busy');}},act==='excel'?'Preparing Excel…':'Preparing PDF…');});
  U.onChange(function(){if(!queued){queued=true;requestAnimationFrame(enhance);}});enhance();
})();
