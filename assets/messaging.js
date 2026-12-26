/* Master Data › Message Settings and Message Log: the WhatsApp account, department groups, and which
   messages and daily summaries go to which group. Sending happens on the server (api/messaging.php). */
(function(){'use strict';
var U=window.U,E=U.esc;
// Instant messages in sections: [section name, [message keys]]
var SECTIONS=[['Leads, Recce, Design and Quotations',['new_lead','estimate_updated','lead_assigned','recce_assigned','recce_updated','design_assigned','design_updated','quotation_assigned','quotation_made','quotation_checked','quotation_sent','quotation_status','follow_up','lead_canceled']],
 ['Projects and Jobs',['project_created','project_canceled','project_completed','job_created']],
 ['Delivery and Invoice',['delivery_created','installation_done','invoice_created']],
 ['Complaints',['complaint_logged','complaint_assigned','complaint_updated']]];
var INSTANT=[].concat.apply([],SECTIONS.map(function(x){return x[1];}));
var FILEEV={job_created:'Job Order PDF',project_completed:'Completion certificate',installation_done:'Installation certificate',invoice_created:'Invoice PDF',complaint_logged:'Complaint photo',complaint_assigned:'Complaint photo',complaint_updated:'Update photo'};
var FILEDEF={job_created:'all',project_completed:'all',installation_done:'all',invoice_created:'person',complaint_logged:'all',complaint_assigned:'all',complaint_updated:'all'};
var SUMMARY=['daily_outcomes','not_assigned','no_action','recce_progress','design_progress','q_prepare','q_check','q_send','q_client','pending_project'];
var WHEN={project_created:'A project is created',project_canceled:'A project is canceled',project_completed:'A project is completed',job_created:'A production job is created',delivery_created:'A delivery (challan) is added',installation_done:'The installation certificate is uploaded',invoice_created:'An invoice is added',complaint_logged:'A complaint is logged',complaint_assigned:'A complaint is assigned',complaint_updated:'A complaint update is saved',new_lead:'A lead is added',estimate_updated:'The estimate on a lead changes',lead_assigned:'A lead is assigned or reassigned',recce_assigned:'A recce is created',recce_updated:'A recce update is saved',design_assigned:'A design job is created',design_updated:'Designs are completed or approved',quotation_assigned:'A quotation is assigned to prepare',quotation_made:'A quotation is prepared',quotation_checked:'A quotation is checked',quotation_sent:'A quotation is sent to the client',quotation_status:'The client approves or rejects',follow_up:'A follow-up is saved',lead_canceled:'A lead is canceled',
 daily_outcomes:'Approved, rejected and canceled today',not_assigned:'Leads with no assignee, by owner',no_action:'No assignee, recce, design or quotation',recce_progress:'Recce with pending sites, by surveyor',design_progress:'Design jobs with pending designs, by designer',q_prepare:'Assigned, not prepared, by preparer',q_check:'Prepared, not checked',q_send:'Checked, not sent, by check date',q_client:'Sent, waiting for the client, by sent date',pending_project:'Approved, project not created'};
var PERSON={lead_assigned:'Assignee',recce_assigned:'Surveyor',design_assigned:'Designer',quotation_assigned:'Preparer',quotation_made:'Checker',project_created:'Controller',project_canceled:'Controller',project_completed:'Controller',job_created:'Controller',installation_done:'Controller',invoice_created:'Controller',complaint_assigned:'Assignee'};
var DEFGROUPS=[['director','Director'],['sales','Leads'],['recce','Recce'],['design','Design'],['quotation','Quotation'],['followup','Follow-up'],['projects','Projects'],['job','Job'],['delivery','Delivery'],['invoice','Invoice'],['complaints','Complaints']];
var DEFMAP={project_created:['projects'],project_canceled:['projects'],project_completed:['projects'],job_created:['job'],delivery_created:['delivery'],installation_done:['delivery'],invoice_created:['invoice'],complaint_logged:['complaints'],complaint_assigned:['complaints'],complaint_updated:['projects'],new_lead:['sales'],estimate_updated:['sales'],lead_assigned:['sales'],recce_assigned:['recce'],recce_updated:['recce'],design_assigned:['design'],design_updated:['design'],quotation_assigned:['quotation'],quotation_made:['director','quotation'],quotation_checked:['quotation'],quotation_sent:['quotation'],quotation_status:['sales','director'],follow_up:['followup'],lead_canceled:['director'],
 daily_outcomes:['director'],not_assigned:['director'],no_action:['director'],recce_progress:['recce'],design_progress:['design'],q_prepare:['quotation'],q_check:['quotation'],q_send:['quotation'],q_client:['sales'],pending_project:['director']};
var DAYS=[[1,'Mon'],[2,'Tue'],[3,'Wed'],[4,'Thu'],[5,'Fri'],[6,'Sat'],[7,'Sun']];
var ST=null,stLoading=false,D=null,LOG=null,logLoading=false,busy='';
function api(cmd,extra){if(!window.UmangServer||!window.UmangServer.msg)return Promise.reject({msg:'WhatsApp messages need the connected database service.'});return window.UmangServer.msg(Object.assign({cmd:cmd},extra||{}));}
function err(e){return(e&&(e.msg||e.message))||'Something went wrong.';}
function doc(){return U.rows('app_settings').find(function(r){return r.key==='messaging';})||null;}
function title(k){return ST&&ST.events&&ST.events[k]?ST.events[k].title:k;}
function draft(){if(D)return D;var s=doc()||{},v2=(+s.groups_v||0)>=2,had=s.groups||[];D={groups:[],events:{},quiet:Object.assign({from:'21:00',to:'08:00',off:false},s.quiet||{})};
 // The groups are fixed (owner, 26/12/2026); only the Group ID is filled in. A group of the older list stays only if it has an ID.
 DEFGROUPS.forEach(function(g){var o=had.find(function(x){return x.key===g[0];})||{};D.groups.push({key:g[0],name:g[1],gid:o.gid||'',active:o.active!==false});});
 had.forEach(function(x){if(x.gid&&!D.groups.some(function(g){return g.key===x.key;}))D.groups.push(JSON.parse(JSON.stringify(x)));});
 var there=function(k){return D.groups.some(function(g){return g.key===k;});};
 INSTANT.concat(SUMMARY).forEach(function(k){var c=(s.events||{})[k];var known=!!c;c=c||{};var job=k==='job_created'&&!v2;D.events[k]={on:c.on!==undefined?!!c.on:true,groups:(known&&c.groups&&!job?c.groups:DEFMAP[k]||[]).filter(there),person:job?false:c.person!==undefined?!!c.person:!!PERSON[k]&&k!=='job_created',attach:(k==='job_created'&&!s.job_pdf?'':c.attach)||FILEDEF[k]||'none',time:c.time||'09:30',days:c.days?c.days.slice():[1,2,3,4,5,6]};});return D;}
// Read every input into the draft before re-drawing, so nothing typed is lost.
function readDom(){if(!D)return;var root=document.getElementById('msx');if(!root)return;
 root.querySelectorAll('[data-g]').forEach(function(r){var g=D.groups[+r.dataset.g];if(!g)return;g.gid=r.querySelector('.msx-gid').value.trim();g.active=r.querySelector('.msx-gon').checked;});
 root.querySelectorAll('[data-ev]').forEach(function(r){var e=D.events[r.dataset.ev];e.on=r.querySelector('.msx-on').checked;e.groups=[].map.call(r.querySelectorAll('.msx-eg:checked'),function(c){return c.value;});var p=r.querySelector('.msx-person');if(p)e.person=p.checked;var f=r.querySelector('.msx-attach');if(f)e.attach=f.value;var t=r.querySelector('.msx-time');if(t)e.time=t.value||'09:30';var ds=r.querySelectorAll('.msx-day');if(ds.length)e.days=[].filter.call(ds,function(c){return c.checked;}).map(function(c){return+c.value;});});
 var q=root.querySelector('#msx-qfrom');if(q){D.quiet.from=q.value;D.quiet.to=root.querySelector('#msx-qto').value;D.quiet.off=root.querySelector('#msx-qoff').checked;}}
function load(){if(ST||stLoading)return;stLoading=true;api('status').then(function(r){ST=r;stLoading=false;U.paint();},function(e){ST={error:err(e)};stLoading=false;U.paint();});}
function gList(){return D.groups.filter(function(g){return g.key;});}
// Example messages shown in the preview and sent by "Send test". Real messages use the record's own details.
var X={lead:[['Lead No','26-27/112'],['Date','13/11/2026'],['Customer','Brahmaputra Motors'],['Category','Signage'],['Sub-Category','LED Board']],q:[['Quotation No','UMANG-26-27-0418']],p:[['Project No','26-27/45'],['Customer','Brahmaputra Motors'],['Firm Name','Umang Communications'],['Category','Signage']]};
var SAMPLE={new_lead:['New Lead',[['Lead Assignee','Sita Rao']].concat(X.lead,[['Source','WhatsApp'],['Firm Name','Umang Communications'],['Owner','Ravi Kumar'],['Estimate Value','₹1,25,000']])],
 estimate_updated:['Estimate Updated',X.lead.concat([['Owner','Ravi Kumar'],['Estimate Value','₹1,50,000']])],
 lead_assigned:['Lead Assigned',X.lead.concat([['Source','WhatsApp'],['Owner','Ravi Kumar'],['Lead Assignee','Sita Rao']])],
 recce_assigned:['Recce Assigned',[['Recce No','REC-26-27/31'],['Lead No','26-27/112'],['Customer Name','Brahmaputra Motors'],['Recce Assigned To','Bhaskar Gogoi'],['Assignment Date','13/11/2026'],['Target Date','15/11/2026'],['Units Assigned','4']]],
 recce_updated:['Recce Updated',[['Recce No','REC-26-27/31'],['Customer','Brahmaputra Motors'],['Recce By','Bhaskar Gogoi'],['Target Date','15/11/2026'],['Completed','3'],['Denied','1'],['Pending','0'],['Remarks','Site 4 shop closed'],['Update Date','14/11/2026']]],
 design_assigned:['Design Assigned',[['Design Assigned To','Mitali Saikia'],['Design No','DSN-26-27/18'],['Lead No','26-27/112'],['Customer Name','Brahmaputra Motors'],['Assignment Date','13/11/2026'],['Due Date','16/11/2026'],['Units Assigned','3']]],
 design_updated:['Design Updated',[['Design No','DSN-26-27/18'],['Customer','Brahmaputra Motors'],['Designer','Mitali Saikia'],['Completed','3'],['Remarks','Shared with client'],['Completion Date','15/11/2026']]],
 quotation_assigned:['Quotation Assigned',X.lead.concat([['Owner','Ravi Kumar'],['Assigned To','Dipankar Sarma'],['Assigned Date','13/11/2026']])],
 quotation_made:['Quotation Made',X.lead.concat([['Owner','Ravi Kumar'],['Prepared By','Dipankar Sarma'],['Prepared Date','14/11/2026']],X.q,[['Amount','₹1,85,000']])],
 quotation_checked:['Quotation Checked',X.lead.concat(X.q,[['Checked By','Priya Das'],['Checked Date','14/11/2026'],['Status','Checked']])],
 quotation_sent:['Quotation Sent',X.lead.concat(X.q,[['Sent By','Ravi Kumar'],['Sent Date','14/11/2026'],['Sent Through','WhatsApp'],['Next Follow Up','17/11/2026']])],
 quotation_status:['Quotation Status Updated',X.lead.concat(X.q,[['Quotation Status','Approved'],['Amount','₹1,85,000'],['Update Date','18/11/2026'],['Updated By','Ravi Kumar']])],
 follow_up:['Follow Up Done',X.lead.concat([['Quotation No','UMANG-26-27-0418'],['Status','Follow Up Again'],['Follow Up By','Ravi Kumar'],['Follow-up Date','17/11/2026'],['Next Follow Up Date','20/11/2026'],['Remarks','Client will confirm after meeting']])],
 lead_canceled:['Cancel Leads',[['Lead No','26-27/112'],['Firm Name','Umang Communications']].concat(X.lead.slice(1),[['Owner','Ravi Kumar'],['Cancel Date','20/11/2026'],['Cancel By','Ravi Kumar'],['Cancel Reason','Price too high – went with local vendor']])],
 project_created:['New Project',[['Date','19/11/2026']].concat(X.p,[['Project Controller','Sita Rao'],['Project Owner','Ravi Kumar'],['Target Date','30/11/2026']])],
 project_canceled:['Project Canceled',X.p.concat([['Cancel Date','21/11/2026'],['Cancel By','Ravi Kumar'],['Cancel Reason','Client postponed']])],
 project_completed:['Project Completed',X.p.concat([['Project Date','19/11/2026'],['Complete Date','29/11/2026'],['Complete By','Sita Rao']])],
 job_created:['Job Created',[['Job Date','20/11/2026'],['Job No.','26-27 - 88'],['Customer','Brahmaputra Motors'],['Prepared By','Mitali Saikia'],['Project No.','26-27/45'],['Work','Printing, Fabrication']],'*Items:*\n1. LED glow sign 8×3 ft × 2 (Printing, Fabrication)\n2. Vinyl sticker × 10 (Printing)'],
 delivery_created:['Delivery Challan',[['Challan Date','27/11/2026'],['Challan No.','DSP - 26-27 - 0102'],['Customer','Brahmaputra Motors'],['Project','26-27/45'],['Qty Delivered','12'],['Delivered By','Nayan Kalita'],['Delivery Mode','Inhouse'],['Vehicle','AS01 AB 1234'],['Installation','Required']],'*Item Details:*\n1. LED glow sign 8×3 ft × 2\n2. Vinyl sticker × 10'],
 installation_done:['Installation Completed',[['Challan No.','DSP - 26-27 - 0102'],['Customer','Brahmaputra Motors'],['Project','26-27/45'],['Installation Date','28/11/2026'],['Installed By','Nayan Kalita']]],
 invoice_created:['Invoice Created',[['Customer','Brahmaputra Motors'],['Project','26-27/45'],['Invoice Date','29/11/2026'],['Invoice Number','UC/26-27/311'],['Bill Type','Full'],['Created By','Accounts']]],
 complaint_logged:['Complaint Logged',[['Complaint No','CMP-2611-00007'],['Date','05/12/2026'],['Type','Electrical / lighting'],['Priority','High'],['Issue','Glow sign light not working'],['Customer','Brahmaputra Motors'],['Project Name','26-27/45'],['Project Controller','Sita Rao']]],
 complaint_assigned:['Complaint Assign',[['Assign Date','05/12/2026'],['Complaint No','CMP-2611-00007'],['Issue','Glow sign light not working'],['Customer','Brahmaputra Motors'],['Project Name','26-27/45'],['Project Controller','Sita Rao'],['Assign To','Nayan Kalita'],['Target Date','07/12/2026']]],
 complaint_updated:['Complaint Updated',[['Action Date','06/12/2026'],['Complaint No','CMP-2611-00007'],['Issue','Glow sign light not working'],['Customer','Brahmaputra Motors'],['Project Name','26-27/45'],['Update Status','Resolved'],['Update Remark','Driver replaced'],['Update By','Nayan Kalita']]]};
function sampleText(k){var s=SAMPLE[k];if(!s)return'';return'*'+s[0]+'*\n\n'+s[1].map(function(r){return'*'+r[0]+':* '+r[1];}).join('\n')+(s[2]?'\n\n'+s[2]:'');}
// WhatsApp formatting: *bold*
function waHtml(t){return E(t).replace(/\*([^*\n]+)\*/g,'<b>$1</b>').replace(/\n/g,'<br>');}
var TAB='instant',SEL='quotation_made',STATS=null,statsLoading=false,PREV={};
function loadStats(){if(STATS||statsLoading)return;statsLoading=true;api('stats').then(function(r){STATS=r.stats||{};statsLoading=false;U.paint();},function(){STATS={};statsLoading=false;});}
function gName(key){var g=D.groups.find(function(x){return x.key===key;});return g?g.name||'Unnamed':'';}
function gReady(key){var g=D.groups.find(function(x){return x.key===key;});return!!(g&&g.gid&&g.active!==false);}
function listItem(k){var e=D.events[k],names=e.groups.map(gName).filter(Boolean),missing=e.groups.filter(function(x){return!gReady(x);}).length;
 return'<button type="button" class="msb-li'+(SEL===k?' on':'')+'" data-a="msb-pick" data-id="'+k+'"><span class="msb-dot'+(e.on&&e.groups.length?'':' off')+'"></span><span class="msb-lt"><b>'+E(title(k))+'</b><small>'+(names.length?E(names.join(', ')):'<i>No group chosen</i>')+(missing&&e.on?' <em title="Some groups have no ID yet">⚠</em>':'')+'</small></span></button>';}
function listHtml(){var secs=TAB==='daily'?[['Daily summaries',SUMMARY]]:SECTIONS;
 return'<div class="msb-list"><input type="search" class="msb-search" id="msb-q" placeholder="Search messages" value="'+E(PREV._q||'')+'">'+secs.map(function(s){var ks=s[1].filter(function(k){var q=(PREV._q||'').toLowerCase();return!q||title(k).toLowerCase().indexOf(q)>=0||(WHEN[k]||'').toLowerCase().indexOf(q)>=0;});return ks.length?'<div class="msb-lh">'+E(s[0])+'</div>'+ks.map(listItem).join(''):'';}).join('')+'</div>';}
function detailHtml(k){var e=D.events[k],sum=SUMMARY.indexOf(k)>=0,sec=sum?'Daily summary':'Instant message · '+(SECTIONS.find(function(s){return s[1].indexOf(k)>=0;})||['',''])[0],st=(STATS||{})[k]||{today:0,week:0,failed:0},first=e.groups.find(gReady);
 var h='<div class="msb-det" data-ev="'+k+'"><div class="msb-dh"><div><div class="ldx-eyebrow">'+E(sec)+'</div><h2>'+E(title(k))+'</h2><p>'+E(sum?'Sent once a day: '+(WHEN[k]||''):'Sent when '+(WHEN[k]||'').charAt(0).toLowerCase()+(WHEN[k]||'').slice(1)+'.')+'</p></div><label class="msx-sw msb-on" title="Switch this message on or off"><input type="checkbox" class="msx-on"'+(e.on?' checked':'')+'><span></span></label></div>';
 h+='<div class="msb-grid"><div>';
 h+='<div class="msb-fl">Send to groups</div><div class="msb-chips">'+(gList().length?gList().map(function(g){var on=e.groups.indexOf(g.key)>=0;return'<label class="msx-chip'+(g.gid||!on?'':' noid')+'" title="'+(g.gid?E(g.gid):'No group ID yet – nothing is sent to this group')+'"><input type="checkbox" class="msx-eg" value="'+E(g.key)+'"'+(on?' checked':'')+'><span>'+E(g.name||'Unnamed')+(g.gid||!on?'':' ⚠')+'</span></label>';}).join(''):'<span class="muted">No groups.</span>')+'</div>';
 if(PERSON[k])h+='<div class="msb-fl">Also send to</div><label class="msb-opt"><input type="checkbox" class="msx-person"'+(e.person?' checked':'')+'> The '+E(PERSON[k].toLowerCase())+'’s own WhatsApp (mobile number in Users)</label>';
 if(FILEEV[k])h+='<div class="msb-fl">Attach file · '+E(FILEEV[k])+'</div><div class="msb-seg">'+[['none','No file'],['person','Person only'],['all','Groups and person']].map(function(o){return'<label><input type="radio" name="msb-att" class="msx-attach-r" value="'+o[0]+'"'+(e.attach===o[0]?' checked':'')+'><span>'+o[1]+'</span></label>';}).join('')+'</div><input type="hidden" class="msx-attach" value="'+E(e.attach)+'">';
 if(sum)h+='<div class="msb-fl">Time and days</div><div class="msb-time"><input type="time" class="msx-time" value="'+E(e.time)+'"><div class="msb-days">'+DAYS.map(function(d){return'<label title="'+d[1]+'"><input type="checkbox" class="msx-day" value="'+d[0]+'"'+(e.days.indexOf(d[0])>=0?' checked':'')+'><span>'+d[1]+'</span></label>';}).join('')+'</div></div>';
 h+='<div class="msb-fl">Sent</div><div class="msb-kv"><span>Today <b>'+st.today+'</b></span><span>Last 7 days <b>'+st.week+'</b></span><span>Failed <b class="'+(st.failed?'bad':'')+'">'+st.failed+'</b></span>'+(st.failed?'<a href="#masters.message-log">Open log</a>':'')+'</div>';
 h+='<div class="msb-acts">'+(sum?U.btn('msx-run',k,'Send now')+U.btn('msb-refresh',k,'Refresh preview'):'')+(first?U.btn('msb-test',k,'Send test to '+gName(first)):'')+U.btn('msx-save','','Save',true)+'</div>';
 h+='</div><div class="msb-phone"><div class="msb-pt">'+E(first?gName(first):e.groups[0]?gName(e.groups[0]):'WhatsApp group')+' · group</div><div class="msb-chat">';
 var txt=sum?PREV[k]:sampleText(k);
 if(sum&&txt===undefined){h+='<div class="msb-wait">Loading preview…</div>';}
 else if(sum&&!txt)h+='<div class="msb-wait">Nothing to send right now – the list is empty, so this summary would be skipped today.</div>';
 else h+='<div class="msb-bub">'+(FILEEV[k]&&e.attach==='all'?'<div class="msb-att">📎 '+E(FILEEV[k])+'</div>':'')+waHtml(txt)+'<div class="msb-tm">'+(sum?E(e.time):'10:42')+' ✓✓</div></div>'+(PERSON[k]&&e.person?'<div class="msb-note">Also sent to the '+E(PERSON[k].toLowerCase())+(FILEEV[k]&&e.attach!=='none'?', with the file':'')+'.</div>':'');
 h+='</div><div class="msb-cap">'+(sum?'Live preview from today’s data':'Example – real messages use the record’s details')+'</div></div></div></div>';
 return h;}
function groupMsgs(key){var on=function(k){return D.events[k].on&&D.events[k].groups.indexOf(key)>=0;},n=SUMMARY.filter(on).length,o=INSTANT.filter(on).map(function(k){return E(title(k))+(FILEEV[k]&&D.events[k].attach==='all'?' <span class="msx-pdf">📎 '+E(FILEEV[k])+'</span>':'');});if(n)o.push(n+' daily list'+(n===1?'':'s'));return o.join(', ')||'<span class="muted">None</span>';}
function groupsTab(){return'<section class="msx-card"><div class="msx-head"><div><h2>WhatsApp groups</h2></div></div><div class="ldx-tw"><table class="msx-gt"><thead><tr><th class="c">Sl.</th><th>Group</th><th>Messages</th><th>Group ID</th><th class="c">Active</th><th class="c">Test</th></tr></thead><tbody>'+
  D.groups.map(function(g,i){return'<tr data-g="'+i+'"><td class="c">'+(i+1)+'</td><td><b>'+E(g.name||'')+'</b></td><td class="m">'+groupMsgs(g.key)+'</td><td><input class="msx-gid" aria-label="Group ID of '+E(g.name||'')+'" value="'+E(g.gid||'')+'" placeholder="Enter Group ID"></td><td class="c"><label class="msx-sw"><input type="checkbox" class="msx-gon" aria-label="'+E(g.name||'')+' active"'+(g.active!==false?' checked':'')+'><span></span></label></td><td class="c">'+U.btn('msx-testg',String(i),'Test').replace('<button ','<button '+(g.gid?'':'disabled '))+'</td></tr>';}).join('')+'</tbody></table></div><div class="msx-save">'+U.btn('msx-save','','Save',true)+'</div></section>';}
document.addEventListener('input',function(e){if(!e.target.classList||!e.target.classList.contains('msx-gid'))return;var b=e.target.closest('tr').querySelector('[data-a="msx-testg"]');if(b)b.disabled=!e.target.value.trim();});
function accountTab(){return'<section class="msx-card"><div class="msx-head"><div><h2>WhatsApp account</h2></div><span class="ldx-pill '+(ST.connected?'ok':'bad')+'">'+(ST.connected?'Connected':'Not set')+'</span></div>'+
  (ST.can_account?'<div class="msx-acc"><label>Username<input id="msx-user" autocomplete="off" value="'+E(ST.username||'')+'"></label><label>Password<input id="msx-pass" type="password" autocomplete="new-password" placeholder="'+(ST.connected?'Leave blank to keep the saved password':'MessageAutoSender password')+'"></label>'+U.btn('msx-acc','','Save account',true)+'</div>':'<p class="muted sm">Only the administrator can change the account.</p>')+'</section>'+
  '<section class="msx-card"><div class="msx-head"><div><h2>Quiet hours</h2><p>Messages created in quiet hours wait and go out when quiet hours end.</p></div></div><div class="msx-acc"><label>From<input type="time" id="msx-qfrom" value="'+E(D.quiet.from)+'"></label><label>To<input type="time" id="msx-qto" value="'+E(D.quiet.to)+'"></label><label class="msx-chip"><input type="checkbox" id="msx-qoff"'+(D.quiet.off?' checked':'')+'><span>No quiet hours</span></label>'+U.btn('msx-save','','Save',true)+'</div></section>';}
U.page('masters.message-settings',function(){
 if(!U.base(['app_settings']))return U.loading;load();loadStats();
 if(!ST)return U.loading;
 if(ST.error)return'<div class="msx"><p class="mv-note warn">'+E(ST.error)+'</p></div>';
 draft();
 if(TAB==='daily'&&SUMMARY.indexOf(SEL)<0)SEL=SUMMARY[0];if(TAB==='instant'&&INSTANT.indexOf(SEL)<0)SEL='quotation_made';
 if(TAB==='daily'&&PREV[SEL]===undefined&&!PREV['_l'+SEL]){PREV['_l'+SEL]=1;api('preview',{event:SEL}).then(function(r){PREV[SEL]=r.text||'';U.paint();},function(){PREV[SEL]='';U.paint();});}
 var on=INSTANT.filter(function(k){return D.events[k].on&&D.events[k].groups.length;}).length,ready=D.groups.filter(function(g){return g.gid;}).length,fail=Object.keys(STATS||{}).reduce(function(a,k){return a+(STATS[k].failed||0);},0);
 var tabs=[['instant','Instant',INSTANT.length],['daily','Daily',SUMMARY.length],['groups','Groups',D.groups.length],['account','Account','']];
 var h='<div class="msx msb" id="msx"><div class="msb-top"><div class="msb-stats"><span class="'+(ST.connected?'ok':'bad')+'">● '+(ST.connected?'Account connected':'Account not set')+'</span><span><b>'+ready+'/'+D.groups.length+'</b> groups have an ID</span><span><b>'+on+'</b> instant messages on</span>'+(fail?'<a class="bad" href="#masters.message-log"><b>'+fail+'</b> failed this week</a>':'')+'</div><div class="msb-tabs">'+tabs.map(function(t){return'<button type="button" data-a="msb-tab" data-id="'+t[0]+'" aria-pressed="'+(TAB===t[0])+'">'+t[1]+(t[2]!==''?' <em>'+t[2]+'</em>':'')+'</button>';}).join('')+'</div></div>';
 if(TAB==='groups')h+=groupsTab();else if(TAB==='account')h+=accountTab();
 else h+='<div class="msb-md">'+listHtml()+detailHtml(SEL)+'</div>';
 return h+'</div>';});
U.act('msb-tab',function(t){readDom();TAB=t;PREV._q='';U.paint();});
U.act('msb-pick',function(k){readDom();SEL=k;U.paint();});
U.act('msb-refresh',function(k){delete PREV[k];delete PREV['_l'+k];U.paint();});
U.act('msb-test',async function(k){readDom();var e=D.events[k],gk=e.groups.find(gReady),g=D.groups.find(function(x){return x.key===gk;});if(!g){U.flash('Tick a group that has an ID first.');return;}
 U.flash('Sending a test to '+g.name+'…');try{await api('test',{to:g.gid,type:'group',name:g.name,text:SUMMARY.indexOf(k)>=0?(PREV[k]||''):sampleText(k)});U.flash('Test sent to '+g.name+'. Check the WhatsApp group.');STATS=null;}catch(e2){U.flash(err(e2));}});
// Live updates while editing: preview and list follow the ticks without saving.
document.addEventListener('change',function(ev){var t=ev.target;if(!t.closest||!t.closest('#msx.msb'))return;
 if(t.classList.contains('msx-attach-r')){var h=t.closest('[data-ev]').querySelector('.msx-attach');if(h)h.value=t.value;}
 if(t.matches('.msx-eg,.msx-on,.msx-person,.msx-attach-r')){readDom();U.paint();}});
document.addEventListener('input',function(ev){if(ev.target&&ev.target.id==='msb-q'){PREV._q=ev.target.value;var pos=ev.target.selectionStart;U.paint();var q=document.getElementById('msb-q');if(q){q.focus();try{q.setSelectionRange(pos,pos);}catch(e){}}}});
U.act('msx-reset',function(){D=null;U.paint();});
U.act('msx-save',async function(){readDom();var bad=D.groups.find(function(g){return!g.name;});if(bad){U.flash('Give every group a name.');return;}
 var keys={};D.groups.forEach(function(g){if(!g.key)g.key='g'+Math.random().toString(36).slice(2,8);keys[g.key]=1;});
 var body={key:'messaging',job_pdf:1,groups_v:2,groups:D.groups,events:D.events,quiet:D.quiet},s=doc();
 try{if(s)await U.upd('app_settings',s.id,body);else await U.add('app_settings',body);U.flash('Message settings saved.');}catch(e){U.flash(err(e));}});
U.act('msx-acc',async function(){var u=document.getElementById('msx-user').value.trim(),p=document.getElementById('msx-pass').value;
 try{await api('account',{username:u,password:p});ST=null;U.flash('WhatsApp account saved.');load();}catch(e){U.flash(err(e));}});
U.act('msx-testg',async function(i){readDom();var g=D.groups[+i];if(!g||!g.gid){U.flash('Enter the group ID first.');return;}
 U.flash('Sending a test message to '+(g.name||'the group')+'…');try{await api('test',{to:g.gid,type:'group',name:g.name});U.flash('Test sent to '+(g.name||'the group')+'. Check the WhatsApp group.');}catch(e){U.flash(err(e));}});
U.act('msx-preview',async function(k){try{var r=await api('preview',{event:k});U.modal({title:title(k)+' – preview',fields:[],extra:function(){return r.text?'<pre class="msx-pre">'+E(r.text)+'</pre><p class="muted sm">WhatsApp shows *text* in bold.</p>':'<p>Nothing to send right now; the list is empty.</p>';},submit:'Close',save:async function(){return '';}});}catch(e){U.flash(err(e));}});
U.act('msx-run',async function(k){readDom();if(!confirm('Send "'+title(k)+'" to its groups now? Save the settings first if you changed the groups.'))return;try{var r=await api('run',{event:k});U.flash(r.empty?'Nothing to send; the list is empty.':'Sent. See the Message Log.');LOG=null;STATS=null;}catch(e){U.flash(err(e));}});
// ---------- log ----------
function loadLog(){if(logLoading)return;logLoading=true;api('log').then(function(r){LOG=r.rows||[];logLoading=false;U.paint();},function(e){LOG={error:err(e)};logLoading=false;U.paint();});}
function when(x){if(!x)return'';var d=new Date(x);return isNaN(d)?'':d.toLocaleString('en-IN',{day:'2-digit',month:'2-digit',year:'numeric',hour:'numeric',minute:'2-digit'});}
U.page('masters.message-log',function(){
 if(!LOG){loadLog();return U.loading;}
 if(LOG.error)return'<p class="mv-note warn">'+E(LOG.error)+'</p>';
 var st=U.st(),rows=LOG.filter(function(r){return(!st.status||r.status===st.status)&&(!st.ev||r.event===st.ev)&&U.match({q:st.q},[r.title,r.to_name,r.to,r.text].join(' '),'',r);});
 var n=function(s){return LOG.filter(function(r){return r.status===s;}).length;};
 return'<div class="msx"><div class="msx-save" style="justify-content:space-between"><span class="sm" style="color:#fff">Latest 300 messages. Failed messages are tried 3 times before they show as failed.</span>'+U.btn('msx-reload','','Refresh')+'</div>'+
  U.kpis('masters',[['Sent',n('sent'),'message-log'],['Waiting to send',n('queued'),'message-log'],['Failed',n('failed'),'message-log']])+
  U.bar(st,[{k:'status',label:'Status',first:'All statuses',opts:[{id:'sent',name:'Sent'},{id:'queued',name:'Waiting'},{id:'failed',name:'Failed'}]},{k:'ev',label:'Message',first:'All messages',opts:INSTANT.concat(SUMMARY).concat(['test']).map(function(k){return{id:k,name:k==='test'?'Test message':title(k)};})}],false)+
  U.table([['When',function(r){return when(r.sent_at||r.tried_at||r.created_at);}],['Message',function(r){return'<b>'+E(r.title||r.event)+'</b><details class="msx-det"><summary class="muted sm">Show text</summary><pre class="msx-pre">'+E(r.text||'')+'</pre></details>'+(r.file_name?'<div class="muted sm">📎 '+E(r.file_name)+'</div>':'');}],['Sent to',function(r){return E(r.to_name||'')+'<div class="muted sm">'+(r.to_type==='mobile'?'Mobile ':'Group ')+E(r.to||'')+'</div>';}],['Status',function(r){return'<span class="ldx-pill '+(r.status==='sent'?'ok':r.status==='failed'?'bad':'warn')+'">'+(r.status==='sent'?'Sent':r.status==='failed'?'Failed':'Waiting')+'</span>'+(r.status!=='sent'&&r.response?'<div class="muted sm msx-err">'+E(String(r.response).slice(0,160))+'</div>':'');}],['',function(r){return r.status==='failed'&&r.event!=='test'?U.btn('msx-resend',r.id,'Resend',true):'';},'act']],rows,null,'No messages yet.')+'</div>';});
U.act('msx-reload',function(){LOG=null;U.paint();});
U.act('msx-resend',async function(id){try{await api('resend',{id:id});U.flash('Sent again. Check the status.');LOG=null;U.paint();}catch(e){U.flash(err(e));}});
})();
