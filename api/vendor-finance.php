<?php
/** Atomic vendor work orders and cash allocations. Included after authentication/CSRF checks. */
declare(strict_types=1);
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
function vfRows(string $path): array {
    $out=[]; foreach(query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id',[$path])->fetchAll(PDO::FETCH_ASSOC) as $r) $out[]=array_merge(json_decode($r['body'],true),['id'=>$r['id']]); return $out;
}
function vfPut(string $path,string $id,array $body): void {
    unset($body['id']); query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)',[$path,$id,json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}
function vfFail(string $message): never {txRollback();reject($message,400,'validation_failed');}
function vfMoney(mixed $value,bool $signed=false): int {
    $s=trim((string)$value); if(!preg_match($signed?'/^-?\d{1,11}(?:\.\d{1,2})?$/':'/^\d{1,11}(?:\.\d{1,2})?$/',$s)) vfFail('Enter an amount with at most two decimal places.');
    $negative=str_starts_with($s,'-');$a=explode('.',ltrim($s,'-'));$n=(int)$a[0]*100+(int)str_pad($a[1]??'',2,'0'); return $negative?-$n:$n;
}
function vfAttachment(mixed $file): mixed {
    if ($file === null || $file === '') return null;
    if (!is_array($file) || empty($file['id']) || !query('SELECT id FROM umang_files WHERE id=?',[(string)$file['id']])->fetchColumn()) vfFail('Upload a valid supporting document.');
    return $file;
}
function vfDate(mixed $s): string {
    $s=(string)$s;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);if(!$d||$d->format('Y-m-d')!==$s)vfFail('Choose a valid date.');return $s;
}
function vfScope(array $r,string $vendor,string $firm): bool {return ($r['vendor_id']??'')===$vendor&&($r['firm_id']??'')===$firm;}
function vfVendor(string $value): string {
    if(document('masters/vendors/rows',$value))return $value;
    $matches=array_values(array_filter(vfRows('masters/vendors/rows'),fn($v)=>strcasecmp(trim($v['name']??''),trim($value))===0));return count($matches)===1?$matches[0]['id']:'';
}
const VF_AREA=['foot'=>1,'inch'=>1/144,'cm'=>1/900,'metre'=>10.7639]; // the same factors as in quotations: a side in this unit, the area in sq. ft.
/* Running Inch (owner, 26/12/2026): such a quotation line is height or width (the higher one) x quantity x rate, and its quantity is in pieces. The same as U.perInch in index.html. */
function perInch(array $it): bool { return ($it['kind'] ?? '') !== 'charge' && max((float)($it['height'] ?? 0), (float)($it['width'] ?? 0)) > 0 && preg_match('/^r(unning|un|ng)?inch(es)?$/D', (string)preg_replace('/[^a-z]/', '', strtolower((string)($it['uom'] ?? '')))) === 1; }
/* Rounds a half up after leaving out the noise of floating point (13 digits). The form does exactly the same (rnd in work-orders.js), so both always show one total. */
function vfRound(float $x): float { return round((float)sprintf('%.12e',$x),0,PHP_ROUND_HALF_UP); }
/* Size of the thing a task is for: a part has its own size; the only part of an item, or the whole item, has the size of the item. */
function vfSize(array $item,?array $part): array {
    $w=$part?(float)($part['width']??0):0;$h=$part?(float)($part['height']??0):0;$u=trim((string)($part['unit']??''))?:'Inch';
    if(!($w>0&&$h>0)){if($part&&count((array)($item['parts']??[]))>1)return [];$w=(float)($item['width']??0);$h=(float)($item['height']??0);$u=trim((string)($item['uom']??''));}
    return $w>0&&$h>0&&isset(VF_AREA[strtolower($u)])?['width'=>round($w,3),'height'=>round($h,3),'size_unit'=>$u]:[];
}
/* Size of a task typed in the Work Order (owner, 28/12/2026). It counts only there; the size of the job stays on the line as job_size. A size like that of the job is not one of its own: a revision then takes a new size of the job, as before.
   size is not sent by a form that was opened before this: what the order had stays. */
function vfOwnSize(array $task,array $line,?array $was): array {
    $s=array_key_exists('size',$line)?$line['size']:(!empty($was['own_size'])?['width'=>$was['width']??'','height'=>$was['height']??'','unit'=>$was['size_unit']??'']:null);if($s===null)return $task;
    $no=(string)$task['reference'];if(!is_array($s)||!in_array($task['kind'],['job_assign','installations'],true))vfFail('The size of '.$no.' can\'t be changed here.');
    $side=function(string $k) use($s,$no): float {$x=trim((string)($s[$k]??''));if($x==='')return 0;if(!is_numeric($x)||!is_finite((float)$x)||(float)$x<0||(float)$x>1000000)vfFail('Enter a valid '.$k.' of '.$no.'.');return round((float)$x,3);};
    $w=$side('width');$h=$side('height');$u='';foreach(['Foot','Inch','cm','Metre'] as $x)if(strcasecmp($x,trim((string)($s['unit']??'')))===0)$u=$x;
    if($w>0!==$h>0)vfFail('Enter both Width and Height of '.$no.', or leave both empty.');if($w>0&&$u==='')vfFail('Choose the unit of the size of '.$no.'.');
    $job=isset($task['width'])?['width'=>$task['width'],'height'=>$task['height'],'size_unit'=>$task['size_unit']]:null;
    if($job?($w==$job['width']&&$h==$job['height']&&strcasecmp($u,$job['size_unit'])===0):!$w)return $task;
    unset($task['width'],$task['height'],$task['size_unit']);if($w>0){$task['width']=$w;$task['height']=$h;$task['size_unit']=$u;if(isset(VF_AREA[strtolower((string)$task['uom'])]))$task['uom']='Nos';}
    $task['own_size']=true;$task['job_size']=$job;return $task;
}
/* Amounts of one line for its net quantity (ordered less cancelled). Basis: unit (per piece, site, design), sqft (area) or lump. */
function vfLine(array $l): array {
    $q=(float)$l['quantity'];$has=!empty($l['width'])&&!empty($l['height'])&&isset(VF_AREA[strtolower((string)($l['size_unit']??''))]);
    $l['area']=$has?vfRound($q*$l['width']*$l['height']*VF_AREA[strtolower($l['size_unit'])]*100)/100:null;$rate=$l['rate_cents']??null;$basis=$l['basis']??'unit';
    if($rate===null)$base=$q>0?null:0;else{$mult=$basis==='lump'?($q>0?1:0):($basis==='sqft'?(float)$l['area']:$q);if($mult*$rate>9999999999999)vfFail('The calculated task amount is too large.');$base=(int)vfRound($mult*$rate);}
    $tax=$base===null?null:(int)vfRound($base*(int)($l['gst_bp']??0)/10000);
    $l['base_cents']=$base;$l['gst_cents']=$tax;$l['amount_cents']=$base===null?null:$base+$tax;return $l;
}
/* Totals of a Work Order: its lines, the other charges (transport, freight …) and the round off. Value pending while a line that is still ordered has no rate. */
function vfOrderSum(array $w): array {
    $s=0;$g=0;$pending=false;foreach($w['lines'] as $l){if($l['base_cents']===null){$pending=true;continue;}$s+=(int)$l['base_cents'];$g+=(int)$l['gst_cents'];}
    foreach((array)($w['charges']??[]) as $c){$s+=(int)$c['base_cents'];$g+=(int)$c['gst_cents'];}
    $w['subtotal_cents']=$s;$w['gst_cents']=$g;$w['total_cents']=$s+$g+(int)($w['round_cents']??0);$w['value_pending']=$pending;if($w['total_cents']<0)vfFail('Work Order total cannot be negative.');return $w;
}
function vfCancelled(array $l,float $q,string $reason,string $now,string $by): array {
    $l['ordered']=(float)($l['ordered']??((float)$l['quantity']+(float)($l['cancelled']??0)));$l['cancelled']=round((float)($l['cancelled']??0)+$q,3);$l['quantity']=max(0,round((float)$l['quantity']-$q,3));
    $l['cancel_log'][]=['qty'=>$q,'at'=>$now,'by'=>$by,'reason'=>$reason];return vfLine($l);
}
/* Part of a recce or a design goes to someone else: the sites, or the design rows, that are not worked yet get a record of their own with the next number,
   for the same lead or project. What is worked, or stays, remains in the old record under its own number. */
function vfSplit(string $kind,string $id,array $r,float $q,array $rows,string $now,string $name): void {
    $n=$r;if($kind==='recce'){
      $d=(array)($r['done']??[]);$used=(float)($d['completed']??0)+(float)($d['denied']??0)+(float)($d['cancel']??0);if(abs($q-round($q))>1e-6)vfFail($name.': enter a whole number of sites.');if((float)$r['units']-$used<$q-1e-6)vfFail($name.': only '.max(0,(float)$r['units']-$used).' sites are not worked yet.');
      $r['units']=(int)round((float)$r['units']-$q);$r['status']=$r['units']-$used>0?'In Progress':'Completed';$n['units']=(int)round($q);$n['done']=['completed'=>0,'denied'=>0,'cancel'=>0];unset($n['ppt'],$n['ppt2']);
    }else{
      $go=[];$stay=[];foreach((array)($r['lines']??[]) as $l)if(in_array((string)$l['k'],$rows,true)){if(($l['st']??'')!=='')vfFail($name.': design '.$l['k'].' is already worked. Refresh the page.');$go[]=$l;}else $stay[]=$l;
      if(!$stay||count($go)!==count($rows))vfFail($name.' has changed since. Refresh the page.');$r['lines']=$stay;$n['lines']=$go;designNumbers($r);$n['status']='In Progress';designNumbers($n);
    }
    foreach(['id','no','seq','fy','createdAt','rec_by','rec_at','upd_by','upd_at','delete_reason','edits'] as $k)unset($n[$k]);$n['date']=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');$n['status']='In Progress';$n['from']=$id;$n['createdAt']=$n['updatedAt']=$n['assignedAt']=$now;
    $pre=$kind==='recce'?'REC-':'DSN-';yearNumber($n,$kind,$kind==='recce'?'recce':'design',$kind==='recce'?'Recce No.':'Design No.',fn($fy,$x)=>$pre.str_replace('/','-',$fy).'/'.$x);
    $r['updatedAt']=$now;vfPut($kind,$id,$r);vfPut($kind,bin2hex(random_bytes(16)),$n);
}
function vfNotBilled(array $w): void { if(trim((string)($w['bill_reference']??''))!=='')vfFail('The vendor\'s invoice '.$w['bill_reference'].' is recorded on '.($w['no']??'this Work Order').', so it is locked. An admin can remove the invoice first.'); }
function vfSource(array $ref): array {
    $kind=(string)($ref['kind']??'');$id=(string)($ref['source_id']??'');
    if(!in_array($kind,['recce','designs','job_assign','projects','dispatches','installations'],true))vfFail('Invalid outsourced task.');
    $r=document($kind,$id,true);if(!$r)vfFail('An assigned task no longer exists.');
    $job=in_array($kind,['job_assign','installations'],true)?(document('jobs',(string)($r['job_id']??''))??[]):[];
    $pid=$kind==='projects'?$id:($r['project_id']??$job['project_id']??'');$p=$pid?(document('projects',(string)$pid)??[]):[];
    $leadId=$r['lead_id']??$p['lead_id']??'';$lead=$leadId?(document('leads',(string)$leadId)??[]):[];
    $vendor=vfVendor((string)($kind==='projects'?(($r['outsource_to']??'')?:(($r['vendor_id']??'')?:(is_array($r['vendor_ids']??null)?(string)($r['vendor_ids'][0]??''):''))):($kind==='dispatches'?($r['party']??''):($r['vendor_id']??''))));
    if(!$vendor||($kind==='dispatches'&&($r['mode_type']??'')!=='Outsource'))vfFail('Select a valid vendor on each outsourced task before preparing its Work Order.');
    $item=[];$part='';$pt0=null;foreach($job['items']??[] as $it){if(($it['lid']??'')===($r['lid']??''))$item=$it;foreach((array)($it['parts']??[]) as $pt)if(($pt['lid']??'')===($r['lid']??'')){$item=$it;$pt0=$pt;$part=trim((string)($pt['name']??''));}}
    $itemMaster=!empty($item['item_id'])?(document('masters/part-names/rows',(string)$item['item_id'])??document('masters/items/rows',(string)$item['item_id'])??[]):[];
    $description=$kind==='installations'?trim('Installation - '.($itemMaster['name']??'').' '.($item['description']??'')):($kind==='job_assign'?trim(($r['stage']??'').' - '.($part!==''?$part.', ':'').($itemMaster['name']??'').' '.($item['description']??'')):((is_array($r['outsource_job']??null)?implode(', ',array_map('strval',$r['outsource_job'])):($r['outsource_job']??''))?:($r['remarks']??'')));
    $qty=$kind==='recce'?($r['units']??1):($kind==='designs'?($r['count']??1):(in_array($kind,['job_assign','installations'],true)?($r['qty']??1):1));
    if(!is_numeric($qty)||!is_finite((float)$qty)||(float)$qty<=0||(float)$qty>1000000000)vfFail('The task quantity is invalid. Correct the assignment first.');
    $pcs=$kind==='job_assign'?max(1,(int)($pt0['pcs']??1)):1;$qty=(float)$qty*$pcs; // a part counts in items, a Work Order in pieces
    $source=['kind'=>$kind,'source_id'=>$id,'vendor_id'=>$vendor,'assignment_key'=>$kind.':'.$id.':'.$vendor,'department'=>['recce'=>'Recce','designs'=>'Design','job_assign'=>$r['stage']??'Production','projects'=>'Project','dispatches'=>'Delivery','installations'=>'Installation'][$kind],
      'reference'=>$r['no']??(isset($job['no'])?$job['no'].(preg_match('/^L(\d+)(?:\.(\d+))?$/',(string)($r['lid']??''),$ln)?'('.$ln[1].')'.(isset($ln[2])?'-'.$ln[2]:''):''):$id),'project_id'=>$pid,'project_no'=>$p['no']??'','customer_id'=>$r['customer_id']??$p['customer_id']??$lead['customer_id']??'',
      'firm_id'=>$r['firm_id']??$p['firm_id']??$lead['firm_id']??'','quantity'=>(float)$qty,'uom'=>str_starts_with((string)($item['src']??''),'D:')||perInch($item)?'Nos':($item['uom']??($kind==='recce'?'Sites':($kind==='designs'?'Designs':'Job'))),
      'description'=>$description?:['recce'=>'Recce','designs'=>'Design','job_assign'=>'Production','projects'=>'Project','dispatches'=>'Delivery','installations'=>'Installation'][$kind].' task','assigned_date'=>$r['date']??'','target'=>$r['target']??$r['due']??$job['target']??'','status'=>$r['status']??(!empty($r['closed'])?'Completed':'In Progress'),'photo'=>$item['photo']??$itemMaster['photo']??$r['attach']??$r['doc']??null];
    // What the Work Order PDF is grouped by, and what the size list shows for each row.
    $iname=trim((string)($itemMaster['name']??''));$size=$item?vfSize($item,$pt0):[];if($size&&isset(VF_AREA[strtolower((string)$source['uom'])]))$source['uom']='Nos';
    $source['item_name']=$item?($part!==''&&strcasecmp($part,$iname)!==0?$part.($iname!==''?' ('.$iname.')':''):$iname):'';$source['detail']=implode(' · ',array_filter([trim((string)($item['description']??'')),trim((string)($pt0['note']??''))],fn($z)=>$z!==''));if($pcs>1)$source['pcs']=$pcs;$source['location']=trim((string)($item['location']??$r['site_address']??''));$source['contact']=trim((string)($r['site_contact']??''));$source+=$size;
    if($kind==='designs')$source['list']=array_values(array_map(fn($l)=>['k'=>(string)$l['k'],'item'=>(string)($l['item']??(document('masters/part-names/rows',(string)($l['item_id']??''))['name']??'')),'detail'=>(string)($l['description']??''),'location'=>(string)($l['location']??''),'width'=>$l['width']??'','height'=>$l['height']??'','unit'=>(string)($l['uom']??''),'qty'=>(float)($l['qty']??0)],array_filter((array)($r['lines']??[]),fn($l)=>($l['st']??'')!=='canceled')));
    $signature=$source;unset($signature['status']);$source['fingerprint']=hash('sha256',json_encode($signature));return $source;
}
function vfUsed(string $payment): int {
    $sum=0;foreach(vfRows('vendor_allocations') as $a)if(($a['payment_id']??'')===$payment&&($a['status']??'')==='Active')$sum+=(int)$a['amount_cents'];
    foreach(vfRows('vendor_refunds') as $r)if(($r['payment_id']??'')===$payment&&($r['status']??'')==='Active')$sum+=(int)$r['amount_cents'];return $sum;
}
function vfSettled(string $wo): int {$sum=0;foreach(vfRows('vendor_allocations') as $a)if(($a['work_order_id']??'')===$wo&&($a['status']??'')==='Active')$sum+=(int)$a['amount_cents'];return $sum;}
/* How much of a task our side has accepted, in its own quantity. Work given to someone else later doesn't count for this vendor. */
function vfDone(array $l,array $w): float {
    $manual=$w['accepted'][$l['assignment_key']??'']??null;if($manual!==null)return (float)$manual;
    $kind=(string)($l['kind']??'');$r=document($kind,(string)($l['source_id']??''));if(!$r)return 0;
    $v=vfVendor((string)($kind==='projects'?(($r['outsource_to']??'')?:($r['vendor_id']??'')):($kind==='dispatches'?($r['party']??''):($r['vendor_id']??''))));if($v!==$w['vendor_id'])return 0;
    if($kind==='job_assign')return (float)($r['completed']??0)*max(1,(int)($l['pcs']??1));if($kind==='installations')return (float)($r['done']??0);
    if($kind==='recce')return (float)($r['done']['completed']??0);if($kind==='designs')return (float)(!empty($r['approval_required'])?($r['done']['approved']??0):($r['done']['completed']??0));
    if($kind==='dispatches')return (float)($l['quantity']??1);return ($r['status']??'')==='Completed'?(float)($l['quantity']??1):0;
}
function vfAccepted(array $w): int {
    if(!empty($w['opening']))return (int)$w['total_cents'];$sum=0;$all=true;
    foreach((array)($w['lines']??[]) as $l){$q=(float)($l['quantity']??0);if($q<=0&&!empty($l['cancelled']))continue;$f=$q>0?min(1,max(0,vfDone($l,$w)/$q)):0;if($f<1)$all=false;$sum+=(int)round((int)($l['amount_cents']??0)*$f);}
    return $all&&empty($w['value_pending'])?(int)$w['total_cents']:$sum;
}
function vfNumber(string $prefix,string $firm,string $date): array {
    $year=(int)substr($date,0,4)-((int)substr($date,5,2)<4?1:0);$fy=substr((string)$year,-2).'/'.substr((string)($year+1),-2);$key=strtolower($prefix).'-'.$firm.'-'.$year;
    query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)',[$key,'']);query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE',[$key])->fetchColumn();
    $c=document('counters',$key,true)??['next'=>1];$seq=(int)$c['next'];vfPut('counters',$key,['next'=>$seq+1]);$short=strtoupper(trim((string)((document('masters/firm/rows',$firm)??[])['short_name']??'')));
    return [$prefix.'-'.($short!==''?$short.'-':'').$fy.'-'.str_pad((string)$seq,4,'0',STR_PAD_LEFT),$seq];
}
/* Margin on the inventory rate of material sold to vendors, in hundredths of a percent. A vendor's own margin comes first; 0 means at cost. */
function vfMargin(string $vendor): int { $s=document('app_settings','material')??[];return (int)($s['vendors'][$vendor]??$s['margin_bp']??1000); }
function vfTotals(string $vendor,string $firm): array {
    $out=0;$advance=0;foreach(vfRows('work_orders') as $w)if(vfScope($w,$vendor,$firm)&&$w['status']==='Issued'&&!$w['value_pending'])$out+=max(0,(int)$w['total_cents']-vfSettled($w['id']));
    foreach(vfRows('work_orders') as $w)if(vfScope($w,$vendor,$firm)&&$w['status']==='Issued'&&$w['value_pending'])$advance+=vfSettled($w['id']);
    foreach(vfRows('vendor_payments') as $p)if(vfScope($p,$vendor,$firm)&&$p['status']==='Active')$advance+=max(0,(int)$p['amount_cents']-vfUsed($p['id']));
    return ['outstanding_cents'=>$out,'advance_cents'=>$advance,'net_cents'=>$out-$advance];
}
function vfAllocate(array $items,string $vendor,string $firm,string $date,string $actor,bool $advanceOk=false): void {
    if(count($items)>200)vfFail('Too many allocations.');
    foreach($items as $row){$pid=(string)($row['payment_id']??'');$wid=(string)($row['work_order_id']??'');$amount=vfMoney($row['amount']??'');if($amount<=0)vfFail('Allocation must be greater than zero.');
      $p=document('vendor_payments',$pid,true);$w=document('work_orders',$wid,true);
      if(!$p||!$w||!vfScope($p,$vendor,$firm)||!vfScope($w,$vendor,$firm))vfFail('Payments and Work Orders must belong to the same vendor and firm.');
      if($p['status']!=='Active'||$w['status']!=='Issued')vfFail('Allocate only active payments to issued Work Orders.');
      if($amount>(int)$p['amount_cents']-vfUsed($pid))vfFail('This payment has insufficient available advance.');
      if(!$w['value_pending']&&$amount>(int)$w['total_cents']-vfSettled($wid))vfFail('Allocation exceeds the Work Order outstanding. Leave the excess as vendor advance.');
      if(!$advanceOk&&vfSettled($wid)+$amount>vfAccepted($w))vfFail('This pays more than the accepted work on '.$w['no'].'. Confirm it as an advance.');
      vfPut('vendor_allocations',bin2hex(random_bytes(16)),['vendor_id'=>$vendor,'firm_id'=>$firm,'payment_id'=>$pid,'work_order_id'=>$wid,'amount_cents'=>$amount,'date'=>$date,'status'=>'Active','createdAt'=>gmdate('c'),'created_by'=>$actor]);
    }
}
function vfRelease(string $wid,string $reason,int $release=PHP_INT_MAX): void {
    foreach(array_reverse(vfRows('vendor_allocations')) as $a){if(($a['work_order_id']??'')!==$wid||$a['status']!=='Active'||$release<=0)continue;$take=min($release,(int)$a['amount_cents']);
      if($take===(int)$a['amount_cents']){$a['status']='Reversed';$a['reversal_reason']=$reason;$a['reversed_at']=gmdate('c');vfPut('vendor_allocations',$a['id'],$a);}
      else {$original=$a;$a['amount_cents']-=$take;vfPut('vendor_allocations',$a['id'],$a);$original['amount_cents']=$take;$original['status']='Reversed';$original['reversal_reason']=$reason;$original['reversed_at']=gmdate('c');$original['split_from']=$a['id'];vfPut('vendor_allocations',bin2hex(random_bytes(16)),$original);}
      $release-=$take;
    }
}
if($action==='workorder'&&in_array((string)($input['command']??''),['material_settings','tds_deposit'],true)){ // not tied to one vendor
    $allowed=writeRights();$now=gmdate('Y-m-d\TH:i:s\Z');
    if($input['command']==='material_settings'){
      if(!canManageUsers())reject('Only an admin can change the material margin.',403);txBegin();$old=document('app_settings','material',true)??[];
      $bp=function(mixed $v,string $w):int{$s=trim((string)$v);if(!preg_match('/^\d{1,3}(\.\d{1,2})?$/',$s)||(float)$s>200)vfFail('Enter the margin of '.$w.' from 0 to 200%.');return (int)round((float)$s*100);};
      $m=$bp($input['margin']??'','the default');$vs=[];foreach((array)($input['vendors']??[]) as $v=>$x){if(trim((string)$x)==='')continue;$vr=document('masters/vendors/rows',(string)$v);if(!$vr)vfFail('A vendor no longer exists.');$vs[$v]=$bp($x,(string)$vr['name']);}
      $log=(array)($old['log']??[]);$log[]=['at'=>$now,'by'=>$user['id'],'margin_bp'=>$m,'vendors'=>$vs];vfPut('app_settings','material',['key'=>'material','margin_bp'=>$m,'vendors'=>(object)$vs,'log'=>array_slice($log,-100),'updatedAt'=>$now,'createdAt'=>$old['createdAt']??$now]);txCommit();reply(['ok'=>true]);
    }
    if(!seesAndWrites(['outsource.vendor-tds','outsource.vendor-payments','outsource.pay-vendors'],['outsource']))reject('You do not have permission for vendor TDS.',403);
    txBegin();$ids=array_values(array_unique(array_map('strval',(array)($input['ids']??[]))));if(!$ids||count($ids)>500)vfFail('Tick the payments that this challan covers.');$undo=!empty($input['undo']);$no=trim((string)($input['no']??''));if(!$undo&&($no===''||mb_strlen($no)>80))vfFail('Enter the challan number.');if($undo&&!canManageUsers())vfFail('Only an admin can remove a TDS challan.');
    $dep=$undo?null:['no'=>$no,'date'=>vfDate($input['date']??''),'file'=>vfAttachment($input['file']??null),'by'=>$user['id'],'at'=>$now];$firm=null;
    foreach($ids as $id){$p=document('vendor_payments',$id,true);if(!$p||$p['status']!=='Active'||(int)($p['tds_cents']??0)<=0||$undo===empty($p['tds_deposit']))vfFail('A ticked payment has changed. Refresh the page.');if($firm!==null&&$firm!==$p['firm_id'])vfFail('One challan covers one firm only.');$firm=$p['firm_id'];$p['tds_deposit']=$dep;vfPut('vendor_payments',$id,$p);}
    txCommit();reply(['ok'=>true]);
}
if($action==='workorder'){
    $command=(string)($input['command']??'');$vendor=(string)($input['vendor_id']??'');$firm=(string)($input['firm_id']??'');$request=(string)($input['request_id']??'');
    if(!preg_match('/^[a-zA-Z0-9_-]{16,96}$/',$request))reject('A unique request reference is required.');
    $allowed=$command==='download'?($user['allowed_views']??null):writeRights();$isOrder=in_array($command,['save_order','cancel_order','cancel_qty','mark_shared','download','record_bill','remove_bill','accept'],true);
    $views=$isOrder?['outsource.pending-work-orders','outsource.work-orders','outsource.create-work-order','outsource.make-department','outsource.make-vendor','outsource.track-department','outsource.track-vendor','outsource.invoice-department','outsource.invoice-vendor','outsource.fill-rate']:['outsource.vendor-payments','outsource.advances','outsource.pending-payments','outsource.vendor-ledger','outsource.pay-vendors','outsource.material-issue','outsource.issue-material','outsource.material-with-vendors'];
    if(in_array($command,['opening','opening_cancel'],true))$views=['outsource.opening-balances'];if(in_array($command,['post_material','unlock_material'],true))$views=['invoices.pending-tally','invoices.add'];
    if(empty($user['owner'])&&is_array($allowed)&&!array_intersect($views,$allowed)&&!($command!=='download'&&seesAndWrites($views,['outsource','invoices'])))reject('You do not have permission for this Work Order or payment action.',403);
    if(!document('masters/vendors/rows',$vendor)||!document('masters/firm/rows',$firm))reject('Choose a valid vendor and issuing firm.');
    txBegin();
    // One scope lock serialises allocation, revision, cancellation and refunds on both storage engines.
    $lock='vendor-finance:'.$vendor;query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)',[$lock,'']);query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE',[$lock])->fetchColumn();
    $requestHash=hash('sha256',json_encode($input));$prior=document('finance_events',$request,true);if($prior){if(!vfScope($prior,$vendor,$firm)||$prior['command']!==$command||($prior['actor']??'')!==$user['id']||($prior['payload_hash']??'')!==$requestHash)vfFail('Request reference already used.');txCommit();reply($prior['result']);}
    $now=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');$actor=(string)$user['id'];$date=vfDate($input['date']??date('Y-m-d'));$id=(string)($input['id']??'');$result=['ok'=>true];$eventAmount=0;
    if($command==='save_order'){
      $old=$id?document('work_orders',$id,true):null;if($id&&!$old)vfFail('Work Order no longer exists.');if($old&&!vfScope($old,$vendor,$firm))vfFail('Vendor and firm cannot be changed on an existing Work Order.');if(!empty($old['opening']))vfFail('An opening balance cannot be edited as a Work Order.');if(($old['status']??'')==='Cancelled')vfFail('A cancelled Work Order cannot be edited.');if($old)vfNotBilled($old);
      $lines=$input['lines']??[];if(!is_array($lines)||!count($lines)||count($lines)>500)vfFail('Select between 1 and 500 tasks.');
      if(($input['status']??'')!=='Issued')vfFail('Work Orders are no longer saved as drafts. Refresh the page and save again.');$issued=true;
      $seen=[];$tasks=[];$taken=[];foreach(vfRows('work_orders') as $other)if($other['id']!==$id&&$other['status']==='Issued')foreach($other['lines']??[] as $x)if((float)($x['quantity']??0)>0)$taken[$x['assignment_key']]=1;$oldBy=[];foreach((array)($old['lines']??[]) as $x)if((float)($x['quantity']??0)>0)$oldBy[$x['assignment_key']]=$x;$taxMode=(string)($input['tax_mode']??'None');if(!in_array($taxMode,['None','CGST/SGST','IGST'],true))vfFail('Choose a valid GST treatment.');
      foreach($lines as $line){if(!is_array($line))vfFail('Invalid task line.');$task=vfSource($line);$task=vfOwnSize($task,$line,$oldBy[$task['assignment_key']]??null);if($task['vendor_id']!==$vendor)vfFail('All tasks must be assigned to the selected vendor.');if($task['firm_id']&&$task['firm_id']!==$firm)vfFail('Select tasks belonging to the same issuing firm.');if(isset($seen[$task['assignment_key']]))vfFail('A task is selected more than once.');$seen[$task['assignment_key']]=true;
        if($issued){if(($task['status']??'')==='Canceled')vfFail('Cancelled tasks cannot be newly issued.');if(isset($taken[$task['assignment_key']]))vfFail('A selected task already belongs to an issued Work Order.');}
        $rate=($line['rate']??'')===''?null:vfMoney($line['rate']);$pct=(string)($line['gst_pct']??'0');if(!is_numeric($pct)||(float)$pct<0||(float)$pct>100||round((float)$pct,2)!=(float)$pct)vfFail('GST percentage must be between 0 and 100, with at most two decimals.');$bp=(int)round((float)$pct*100);if($bp&&$taxMode==='None')vfFail('Choose CGST/SGST or IGST when GST is entered.');
        $basis=(string)($line['basis']??'unit');$task['basis']=in_array($basis,['lump','sqft'],true)?$basis:'unit';if($task['basis']==='sqft'&&empty($task['width']))vfFail('The rate of '.$task['reference'].' can\'t be per sq. ft., because it has no size.');
        $task['rate_cents']=$rate;$task['gst_bp']=$bp;$task['instructions']=trim((string)($line['instructions']??''));$task['ordered']=$task['quantity'];$was=$oldBy[$task['assignment_key']]??null;
        if($was){$gone=(float)($was['cancelled']??0);if($gone>0)$task['cancel_log']=$was['cancel_log']??[];$less=round((float)$was['quantity']-$task['quantity'],3);if($less>0){$gone+=$less;$task['cancel_log'][]=['qty'=>$less,'at'=>$now,'by'=>$actor,'reason'=>'The task was made smaller'];}if($gone>0){foreach((array)($was['list']??[]) as $one)if(!empty($one['gone']))$task['list'][]=$one;$task['cancelled']=round($gone,3);$task['ordered']=round($task['quantity']+$gone,3);}}
        $tasks[$task['assignment_key']]=vfLine($task);
      }
      // A line of the issued order never vanishes: what is taken out, or was cancelled before, stays as cancelled, so it can be seen later.
      $all=[];foreach((array)($old['lines']??[]) as $x){$k=$x['assignment_key'];if((float)($x['quantity']??0)<=0){$all[]=$x;continue;}if(isset($tasks[$k])){$all[]=$tasks[$k];unset($tasks[$k]);continue;}
        if(vfDone($x,$old)>0)vfFail('Work is already done on '.$x['reference'].', so it can\'t be taken out. Cancel only the quantity that is left.');$all[]=vfCancelled($x,(float)$x['quantity'],'Taken out in a revision',$now,$actor);}
      $tasks=array_merge($all,array_values($tasks));
      $charges=[];$given=array_key_exists('charges',$input);foreach($given?(array)$input['charges']:(array)($old['charges']??[]) as $c){if(!is_array($c))vfFail('Invalid charge.');if(!$given){$charges[]=$c;continue;}$cn=trim((string)($c['name']??''));$ca=trim((string)($c['amount']??''));if($cn===''&&$ca==='')continue;if($cn===''||mb_strlen($cn)>60)vfFail('Enter the name of each charge, for example Transportation.');$cb=vfMoney($ca);if($cb<=0)vfFail('Enter the amount of '.$cn.'.');
        $cp=$taxMode==='None'?'0':(string)($c['gst_pct']??'0');if($cp==='')$cp='0';if(!is_numeric($cp)||(float)$cp<0||(float)$cp>100)vfFail('Enter the GST % of '.$cn.' from 0 to 100.');$cg=(int)round((float)$cp*100);$charges[]=['name'=>$cn,'base_cents'=>$cb,'gst_bp'=>$cg,'gst_cents'=>(int)vfRound($cb*$cg/10000)];}
      if(count($charges)>20)vfFail('At most 20 charges.');
      // One Work Order is for one project (owner, 25/12/2026). An order that was made earlier with more keeps them.
      $pids=fn($l)=>array_unique(array_filter(array_column((array)$l,'project_id')));if(count($pids($tasks))>1&&array_diff($pids($tasks),$old?$pids($old['lines']??[]):[]))vfFail('One Work Order is for one project. Select tasks of one project only.');
      $round=vfMoney($input['round_off']??'0',true);$sum=vfOrderSum(['lines'=>$tasks,'charges'=>$charges,'round_cents'=>$round]);$subtotal=$sum['subtotal_cents'];$gst=$sum['gst_cents'];$total=$sum['total_cents'];$pending=$sum['value_pending'];
      if($old&&$old['status']==='Issued'){$settled=vfSettled($id);$surplus=$pending?0:max(0,$settled-$total);if($surplus&&!($input['release_surplus']??false))vfFail('This revision releases settled amounts to advance. Confirm the adjustment before saving.');if($surplus)vfRelease($id,'Work Order revision released surplus',$surplus);}
      if(!$id)$id=bin2hex(random_bytes(16));$number=$old['no']??'';$seq=$old['seq']??0;
      if($issued&&!$number){$year=(int)substr($date,0,4);if((int)substr($date,5,2)<4)$year--;$fy=substr((string)$year,-2).'/'.substr((string)($year+1),-2);$key='work-order-'.$year;query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)',[$key,'']);query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE',[$key])->fetchColumn();$counter=document('counters',$key,true)??['next'=>1];$seq=(int)$counter['next'];vfPut('counters',$key,['next'=>$seq+1]);$number='WO-'.$fy.'-'.str_pad((string)$seq,5,'0',STR_PAD_LEFT);}
      $revision=($old&&$old['status']==='Issued')?(int)$old['revision']+1:(int)($old['revision']??0);
      $w=['vendor_id'=>$vendor,'firm_id'=>$firm,'no'=>$number,'seq'=>$seq,'date'=>$date,'due_date'=>empty($input['due_date'])?'':vfDate($input['due_date']),'status'=>$issued?'Issued':'Draft','revision'=>$revision,'lines'=>$tasks,'charges'=>$charges,'tax_mode'=>$taxMode,'subtotal_cents'=>$subtotal,'gst_cents'=>$gst,'round_cents'=>$round,'total_cents'=>$total,'value_pending'=>$pending,'terms'=>trim((string)($input['terms']??'')),'delivery_address'=>trim((string)($input['delivery_address']??'')),'bill_reference'=>trim((string)($input['bill_reference']??'')),'bill_document'=>vfAttachment($input['bill_document']??null),'authorised_signatory'=>trim((string)($input['authorised_signatory']??'')),'firm_snapshot'=>document('masters/firm/rows',$firm),'vendor_snapshot'=>document('masters/vendors/rows',$vendor),'prepared_by'=>$user['name']??$actor,'createdAt'=>$old['createdAt']??$now,'updatedAt'=>$now,'created_by'=>$old['created_by']??$actor];
      foreach(['accepted','bill_log','bill_date','bill_amount_cents','bill_remarks','bill_recorded_at','bill_recorded_by','shared_at','shared_by','last_downloaded_at','download_count'] as $k)if(isset($old[$k]))$w[$k]=$old[$k];if($w['bill_reference']==='')$w['bill_reference']=$old['bill_reference']??'';if(!$w['bill_document'])$w['bill_document']=$old['bill_document']??null;
      vfPut('work_orders',$id,$w);if($issued)vfPut('work_order_versions',$id.'-r'.$revision,array_merge($w,['work_order_id'=>$id]));$result['id']=$id;$result['no']=$number;
    }elseif(in_array($command,['cancel_order','mark_shared','download'],true)){
      $w=document('work_orders',$id,true);if(!$w||!vfScope($w,$vendor,$firm))vfFail('Work Order not found for this vendor and firm.');
      if(!empty($w['opening']))vfFail('An opening balance is changed from Opening Balances.');if($command==='cancel_order'){vfNotBilled($w);if(!trim((string)($input['reason']??'')))vfFail('Enter the cancellation reason.');vfRelease($id,'Work Order cancelled');$w['status']='Cancelled';$w['cancel_reason']=$input['reason'];$w['cancelled_at']=$now;}
      elseif($command==='mark_shared'){if($w['status']!=='Issued')vfFail('Issue the Work Order before marking it shared.');$w['shared_at']=$now;$w['shared_by']=$actor;}else{$w['last_downloaded_at']=$now;$w['download_count']=(int)($w['download_count']??0)+1;}
      vfPut('work_orders',$id,$w);$result['id']=$id;
    }elseif($command==='cancel_qty'){
      /* Part of an issued order is cancelled. The line stays with its ordered, cancelled and net quantity; the cancelled work waits for a Work Order again.
         The task is split: what stays with this order, and a task of its own for the cancelled quantity. Of a design the rows are chosen. */
      $w=document('work_orders',$id,true);if(!$w||!vfScope($w,$vendor,$firm)||$w['status']!=='Issued'||!empty($w['opening']))vfFail('Issued Work Order not found.');vfNotBilled($w);
      $reason=trim((string)($input['reason']??''));if($reason==='')vfFail('Enter the cancellation reason.');$want=[];$pick=[];foreach((array)($input['lines']??[]) as $x){if(is_array($x['rows']??null)){$pick[(string)($x['key']??'')]=$ks=array_values(array_unique(array_map('strval',array_filter($x['rows'],'is_scalar'))));$x['qty']=count($ks);}$q=$x['qty']??'';if($q===''||!is_numeric($q)||!is_finite((float)$q)||(float)$q<=0)vfFail('Enter the quantity to cancel.');$want[(string)($x['key']??'')]=round((float)$q,3);}
      if(!$want)vfFail('Enter the quantity to cancel on at least one row.');
      foreach($w['lines'] as &$l){$k=$l['assignment_key'];if(!isset($want[$k])||(float)$l['quantity']<=0)continue;$q=$want[$k];unset($want[$k]);$kind=$l['kind'];$have=(float)$l['quantity'];$done=vfDone($l,$w);$name=$l['reference'].' '.$l['description'];
        if($q>$have+1e-6)vfFail($name.': only '.$have.' is ordered.');if($q>$have-$done+1e-6)vfFail($name.': '.$done.' is already done, so at most '.max(0,round($have-$done,3)).' can be cancelled.');
        $rows=$pick[$k]??[];if($kind==='designs'&&$rows){foreach($l['list']??[] as $z=>$one)if(in_array((string)$one['k'],$rows,true)&&empty($one['gone']))$l['list'][$z]['gone']=1;elseif(in_array((string)$one['k'],$rows,true))vfFail($name.' has changed since. Refresh the page.');}
        if($q<$have-1e-6&&in_array($kind,['recce','designs'],true)){
          if($kind==='designs'&&!$rows)vfFail($name.': choose the designs to cancel.');
          $r=document($kind,(string)$l['source_id'],true);if($r&&vfVendor((string)($r['vendor_id']??''))===$w['vendor_id'])vfSplit($kind,(string)$l['source_id'],$r,$q,$rows,$now,$name);
        }elseif($q<$have-1e-6){
          if(!in_array($kind,['job_assign','installations'],true))vfFail($name.' can only be cancelled completely.');
          $r=document($kind,(string)$l['source_id'],true);$dk=$kind==='job_assign'?'completed':'done';$pc=max(1,(int)($l['pcs']??1));$qi=round($q/$pc,3);if($pc>1&&abs($qi-round($qi))>1e-6)vfFail($name.': 1 item has '.$pc.' pieces, so cancel '.$pc.', '.($pc*2).' and so on.');
          if($r&&vfVendor((string)($r['vendor_id']??''))===$w['vendor_id']){if(!empty($r['closed'])||(float)$r['qty']-(float)($r[$dk]??0)<$qi-1e-6)vfFail($name.' has changed since. Refresh the page.');
            $n=$r;$r['qty']=round((float)$r['qty']-$qi,3);$r['closed']=(float)($r[$dk]??0)>=$r['qty']-1e-6;$r['updatedAt']=$now;vfPut($kind,(string)$l['source_id'],$r);
            $n['qty']=$qi;$n[$dk]=0;$n['closed']=false;$n['log']=[];$n['from']=(string)$l['source_id'];$n['createdAt']=$n['updatedAt']=$now;unset($n['id'],$n['photos'],$n['reassigned'],$n['changed']);vfPut($kind,bin2hex(random_bytes(16)),$n);}
        }
        $l=vfCancelled($l,$q,$reason,$now,$actor);
      }unset($l);
      if($want)vfFail('A chosen task is not on this Work Order any more. Refresh the page.');if(!array_filter($w['lines'],fn($l)=>(float)$l['quantity']>0))vfFail('Nothing would be left. Use Cancel Work Order to cancel all of it.');
      $w=vfOrderSum($w);$settled=vfSettled($id);if(!$w['value_pending']&&$settled>$w['total_cents'])vfRelease($id,'Quantity cancelled on the Work Order',$settled-$w['total_cents']);
      $w['revision']=(int)$w['revision']+1;$w['updatedAt']=$now;vfPut('work_orders',$id,$w);vfPut('work_order_versions',$id.'-r'.$w['revision'],array_merge($w,['work_order_id'=>$id]));$result['id']=$id;$result['no']=$w['no'];
    }elseif($command==='remove_bill'){
      if(!canManageUsers())vfFail('Only an admin can remove a vendor invoice.');$w=document('work_orders',$id,true);if(!$w||!vfScope($w,$vendor,$firm)||trim((string)($w['bill_reference']??''))==='')vfFail('No vendor invoice is recorded on this Work Order.');
      $reason=trim((string)($input['reason']??''));if($reason==='')vfFail('Enter the reason.');$was=['removed_at'=>$now,'removed_by'=>$actor,'reason'=>$reason];foreach(['bill_reference','bill_date','bill_amount_cents','bill_document','bill_remarks','bill_recorded_at','bill_recorded_by'] as $k){$was[$k]=$w[$k]??null;unset($w[$k]);}
      $w['bill_reference']='';$w['bill_document']=null;$w['bill_log'][]=$was;vfPut('work_orders',$id,$w);$result['id']=$id;
    }elseif($command==='accept'){
      // Project work has no quantity of its own, so the accepted share is entered by hand.
      $w=document('work_orders',$id,true);if(!$w||!vfScope($w,$vendor,$firm)||$w['status']!=='Issued')vfFail('Issued Work Order not found.');$acc=(array)($w['accepted']??[]);
      foreach((array)($input['accepted']??[]) as $k=>$q){$l=array_values(array_filter($w['lines'],fn($x)=>$x['assignment_key']===$k&&$x['kind']==='projects'))[0]??null;if(!$l)vfFail('Only project work is accepted here. Other work is accepted from its own page.');if(!is_numeric($q)||(float)$q<0||(float)$q>100)vfFail('Enter the accepted work from 0 to 100%.');$acc[$k]=(float)$l['quantity']*(float)$q/100;}
      $w['accepted']=(object)$acc;vfPut('work_orders',$id,$w);$result['id']=$id;
    }elseif($command==='record_bill'){
      // The vendor's invoice against an issued Work Order. Recorded on the order itself; it does not create a revision.
      $w=document('work_orders',$id,true);if(!$w||!vfScope($w,$vendor,$firm))vfFail('Work Order not found for this vendor and firm.');if($w['status']!=='Issued')vfFail('Record a vendor invoice only against an issued Work Order.');
      $billNo=trim((string)($input['bill_reference']??''));if($billNo===''||mb_strlen($billNo)>80)vfFail('Enter the vendor invoice number.');
      $w['bill_reference']=$billNo;$w['bill_date']=vfDate($input['bill_date']??'');$w['bill_amount_cents']=($input['bill_amount']??'')===''?null:vfMoney($input['bill_amount']);
      $w['due_date']=empty($input['due_date'])?'':vfDate($input['due_date']);if($w['due_date']!==''&&$w['due_date']<$w['bill_date'])vfFail('Payment due date cannot be before the invoice date.');
      $w['bill_document']=vfAttachment($input['bill_document']??null);$w['bill_remarks']=trim((string)($input['remarks']??''));$w['bill_recorded_at']=$now;$w['bill_recorded_by']=$actor;
      vfPut('work_orders',$id,$w);$result['id']=$id;
    }elseif($command==='payment'){
      $mode=trim((string)($input['mode']??''));$materials=[];$project='';$tds=0;if($mode==='Opening')vfFail('Choose a payment mode.');
      if($mode==='Material'){
        // Material issued to the vendor counts as a payment at its value; the server totals the items.
        $amount=0;$margin=vfMargin($vendor);foreach((array)($input['materials']??[]) as $m){$name=trim((string)($m['name']??''));if($name==='')continue;if(mb_strlen($name)>120)vfFail('Material name is too long.');
          $qty=(float)($m['qty']??0);if(!is_finite($qty)||$qty<=0)vfFail('Enter a quantity above zero for '.$name.'.');$rate=vfMoney($m['rate']??'');if($rate<=0)vfFail('Enter a rate above zero for '.$name.'.');
          $gb=(string)($m['gst_pct']??'0');if(!is_numeric($gb)||(float)$gb<0||(float)$gb>100)vfFail('Enter the GST % of '.$name.' from 0 to 100.');$gb=(int)round((float)$gb*100);$cost=$rate;$rate=(int)round($cost*(10000+$margin)/10000);
          $base=(int)round($qty*$rate);$tax=(int)round($base*$gb/10000);$line=$base+$tax;$amount+=$line;$materials[]=['material_id'=>mb_substr(trim((string)($m['material_id']??'')),0,64),'name'=>$name,'qty'=>round($qty,3),'unit'=>mb_substr(trim((string)($m['unit']??'')),0,20),'cost_cents'=>$cost,'margin_bp'=>$margin,'rate_cents'=>$rate,'base_cents'=>$base,'gst_bp'=>$gb,'gst_cents'=>$tax,'amount_cents'=>$line];}
        if(!$materials)vfFail('Add at least one material with quantity and rate.');if(count($materials)>50)vfFail('Too many material lines.');
        $account=trim((string)($input['account']??''));if($account==='')$account='Material Issue';
        $project=trim((string)($input['project_id']??''));if($project!==''&&!document('projects',$project))vfFail('Project not found.');
        $woId=trim((string)($input['work_order_id']??''));$wo=$woId!==''?document('work_orders',$woId):null;if(!$wo||($wo['status']??'')!=='Issued'||($wo['vendor_id']??'')!==$vendor||($wo['firm_id']??'')!==$firm)vfFail('Choose an issued Work Order of this vendor and firm.');if(!empty($wo['opening']))vfFail('Choose a Work Order made in this app.');
      }else{$amount=vfMoney($input['amount']??'');$tds=vfMoney(($input['tds']??'')===''?'0':$input['tds']);if($tds>=$amount&&$tds>0)vfFail('TDS must be less than the amount settled.');$account=trim((string)($input['account']??''));}
      if($amount<=0)vfFail('Payment amount must be greater than zero.');
      if(!$mode||!$account)vfFail('Enter the payment mode and bank/cash account.');$id=bin2hex(random_bytes(16));$eventAmount=$amount-$tds;
      $pay=['vendor_id'=>$vendor,'firm_id'=>$firm,'date'=>$date,'amount_cents'=>$amount,'tds_cents'=>$tds,'paid_cents'=>$amount-$tds,'mode'=>$mode,'account'=>$account,'reference'=>trim((string)($input['reference']??'')),'remarks'=>trim((string)($input['remarks']??'')),'proof'=>vfAttachment($input['proof']??null),'status'=>'Active','createdAt'=>$now,'created_by'=>$actor];
      if($mode==='Material'){[$pay['no'],$pay['seq']]=vfNumber('MI',$firm,$date);$pay['reference']=$pay['no'];$pay['tally']=null;$result['no']=$pay['no'];$pay['materials']=$materials;$pay['project_id']=$project;$pay['work_order_id']=$woId;$pay['store_id']=mb_substr(trim((string)($input['store_id']??'')),0,64);}
      vfPut('vendor_payments',$id,$pay);
      $alloc=$input['allocations']??[];foreach($alloc as &$a)$a['payment_id']=$id;unset($a);vfAllocate($alloc,$vendor,$firm,$date,$actor,$mode==='Material'||!empty($input['advance_ok']));$result['id']=$id;
    }elseif($command==='allocate'){
      if(empty($input['allocations']))vfFail('Enter at least one allocation.');vfAllocate($input['allocations'],$vendor,$firm,$date,$actor,!empty($input['advance_ok']));
    }elseif($command==='unallocate'){
      $a=document('vendor_allocations',$id,true);if(!$a||!vfScope($a,$vendor,$firm)||$a['status']!=='Active')vfFail('Active allocation not found.');if(!trim((string)($input['reason']??'')))vfFail('Enter the adjustment reason.');$a['status']='Reversed';$a['reversal_reason']=$input['reason'];$a['reversed_at']=$now;vfPut('vendor_allocations',$id,$a);
    }elseif($command==='reverse_payment'){
      $p=document('vendor_payments',$id,true);if(!$p||!vfScope($p,$vendor,$firm)||$p['status']!=='Active')vfFail('Active payment not found.');if(!trim((string)($input['reason']??'')))vfFail('Enter the reversal reason.');
      if($p['mode']==='Opening')vfFail('An opening advance is changed from Opening Balances.');if(!empty($p['tally']))vfFail('This material sale is posted in Tally. An admin must unlock it first.');if(!empty($p['tds_deposit']))vfFail('TDS of this payment is already deposited. An admin must remove the challan first.');
      foreach(vfRows('vendor_refunds') as $r)if(($r['payment_id']??'')===$id&&$r['status']==='Active')vfFail('Reverse this payment’s refunds before reversing the payment.');
      foreach(vfRows('vendor_allocations') as $a)if($a['payment_id']===$id&&$a['status']==='Active'){$a['status']='Reversed';$a['reversal_reason']=$input['reason'];$a['reversed_at']=$now;vfPut('vendor_allocations',$a['id'],$a);}
      $p['status']='Reversed';$p['reversal_reason']=$input['reason'];$p['reversed_at']=$now;vfPut('vendor_payments',$id,$p);$eventAmount=-(int)($p['paid_cents']??$p['amount_cents']);
    }elseif($command==='refund'){
      if(!trim((string)($input['account']??'')))vfFail('Enter the receiving bank or cash account.');
      $pid=(string)($input['payment_id']??'');$p=document('vendor_payments',$pid,true);$amount=vfMoney($input['amount']??'');if(!$p||!vfScope($p,$vendor,$firm)||$p['status']!=='Active'||$amount<=0||$amount>(int)$p['amount_cents']-vfUsed($pid))vfFail('Refund exceeds the available advance on this payment.');$id=bin2hex(random_bytes(16));$eventAmount=-$amount;vfPut('vendor_refunds',$id,['vendor_id'=>$vendor,'firm_id'=>$firm,'payment_id'=>$pid,'amount_cents'=>$amount,'date'=>$date,'reference'=>trim((string)($input['reference']??'')),'account'=>trim((string)($input['account']??'')),'remarks'=>trim((string)($input['remarks']??'')),'status'=>'Active','createdAt'=>$now,'created_by'=>$actor]);$result['id']=$id;
    }elseif($command==='reverse_refund'){
      $r=document('vendor_refunds',$id,true);if(!$r||!vfScope($r,$vendor,$firm)||$r['status']!=='Active')vfFail('Active refund not found.');if(!trim((string)($input['reason']??'')))vfFail('Enter the reversal reason.');$r['status']='Reversed';$r['reversal_reason']=$input['reason'];$r['reversed_at']=$now;vfPut('vendor_refunds',$id,$r);$eventAmount=(int)$r['amount_cents'];
    }elseif($command==='post_material'||$command==='unlock_material'){
      $p=document('vendor_payments',$id,true);if(!$p||!vfScope($p,$vendor,$firm)||$p['status']!=='Active'||$p['mode']!=='Material')vfFail('Material sale not found.');
      if($command==='unlock_material'){if(!canManageUsers())vfFail('Only an admin can unlock a posted sale.');if(empty($p['tally'])||!trim((string)($input['reason']??'')))vfFail('Enter the reason.');$p['tally_log']=array_merge((array)($p['tally_log']??[]),[$p['tally']+['unlocked_at'=>$now,'reason'=>$input['reason']]]);$p['tally']=null;}
      else{$no=trim((string)($input['no']??''));if($no===''||mb_strlen($no)>60)vfFail('Enter the Tally invoice number.');if(!empty($p['tally']))vfFail('This sale is already posted.');$year=fn($d)=>(int)substr($d,0,4)-((int)substr($d,5,2)<4?1:0);
        foreach(vfRows('vendor_payments') as $x)if($x['firm_id']===$firm&&!empty($x['tally'])&&strcasecmp($x['tally']['no'],$no)===0&&$year($x['tally']['date'])===$year($date))vfFail('Tally No. '.$no.' is already used for '.($x['no']??'another sale').'.');$p['tally']=['no'=>$no,'date'=>$date,'by'=>$actor,'at'=>$now];}
      vfPut('vendor_payments',$id,$p);$result['id']=$id;
    }elseif($command==='supply'){
      // Material given for our own job: nothing is deducted; what is used and returned is tracked until none is left.
      $wo=document('work_orders',(string)($input['work_order_id']??''));if(!$wo||$wo['status']!=='Issued'||!vfScope($wo,$vendor,$firm)||!empty($wo['opening']))vfFail('Choose an issued Work Order of this vendor and firm.');$lines=[];
      foreach((array)($input['materials']??[]) as $m){$name=trim((string)($m['name']??''));if($name==='')continue;$qty=round((float)($m['qty']??0),3);if(!is_finite($qty)||$qty<=0)vfFail('Enter a quantity above zero for '.$name.'.');$lines[]=['material_id'=>mb_substr((string)($m['material_id']??''),0,64),'name'=>mb_substr($name,0,120),'qty'=>$qty,'unit'=>mb_substr(trim((string)($m['unit']??'')),0,20),'used'=>0,'returned'=>0];}
      if(!$lines||count($lines)>50)vfFail('Add 1 to 50 materials.');[$no,$seq]=vfNumber('MI',$firm,$date);$id=bin2hex(random_bytes(16));
      vfPut('vendor_materials',$id,['vendor_id'=>$vendor,'firm_id'=>$firm,'no'=>$no,'seq'=>$seq,'date'=>$date,'work_order_id'=>(string)$input['work_order_id'],'project_id'=>(string)($input['project_id']??''),'store_id'=>mb_substr((string)($input['store_id']??''),0,64),'lines'=>$lines,'status'=>'Open','log'=>[],'createdAt'=>$now,'updatedAt'=>$now,'created_by'=>$actor]);$result['id']=$id;$result['no']=$no;
    }elseif($command==='supply_update'||$command==='supply_cancel'){
      $m=document('vendor_materials',$id,true);if(!$m||!vfScope($m,$vendor,$firm)||$m['status']!=='Open')vfFail('This material is not open. Refresh the page.');
      if($command==='supply_cancel'){foreach($m['lines'] as $l)if($l['used']+$l['returned']>0)vfFail('Some of it is already used or returned, so it cannot be canceled.');if(!trim((string)($input['reason']??'')))vfFail('Enter the reason.');$m['status']='Canceled';$m['cancel_reason']=$input['reason'];}
      else{$any=false;$left=0;$rec=[];foreach($m['lines'] as $i=>&$l){$x=(array)($input['lines'][$i]??[]);$u=round((float)($x['used']??0),3);$r=round((float)($x['returned']??0),3);if(!is_finite($u)||!is_finite($r)||$u<0||$r<0)vfFail('Enter quantities of zero or more.');if($l['used']+$l['returned']+$u+$r>$l['qty']+1e-6)vfFail($l['name'].': more than what is left with the vendor.');if($u+$r>0){$any=true;$rec[]=['name'=>$l['name'],'used'=>$u,'returned'=>$r];}$l['used']=round($l['used']+$u,3);$l['returned']=round($l['returned']+$r,3);$left+=$l['qty']-$l['used']-$l['returned'];}unset($l);
        if(!$any)vfFail('Enter what was used or returned.');$m['log'][]=['date'=>$date,'at'=>$now,'by'=>$actor,'lines'=>$rec,'remarks'=>trim((string)($input['remarks']??''))];if($left<=1e-6)$m['status']='Closed';}
      $m['updatedAt']=$now;vfPut('vendor_materials',$id,$m);$result['id']=$id;
    }elseif($command==='opening'){
      $oid=md5($vendor.'|'.$firm);$old=document('vendor_openings',$oid,true);if($old&&$old['status']==='Active')vfFail('The opening balance of this vendor and firm is already entered and locked. An admin can cancel it to enter it again.');
      $adv=vfMoney(($input['advance']??'')===''?'0':$input['advance']);$list=(array)($input['lines']??[]);if(count($list)>300)vfFail('Enter up to 300 old bills for one vendor.');$ids=[];$sum=0;$seen=[];$pid='';
      foreach($list as $x){$amt=vfMoney($x['amount']??'0');if(!$amt)continue;$no=trim((string)($x['no']??''));$d=vfDate($x['date']??$date);if($d>$date)vfFail('Bill '.$no.' is dated after the opening date.');if($no!==''){if(isset($seen[strtolower($no)])||mb_strlen($no)>60)vfFail('Bill '.$no.' is entered twice or is too long.');$seen[strtolower($no)]=1;}else $no='Opening Balance';
        $wid=bin2hex(random_bytes(16));$ids[]=$wid;$sum+=$amt;vfPut('work_orders',$wid,['vendor_id'=>$vendor,'firm_id'=>$firm,'no'=>$no,'seq'=>0,'date'=>$d,'due_date'=>'','status'=>'Issued','opening'=>true,'revision'=>0,'lines'=>[],'tax_mode'=>'None','subtotal_cents'=>$amt,'gst_cents'=>0,'round_cents'=>0,'total_cents'=>$amt,'value_pending'=>false,'terms'=>'','bill_reference'=>$no,'bill_date'=>$d,'createdAt'=>$now,'updatedAt'=>$now,'created_by'=>$actor]);}
      if(!$ids&&!$adv)vfFail('Enter what we owe the vendor, or the advance given.');
      if($adv){$pid=bin2hex(random_bytes(16));vfPut('vendor_payments',$pid,['vendor_id'=>$vendor,'firm_id'=>$firm,'date'=>$date,'amount_cents'=>$adv,'tds_cents'=>0,'paid_cents'=>$adv,'mode'=>'Opening','account'=>'Before this app','reference'=>'Opening Advance','remarks'=>'','proof'=>null,'status'=>'Active','createdAt'=>$now,'created_by'=>$actor]);}
      vfPut('vendor_openings',$oid,['vendor_id'=>$vendor,'firm_id'=>$firm,'date'=>$date,'owed_cents'=>$sum,'advance_cents'=>$adv,'work_order_ids'=>$ids,'payment_id'=>$pid,'status'=>'Active','log'=>(array)($old['log']??[]),'createdAt'=>$now,'updatedAt'=>$now,'created_by'=>$actor]);$result['id']=$oid;
    }elseif($command==='opening_cancel'){
      if(!canManageUsers())vfFail('Only an admin can change an opening balance.');$o=document('vendor_openings',$id,true);$why=trim((string)($input['reason']??''));if(!$o||$o['status']!=='Active'||!vfScope($o,$vendor,$firm))vfFail('This opening balance is already canceled.');if($why==='')vfFail('Enter the reason.');
      foreach($o['work_order_ids'] as $w)if(vfSettled($w)>0)vfFail('Money is already paid against an opening bill. Undo that first.');if($o['payment_id']!==''&&vfUsed($o['payment_id'])>0)vfFail('The opening advance is already adjusted. Undo that first.');
      foreach($o['work_order_ids'] as $x){$w=document('work_orders',$x,true);if($w){$w['status']='Cancelled';$w['cancel_reason']=$why;$w['cancelled_at']=$now;vfPut('work_orders',$x,$w);}}
      if($o['payment_id']!==''){$p=document('vendor_payments',$o['payment_id'],true);if($p){$p['status']='Reversed';$p['reversal_reason']=$why;$p['reversed_at']=$now;vfPut('vendor_payments',$o['payment_id'],$p);}}
      $o['status']='Canceled';$o['log'][]=['at'=>$now,'by'=>$actor,'reason'=>$why,'owed_cents'=>$o['owed_cents'],'advance_cents'=>$o['advance_cents']];vfPut('vendor_openings',$id,$o);
    }else vfFail('Unknown vendor finance action.');
    $totals=vfTotals($vendor,$firm);vfPut('finance_events',$request,array_merge(['vendor_id'=>$vendor,'firm_id'=>$firm,'payload_hash'=>$requestHash,'command'=>$command,'record_id'=>$result['id']??$id,'date'=>$date,'cash_cents'=>$eventAmount,'actor'=>$actor,'createdAt'=>$now,'reason'=>trim((string)($input['reason']??$input['remarks']??'')),'result'=>$result],$totals));
    txCommit();reply(array_merge($result,['totals'=>$totals]));
}
