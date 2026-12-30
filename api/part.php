<?php
/* User Role "Employee": the person gets only their own part of the records. One place decides it, for every list, count, dashboard and export.
   Each record sent to an Employee carries _p when it is not their own:
     1 = under their own lead or project (shown there), 2 = needed for a screen that is open to all who have its view right, or for the quantities of their own work,
     3 = only the number, customer and links, so that their own record can name its lead or project.
   Records that are none of these are not sent at all. Masters are not limited. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
const PART_PATHS = ['leads','quotations','quote_followups','projects','recce','recce_updates','designs','design_updates','jobs','job_assign','qc','dispatches','installations','wastage','complaints','complaint_updates',
    'proformas','invoices','payments','receipts','receipt_allocations','client_openings','credit_notes','sales_returns','bill_waivers','material_requisitions','work_orders','work_order_versions','vendor_payments','vendor_allocations','vendor_refunds','vendor_openings','vendor_materials','finance_events'];
const PART_MONEY = ['proformas','invoices','payments','receipts','receipt_allocations','client_openings','credit_notes','bill_waivers'];
const PART_VENDOR = ['work_orders','work_order_versions','vendor_payments','vendor_allocations','vendor_refunds','vendor_openings','vendor_materials','finance_events'];
const PART_STUB = ['no','lead_no','fy','seq','ym','status','customer_id','firm_id','lead_id','project_id','quotation_id','job_id','dispatch_id','owner_id','assigned_to','owner','controller','purpose','approved_by','order_canceled','lead_category_id','lead_subcategory_id','lead_subcategory_ids'];
/* How far a quotation of a lead is, the furthest first; the same words as leadQuote in index.html. */
const LEAD_QUOTE = ['Rejected' => [1, 'Rejected'], 'Pending Prepare Quotation' => [2, 'Pending Prepare Quotation'], 'Pending Checking' => [3, 'Pending Checking'], 'Pending Sending' => [4, 'Pending Sending'], 'Pending Approval' => [5, 'Pending Client Approval'], 'Approved' => [6, 'Approved']];
const PART_LINKS = ['lead_id'=>'leads','project_id'=>'projects','quotation_id'=>'quotations','job_id'=>'jobs','dispatch_id'=>'dispatches','recce_id'=>'recce','design_id'=>'designs','complaint_id'=>'complaints','proforma_id'=>'proformas','invoice_id'=>'invoices','receipt_id'=>'receipts','installation_id'=>'installations'];

function partUser(): bool {
    global $user; static $is = null; if ($is !== null) return $is;
    if (!$user || !empty($user['owner'])) return $is = false;
    if (is_array($user['data_own'] ?? null)) return $is = count($user['data_own']) > 0; // set in the rights table: Data Own only for one or more sections
    $roleId = $user['role_id'] ?? ''; if (!is_string($roleId) || $roleId === '') return $is = false;
    $role = document('masters/user-roles/rows', $roleId);
    return $is = $role && strcasecmp(trim((string)($role['name'] ?? '')), 'Employee') === 0;
}
/* Sections where this person sees all records (Data: All in the rights table). Role Employee without the table: none. */
const PART_MODULES = ['leads' => ['leads'], 'recce' => ['recce','recce_updates'], 'design' => ['designs','design_updates'], 'quotations' => ['quotations','quote_followups'],
    'projects' => ['projects','jobs','job_assign','qc','dispatches','installations','wastage','sales_returns','material_requisitions'], 'invoices' => PART_MONEY, 'complaints' => ['complaints','complaint_updates'], 'outsource' => PART_VENDOR];
function partOpen(): array { global $user; $own = $user['data_own'] ?? null; return is_array($own) ? array_values(array_diff(array_keys(PART_MODULES), $own)) : []; }
/* Has the person the view right for one of these screens? A name ending in "." means any screen of that section. No View Permissions set = all screens. */
function partRight(array $views): bool {
    global $user; $have = $user['allowed_views'] ?? null; if (!is_array($have)) return true;
    foreach ($views as $v) foreach ($have as $h) if ($h === $v || (str_ends_with($v, '.') && str_starts_with((string)$h, $v))) return true;
    return false;
}
/* path => [id => record as this person may see it] */
function partScope(): array {
    global $user; $me = (string)$user['id'];
    $D = array_fill_keys(PART_PATHS, []); $L = array_fill_keys(PART_PATHS, []);
    foreach (query('SELECT collection_path,id,body FROM umang_documents WHERE collection_path IN (' . implode(',', array_fill(0, count(PART_PATHS), '?')) . ') ORDER BY collection_path,id', PART_PATHS)->fetchAll(PDO::FETCH_ASSOC) as $r) $D[$r['collection_path']][$r['id']] = json_decode($r['body'], true, 64, JSON_THROW_ON_ERROR);
    $set = function (string $p, string $id, int $level) use (&$L, &$D): void { if (isset($D[$p][$id]) && (!isset($L[$p][$id]) || $L[$p][$id] > $level)) $L[$p][$id] = $level; };
    $at = function (string $p, $id, int $max) use (&$L): bool { return is_string($id) && $id !== '' && ($L[$p][$id] ?? 9) <= $max; };
    // 1. Their own work
    $own = ['leads'=>['assigned_to','owner_id','entered_by'], 'recce'=>['assigned_to','ppt_by'], 'designs'=>['designer'], 'quotations'=>['assigned_to','made_by','sales_person'], 'projects'=>['owner','controller'], 'job_assign'=>['assignee'], 'installations'=>['assignee','ppt_by'], 'complaints'=>['assigned_to']];
    foreach ($own as $p => $keys) foreach ($D[$p] as $id => $b) foreach ($keys as $k) if (($b[$k] ?? '') === $me) { $set($p, (string)$id, 0); break; }
    foreach ($D['leads'] as $id => $b) if (empty($b['entered_by']) && ($b['rec_by'] ?? '') === $me) $set('leads', (string)$id, 0);
    // 2. What belongs to their own leads and projects
    foreach ($D['projects'] as $id => $b) { if ($at('leads', $b['lead_id'] ?? '', 0)) $set('projects', (string)$id, 1); if ($at('projects', (string)$id, 0) && !empty($b['quotation_id'])) $set('quotations', (string)$b['quotation_id'], 1); }
    // Recce and design of their own lead or project are their own too: they show in the Recce and Design pages (owner's rule, 24/12/2026).
    foreach (['quotations','recce','designs','complaints'] as $p) foreach ($D[$p] as $id => $b) if ($at('leads', $b['lead_id'] ?? '', 0) || $at('projects', $b['project_id'] ?? '', 0)) $set($p, (string)$id, in_array($p, ['recce','designs'], true) ? 0 : 1);
    /* One file (owner's rule, 25/12/2026): a lead and its project belong together. Lead owner and lead assigned person have the lead with every project made from it;
       project owner and controller have the project with the lead it came from. All of the file is their own, in every list and count. A person given one task in it has that task only. */
    $leadMine = $leadOf = $projMine = [];
    foreach ($D['leads'] as $id => $b) if (($b['owner_id'] ?? '') === $me || ($b['assigned_to'] ?? '') === $me) $leadMine[$id] = 1;
    foreach ($D['projects'] as $id => $b) {
        $l = (string)($b['lead_id'] ?? ''); $own = ($b['owner'] ?? '') === $me || ($b['controller'] ?? '') === $me;
        if ($own || isset($leadMine[$l])) $projMine[$id] = 1; if ($own && $l !== '') $leadOf[$l] = 1;
    }
    foreach ($leadMine + $leadOf as $id => $x) $set('leads', (string)$id, 0);
    foreach ($projMine as $id => $x) { $set('projects', (string)$id, 0); if (!empty($D['projects'][$id]['quotation_id'])) $set('quotations', (string)$D['projects'][$id]['quotation_id'], 0); }
    foreach (['recce','designs','quotations','complaints'] as $p) foreach ($D[$p] as $id => $b) {
        $pid = (string)($b['project_id'] ?? ''); $l = (string)($b['lead_id'] ?? '');
        if ($pid !== '' ? isset($projMine[$pid]) : isset($leadMine[$l]) || isset($leadOf[$l])) $set($p, (string)$id, 0);
    }
    // A designer opens the recce PPT of the same lead or project.
    $forL = $forP = []; foreach ($D['designs'] as $id => $b) if ($at('designs', (string)$id, 0)) { if (!empty($b['project_id'])) $forP[$b['project_id']] = 1; elseif (!empty($b['lead_id'])) $forL[$b['lead_id']] = 1; }
    foreach ($D['recce'] as $id => $b) if (!empty($b['ppt']) && (!empty($b['project_id']) ? isset($forP[$b['project_id']]) : isset($forL[$b['lead_id'] ?? '']))) $set('recce', (string)$id, 1);
    foreach ($D['jobs'] as $id => $b) if ($at('projects', $b['project_id'] ?? '', 0)) $set('jobs', (string)$id, 1);
    // The project a record belongs to, found through its job, quotation, delivery or bill.
    $mine = function (array $b, int $deep = 0) use (&$mine, &$D, $at): bool {
        if ($at('projects', $b['project_id'] ?? '', 0)) return true; if ($deep > 3) return false;
        foreach (['job_id'=>'jobs','dispatch_id'=>'dispatches','quotation_id'=>'quotations','proforma_id'=>'proformas','invoice_id'=>'invoices','receipt_id'=>'receipts'] as $k => $p) { $x = $b[$k] ?? ''; if (is_string($x) && $x !== '' && isset($D[$p][$x]) && $mine($D[$p][$x], $deep + 1)) return true; }
        if ($deep === 0) foreach (['lines','items','allocations'] as $k) if (is_array($b[$k] ?? null)) foreach ($b[$k] as $l) if (is_array($l) && $mine($l, 1)) return true;
        return false;
    };
    foreach (array_merge(['job_assign','qc','dispatches','installations','wastage','sales_returns','material_requisitions'], PART_MONEY, PART_VENDOR) as $p) foreach ($D[$p] as $id => $b) if ($mine($b)) $set($p, (string)$id, 1);
    // 3. The job behind their own stage or installation, with its other records, so that quantities are right
    foreach (['job_assign','installations'] as $p) foreach ($D[$p] as $id => $b) if ($at($p, (string)$id, 0)) { $set('jobs', (string)($b['job_id'] ?? ''), 2); $set('dispatches', (string)($b['dispatch_id'] ?? ''), 2); }
    // 4. Screens that show everything to those who have the view right
    $all = function (array $paths) use (&$D, $set): void { foreach ($paths as $p) foreach ($D[$p] as $id => $b) $set($p, (string)$id, 2); };
    // Quotations are not among them: with Own only also Pending Prepare Quotation, Checking and Sending hold only their own (owner, 26/12/2026). The Checker gets the ones given to them, while they wait for checking.
    if (partRight(['quotations.checking','leads.checking'])) foreach ($D['quotations'] as $id => $b) if (($b['status'] ?? '') === 'Pending Checking' && ($b['checker'] ?? '') === $me) $set('quotations', (string)$id, 2);
    $goods = ['projects','jobs','job_assign','qc','dispatches','installations','sales_returns'];
    if (partRight(['projects.quality-check-due','projects.pending-delivery','projects.add-delivery','projects.delivered','projects.delivery-items','projects.delivery-certificate-pending','projects.delivery-master','projects.sales-returns'])) $all($goods);
    if (partRight(['invoices.'])) $all(array_merge($goods, ['quotations','wastage'], PART_MONEY, PART_VENDOR));
    if (partRight(INS_VIEWS) && !insOwnOnly()) $all($goods); // the section Installation with Data: All
    if (partRight(['outsource.'])) $all(array_merge($goods, PART_VENDOR));
    if (partRight(['requisition.'])) $all(['projects','jobs','material_requisitions']);
    // The Designer of a job made from designs may change its Item Name and Part (owner, 29/12/2026, djDesigner in design_jobs.php): they get that job, and with it what is given and completed.
    if (partRight(['design.'])) { $myD = array_filter($D['designs'], fn($d) => ($d['designer'] ?? '') === $me);
        foreach ($D['jobs'] as $id => $b) if (($b['status'] ?? '') !== 'Canceled' && (($b['designer'] ?? '') === $me || ($myD && array_filter((array)($b['items'] ?? []), fn($x) => isset($myD[explode(':', (string)($x['src'] ?? ''), 3)[1] ?? '']))))) $set('jobs', (string)$id, 2); }
    foreach (['job_assign','qc','dispatches','installations'] as $p) foreach ($D[$p] as $id => $b) if ($at('jobs', $b['job_id'] ?? '', 2)) $set($p, (string)$id, 2);
    foreach ($D['dispatches'] as $id => $b) foreach ((array)($b['items'] ?? []) as $x) if (is_array($x) && $at('jobs', $x['job_id'] ?? '', 2)) { $set('dispatches', (string)$id, 2); break; }
    // Approved Designs Pending Job Creation: a designer makes the job of their own approved designs (owner's rule, 24/12/2026). For that they get the project and its jobs; of its quotation only the number (6., names only).
    $bare = ['projects' => []];
    if (partRight(['design.pending-jobs'])) {
        $ok = $inP = $inL = []; foreach ($D['design_updates'] as $b) if (($b['kind'] ?? '') === 'approval' && (float)($b['approved'] ?? 0) > 0) $ok[$b['design_id'] ?? ''] = 1;
        foreach ($D['designs'] as $id => $b) if (isset($ok[$id]) && $at('designs', (string)$id, 0)) { if (!empty($b['project_id'])) $inP[$b['project_id']] = 1; elseif (!empty($b['lead_id'])) $inL[$b['lead_id']] = 1; }
        $mk = []; foreach ($D['projects'] as $id => $b) if (($b['status'] ?? '') === 'In Progress' && (isset($inP[$id]) || isset($inL[$b['lead_id'] ?? '']))) { $mk[$id] = 1; $bare['projects'][$id] = 1; }
        foreach ($D['jobs'] as $id => $b) if (isset($mk[$b['project_id'] ?? ''])) $set('jobs', (string)$id, 2);
    }
    // Tasks Pending Assigning: a designer gives the steps of the jobs made from their own designs to a machine or a vendor (owner, 25/12/2026).
    if (partRight(['design.pending-assign'])) foreach ($D['jobs'] as $id => $b) if (($b['designer'] ?? '') === $me && !in_array($b['status'] ?? '', ['Canceled'], true)) { $set('jobs', (string)$id, 1); foreach ($D['job_assign'] as $aid => $a) if (($a['job_id'] ?? '') === (string)$id) $set('job_assign', (string)$aid, 2); }
    // Pending Prepare Quotation also shows every open project that has no quotation yet (owner, 25/12/2026); with Own only for Quotations, their own projects. A canceled quotation does not count.
    $noQuote = []; $allQ = in_array('quotations', partOpen(), true);
    if (partRight(['quotations.prepare'])) {
        $has = []; foreach ($D['quotations'] as $id => $b) if (($b['status'] ?? '') !== 'Canceled') { $has['q:' . $id] = 1; if (is_string($b['project_id'] ?? null)) $has['p:' . $b['project_id']] = 1; if (empty($b['project_id']) && ($b['status'] ?? '') !== 'Approved' && is_string($b['lead_id'] ?? null) && $b['lead_id'] !== '') $has['l:' . $b['lead_id']] = 1; }
        foreach ($D['projects'] as $id => $b) if (($allQ || isset($projMine[$id])) && ($b['status'] ?? '') === 'In Progress' && empty($b['order_canceled']) && (!isFoc($b) || $b['purpose'] === 'Demo') && !isset($has['p:' . $id]) && !isset($has['q:' . (is_string($b['quotation_id'] ?? null) ? $b['quotation_id'] : '')]) && !(empty($b['quotation_id']) && isset($has['l:' . ($b['lead_id'] ?? '')]))) $noQuote[$id] = 1; // made from a lead: the quotation of the lead is on its way
    }
    // The tick "Assign Outsource": every task marked Required Outsource, of whichever designer, is shown to this person (owner, 25/12/2026).
    if (osTick()) foreach ($D['jobs'] as $id => $b) if (!empty($b['need_outsource']) && !in_array($b['status'] ?? '', ['Canceled','Completed'], true)) { $set('jobs', (string)$id, 2); foreach ($D['job_assign'] as $aid => $a) if (($a['job_id'] ?? '') === (string)$id) $set('job_assign', (string)$aid, 2); }
    // 5. Updates and follow-ups go with their record
    foreach (['quote_followups'=>['quotation_id','quotations'],'recce_updates'=>['recce_id','recce'],'design_updates'=>['design_id','designs'],'complaint_updates'=>['complaint_id','complaints']] as $p => [$k, $parent]) foreach ($D[$p] as $id => $b) if (isset($L[$parent][$b[$k] ?? ''])) $set($p, (string)$id, $L[$parent][$b[$k]]);
    // Sections set to Data: All are shown in full. Last of all, so that they never make the records of another section "their own".
    foreach (partOpen() as $mod) foreach (PART_MODULES[$mod] as $p) foreach ($D[$p] ?? [] as $id => $b) $set($p, (string)$id, 0);
    // 6. Names only: what the records above point to
    $out = array_fill_keys(PART_PATHS, []); $todo = [];
    foreach ($L as $p => $ids) foreach ($ids as $id => $level) { $b = $D[$p][$id]; $todo[] = $b; if ($level) $b['_p'] = $level; $out[$p][$id] = $b; }
    foreach ($bare as $p => $ids) foreach (array_keys($ids) as $id) if (isset($D[$p][$id]) && !isset($out[$p][$id])) { $b = partBare($D[$p][$id]); $out[$p][$id] = $b; $todo[] = $b; }
    // Of a project that is not their own only the short form is sent, and it can't be saved (_np). _nq says that it has no quotation: the app can't know, because this person is not sent every quotation.
    foreach (array_keys($noQuote) as $id) {
        if (!isset($out['projects'][$id])) { $b = partBare($D['projects'][$id]); $b['_np'] = 1; $out['projects'][$id] = $b; $todo[] = $b; }
        $out['projects'][$id]['_nq'] = 1;
    }
    // A quotation or lead of theirs that already has a project must not look as if it had none.
    $known = []; foreach (['recce','designs','quotations'] as $p) foreach ($L[$p] as $id => $level) if (!empty($D[$p][$id]['lead_id'])) $known[$D[$p][$id]['lead_id']] = 1;
    foreach ($D['projects'] as $id => $b) if (!isset($out['projects'][$id]) && (isset($L['quotations'][$b['quotation_id'] ?? '']) || isset($known[$b['lead_id'] ?? '']))) $todo[] = ['project_id' => (string)$id];
    while ($todo) {
        $b = array_pop($todo);
        foreach (PART_LINKS as $k => $p) { $id = $b[$k] ?? ''; if (!is_string($id) || $id === '' || isset($out[$p][$id]) || !isset($D[$p][$id])) continue; $s = array_intersect_key($D[$p][$id], array_flip(PART_STUB)); $s['_p'] = 3; $out[$p][$id] = $s; $todo[] = $s; }
    }
    // Design Missing Project (owner, 29/12/2026) shows how far the quotation of the lead is. Of a quotation that is not theirs only that one word is sent, on the lead (_qs).
    if (partRight(['design.missing-project'])) {
        $q = []; foreach ($D['quotations'] as $b) { $l = (string)($b['lead_id'] ?? ''); $r = LEAD_QUOTE[$b['status'] ?? ''] ?? null; if ($l !== '' && $r && empty($b['project_id']) && $r[0] > ($q[$l][0] ?? 0)) $q[$l] = $r; }
        foreach ($L['designs'] as $id => $level) { $b = $D['designs'][$id]; $l = (string)($b['lead_id'] ?? ''); if ($l !== '' && empty($b['project_id']) && isset($out['leads'][$l])) $out['leads'][$l]['_qs'] = $q[$l][1] ?? 'No quotation'; }
    }
    foreach ($out as &$rows) ksort($rows, SORT_STRING); unset($rows);
    return $out;
}
/* What a job form needs of a project. Only the fields named here are sent, so nothing added later slips through. */
function partBare(array $b): array { return array_intersect_key($b, array_flip(array_merge(PART_STUB, ['date','due','sheet_status','rec_at','createdAt','updatedAt']))) + ['_p' => 2]; }
function partRows(array $rows): array { $o = []; foreach ($rows as $id => $b) $o[] = ['id' => (string)$id, 'data' => $b]; return $o; }
/* The lists of an Employee. A list is sent again only when something in it changed: its token holds the place in the change log and a mark of the list.
   r6 is the number of the rules above: raise it when they change, or a browser keeps what it got before until some record changes. */
function partBatch(array $paths, array $tokens, int $cur): array {
    $tail = (int)query('SELECT COUNT(*) FROM umang_changes WHERE seq>?', [$cur - 200])->fetchColumn(); $now = 'e' . $cur . 'c' . $tail . 'r6'; $lists = $vers = [];
    foreach ($paths as $p) {
        $had = (string)($tokens[$p] ?? ''); if (str_starts_with($had, $now . '-')) { $vers[$p] = $had; continue; }
        $rows = partRows($p === 'project_rates' ? djRatesOwn() : partNow()[$p]); $mark = substr(md5(json_encode($rows, JSON_UNESCAPED_UNICODE)), 0, 16);
        if (!preg_match('/^e\d+c\d+(?:r\d+)?-([0-9a-f]{16})$/', $had, $m) || $m[1] !== $mark) $lists[$p] = $rows;
        $vers[$p] = $now . '-' . $mark;
    }
    return [$lists, $vers];
}
function partNow(): array { static $scope = null; return $scope ??= partScope(); } // once for each request
/* May this Employee see (or change) the record? Follow-ups of a lead go with the lead. */
function partFind(string $path, string $id): ?array { return partNow()[$path][$id] ?? null; }
function partLeadOf(string $path): ?string { return preg_match('#^leads/([a-zA-Z0-9_-]{1,96})/followups$#', $path, $m) ? $m[1] : null; }
/* The next number must also pass the numbers of records the person does not see. */
function partCounter(string $id, ?array $body): ?array {
    foreach (['recce'=>'recce','design'=>'designs','project'=>'projects','job'=>'jobs','dsp'=>'dispatches','lead'=>'leads','cmp'=>'complaints','quote'=>'quotations','pi'=>'proformas'] as $pre => $p) {
        if (!str_starts_with($id, $pre . '-')) continue; $rest = substr($id, strlen($pre) + 1); $top = 0;
        foreach (query('SELECT body FROM umang_documents WHERE collection_path=?', [$p])->fetchAll(PDO::FETCH_COLUMN) as $j) { $b = json_decode($j, true); $k = $p === 'complaints' ? ($b['ym'] ?? '') : (in_array($p, ['quotations','proformas'], true) ? ($b['firm_id'] ?? '') . '-' : '') . ($b['fy'] ?? ''); if ($k === $rest) $top = max($top, (int)($b['seq'] ?? 0)); }
        if ($top + 1 > (int)($body['next'] ?? 1)) $body = array_merge($body ?? [], ['next' => $top + 1]);
    }
    return $body;
}
