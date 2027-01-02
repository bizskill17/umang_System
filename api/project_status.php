<?php
/* Project Status as an image, every hour in a WhatsApp group (owner, 02/01/2027: "i want send in an image in whats app group every hourly 10 to 8 PM").
   1. psWorks(): what is still open in each project that is in progress. It is openWork() of index.html, line for line, with the rules it uses (jobs, design rows, billing, vendor tasks), because nobody has to be signed in
      when the image goes out. WHEN ONE OF THESE RULES IS CHANGED IN THE APP, CHANGE IT HERE TOO: tests/project_status_test.cjs compares both on the same data and stops the upload if they differ.
   2. psImage(): the table as a PNG.
   Nothing is saved or changed here. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }

/* ---------- small helpers that count as JavaScript does ---------- */
function psN($v): float { if (is_bool($v)) return $v ? 1.0 : 0.0; if (is_string($v)) { $v = trim($v); return is_numeric($v) ? (float)$v : 0.0; } return is_int($v) || is_float($v) ? (float)$v : 0.0; }
function psF($v): float { return is_scalar($v) && preg_match('/^\s*[-+]?(\d+\.?\d*|\.\d+)(e[-+]?\d+)?/i', (string)$v, $m) ? (float)$m[0] : 0.0; } // parseFloat
function psT($v): bool { return !($v === null || $v === false || $v === '' || $v === 0 || $v === 0.0); }
function psR2(float $x): float { return floor($x * 100 + 0.5) / 100; }
function psQ3(float $x): float { return floor($x * 1000 + 0.5) / 1000; }
function psKey($s): string { return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', is_scalar($s) ? (string)$s : ''))); }
const PS_AREA = ['foot' => 1, 'inch' => 1 / 144, 'cm' => 1 / 900, 'metre' => 10.7639];
const PS_TOL = 0.5;
const PS_SHEET = ['sheet_contact_person', 'sheet_contact_number', 'billing_name', 'outsource', 'vendor_ids', 'outsource_job', 'install_location', 'recce_ppt_by', 'job_type', 'note_printing', 'note_fabrication', 'note_delivery', 'material_date', 'note_installation', 'install_cert', 'billing_type', 'material', 'notes']; // sheetFields()
const PS_PATHS = ['projects', 'leads', 'quotations', 'jobs', 'job_assign', 'qc', 'dispatches', 'recce', 'designs', 'design_updates', 'proformas', 'sales_returns', 'credit_notes', 'bill_waivers', 'project_rates', 'work_orders', 'installations',
    'masters/vendors/rows', 'masters/job-steps/rows', 'masters/part-names/rows', 'masters/items/rows'];

/* All records the rules need, by path and id. */
function psLoad(): array {
    $D = array_fill_keys(PS_PATHS, []);
    foreach (PS_PATHS as $p) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id', [$p])->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode((string)$r['body'], true); if (is_array($b)) { $b['id'] = (string)$r['id']; $D[$p][(string)$r['id']] = $b; } }
    return $D;
}

final class PsWork {
    private array $D; private array $ix = []; private array $stages; private array $disp = []; private array $done = []; private array $asg = []; private array $qc = []; private array $appr = []; private array $inJob = []; private array $old = []; private array $noWo = []; private array $memo = [];
    public function __construct(array $D) {
        $this->D = $D; $st = $D['masters/job-steps/rows'];
        // UmangSteps.all()
        $on = array_values(array_filter($st, fn($x) => ($x['status'] ?? '') !== 'Inactive')); usort($on, fn($a, $b) => (psN($a['order'] ?? 0) ?: 999) <=> (psN($b['order'] ?? 0) ?: 999) ?: strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));
        $this->stages = $st ? array_map(fn($x) => (string)($x['name'] ?? ''), $on) : ['Printing', 'Laser', 'Fabrication', 'Cutting'];
        foreach ($D['dispatches'] as $d) foreach ((array)($d['items'] ?? []) as $x) { $k = ($x['job_id'] ?? '') . '|' . ($x['lid'] ?? ''); $this->disp[$k] = ($this->disp[$k] ?? 0) + psN($x['qty'] ?? 0); }
        foreach ($D['job_assign'] as $a) { $k = ($a['job_id'] ?? '') . '|' . ($a['lid'] ?? ''); $this->asg[$k][] = $a; $s = $k . '|' . ($a['stage'] ?? ''); $this->done[$s] = ($this->done[$s] ?? 0) + psN($a['completed'] ?? 0); }
        foreach ($D['qc'] as $r) $this->qc[($r['job_id'] ?? '') . '|' . ($r['lid'] ?? '')][] = $r;
        foreach ($this->qc as &$l) usort($l, fn($a, $b) => strcmp((string)($a['createdAt'] ?? ''), (string)($b['createdAt'] ?? ''))); unset($l);
        foreach ($D['design_updates'] as $u) if (($u['kind'] ?? '') === 'approval' && psN($u['approved'] ?? 0) > 0) $this->appr[$u['design_id'] ?? ''][] = $u;
        foreach ($D['jobs'] as $j) {
            if (($j['status'] ?? '') !== 'Canceled') { foreach ((array)($j['design_lines'] ?? []) as $id) $this->inJob[(string)$id] = 1; foreach ((array)($j['items'] ?? []) as $x) if ($this->isD($x['src'] ?? '')) $this->inJob[$x['src']] = 1; }
            if (($j['status'] ?? '') !== 'Canceled' || psT($j['short_close'] ?? null)) foreach ($this->jobItems($j) as $x) { $s = (string)($x['src'] ?? ''); if ($s !== '' && !$this->isD($s) && !$this->isJ($s)) $this->old[$s] = ($this->old[$s] ?? 0) + psN($x['qty'] ?? 0); }
        }
        $this->noOrders();
    }
    private function by(string $p, string $f, string $v): array { if (!isset($this->ix[$p][$f])) { $m = []; foreach ($this->D[$p] as $r) if (is_string($r[$f] ?? null)) $m[$r[$f]][] = $r; $this->ix[$p][$f] = $m; } return $v === '' ? [] : ($this->ix[$p][$f][$v] ?? []); }
    private function get(string $p, $id): ?array { return is_string($id) && $id !== '' ? ($this->D[$p][$id] ?? null) : null; }
    private function isD($s): bool { return str_starts_with((string)$s, 'D:'); }
    private function isJ($s): bool { return str_starts_with((string)$s, 'J:'); }
    private function jobItems(array $j): array { return (array)(($j['short_close'] ?? [])['items'] ?? $j['items'] ?? []); }
    private function isFoc(array $p): bool { return (($p['purpose'] ?? '') ?: 'Regular') !== 'Regular'; }
    private function isDemo(array $p): bool { return ($p['purpose'] ?? '') === 'Demo'; }
    /* ofProject(): the records of a project, and those of its lead that name no project */
    private function of(string $c, array $p): array { $lead = (string)($p['lead_id'] ?? ''); return array_merge($this->by($c, 'project_id', $p['id']), $lead === '' ? [] : array_values(array_filter($this->by($c, 'lead_id', $lead), fn($x) => !psT($x['project_id'] ?? null)))); }

    /* ---------- jobs: steps, quality check, delivery ---------- */
    private function partsOf(array $it): array {
        if (!empty($it['parts'])) return array_values($it['parts']); $s = (array)($it['steps'] ?? []); $type = ($it['type'] ?? '') ?: ($s ? 'Production' : 'Readymade');
        return $type === 'Production' ? [['lid' => $it['lid'] ?? '', 'per' => 1, 'qty' => psN($it['qty'] ?? 0), 'steps' => array_values(array_filter($s, fn($x) => $x !== 'Assembly'))]] : [];
    }
    private function asgOf(string $j, string $lid, string $stage): array { return array_values(array_filter($this->asg[$j . '|' . $lid] ?? [], fn($a) => ($a['stage'] ?? '') === $stage)); }
    private function out(string $j, string $lid, string $stage): float { return psQ3($this->done[$j . '|' . $lid . '|' . $stage] ?? 0); }
    private function used(string $j, string $lid, string $stage): float { $s = 0.0; foreach ($this->asgOf($j, $lid, $stage) as $a) $s += psT($a['closed'] ?? null) ? psN($a['completed'] ?? 0) : psN($a['qty'] ?? 0); return psQ3($s); }
    private function finalOut(array $j, array $it): float {
        $ps = $this->partsOf($it); $q = psN($it['qty'] ?? 0); if (!$ps) return $q; $m = INF;
        foreach ($ps as $p) { $o = INF; foreach ((array)($p['steps'] ?? []) as $s) $o = min($o, $this->out($j['id'], (string)($p['lid'] ?? ''), (string)$s)); if ($o === INF) $o = psN($p['qty'] ?? 0); $m = min($m, $o / (psN($p['per'] ?? 0) ?: 1)); }
        return psQ3(floor($q) === $q ? floor($m + 1e-6) : $m);
    }
    private function passed(string $j, string $lid): float { $s = 0.0; foreach ($this->qc[$j . '|' . $lid] ?? [] as $r) $s += psN($r['passed'] ?? 0); return psQ3($s); }
    private function onHold(string $j, string $lid): float { $l = $this->qc[$j . '|' . $lid] ?? []; return $l ? psN(end($l)['hold'] ?? 0) : 0.0; }
    private function qcPending(array $j, array $it): bool { $l = (string)($it['lid'] ?? ''); $h = $this->onHold($j['id'], $l); return psQ3($this->finalOut($j, $it) - $this->passed($j['id'], $l) - $h) > 1e-6 || $h > 0; }
    private function sent(string $j, string $lid): float { return psQ3($this->disp[$j . '|' . $lid] ?? 0); }
    private function deliverable(array $j, array $it): float { $l = (string)($it['lid'] ?? ''); return psQ3(min($this->passed($j['id'], $l), psN($it['qty'] ?? 0)) - $this->sent($j['id'], $l)); }
    /* openSteps(): a step that is given and not finished, or free and the next one of its part */
    private function openSteps(array $j, array $it, array $part): array {
        $ord = fn($s) => ($i = array_search($s, $this->stages, true)) === false ? -1 : $i; $steps = array_values((array)($part['steps'] ?? [])); usort($steps, fn($a, $b) => $ord($a) <=> $ord($b));
        $next = true; $o = []; $lid = (string)($part['lid'] ?? ''); $q = psN($part['qty'] ?? 0);
        foreach ($steps as $s) {
            $given = false; if ($s !== 'Assembly' && $lid !== '') foreach ($this->asgOf($j['id'], $lid, $s) as $a) if (!psT($a['no_assign_date'] ?? null) && ($this->done[$j['id'] . '|' . $lid . '|' . $s] ?? 0) < $q - 1e-9 && !psT($a['closed'] ?? null)) $given = true;
            $free = psQ3($q - $this->used($j['id'], $lid, $s)) > 1e-6; if ($given || ($free && $next)) $o[] = $s; if ($given || $free) $next = false;
        }
        return $o;
    }
    private function jobs(array $p): array { return array_values(array_filter($this->by('jobs', 'project_id', $p['id']), fn($j) => ($j['status'] ?? '') !== 'Canceled')); }

    /* ---------- quotations, sheet, designs ---------- */
    private function quotes(string $pid): array { $own = (string)($this->D['projects'][$pid]['quotation_id'] ?? ''); $o = []; if ($q = $this->get('quotations', $own)) $o[$own] = $q; foreach ($this->by('quotations', 'project_id', $pid) as $q) $o[$q['id']] = $q; return $o; }
    private function approved(string $pid): array { return array_filter($this->quotes($pid), fn($q) => ($q['status'] ?? '') === 'Approved'); }
    private function onlyCharges(array $p): bool {
        $a = $this->approved($p['id']); if (!$a) return false; foreach ($this->quotes($p['id']) as $q) if (psT($q['approved_once'] ?? null) && !in_array($q['status'] ?? '', ['Approved', 'Canceled'], true)) return false;
        foreach ($a as $q) { if (($q['mode'] ?? '') === 'upload' || empty($q['items'])) return false; foreach ($q['items'] as $it) if (($it['kind'] ?? '') !== 'charge') return false; } return true;
    }
    private function needQuote(array $p): bool { return !psT($p['order_canceled'] ?? null) && !($this->isFoc($p) && !$this->isDemo($p)) && !$this->approved($p['id']); }
    private function sheetFirst(array $p): bool { return psT($p['sheet_status'] ?? null) && $p['sheet_status'] !== 'Submitted'; }
    private function sheetPending(array $p): bool {
        if (psT($p['sheet_status'] ?? null)) return $p['sheet_status'] !== 'Submitted'; if (!empty($p['sheet_documents'])) return false;
        foreach (PS_SHEET as $k) { $v = $p[$k] ?? null; if (is_array($v) ? trim(implode(',', array_map(fn($x) => is_scalar($x) ? (string)$x : 'x', $v))) !== '' : psT($v) && trim((string)$v) !== '') return false; } return true;
    }
    private function pendJob(array $p): bool { return !psT($p['order_canceled'] ?? null) && !$this->sheetFirst($p) && !$this->jobs($p) && !$this->onlyCharges($p); }
    private function off(array $r): bool { $l = $this->get('leads', $r['lead_id'] ?? ''); $p = $this->get('projects', $r['project_id'] ?? ''); return ($l && (($l['status'] ?? '') === 'Canceled' || psT($l['canceled_at'] ?? null))) || ($p && ($p['status'] ?? '') === 'Canceled'); }
    private function recceOpen(array $r): bool { $d = (array)($r['done'] ?? []); return psN($r['units'] ?? 0) > psN($d['denied'] ?? 0) + psN($d['completed'] ?? 0) + psN($d['cancel'] ?? 0) && !$this->off($r); }
    private function designOpen(array $d): bool { if (($d['status'] ?? '') === 'Canceled') return false; $k = (array)($d['done'] ?? []); $c = psN($k['completed'] ?? 0); return (psN($d['count'] ?? 0) > psN($k['cancel'] ?? 0) + $c || ($c > 0 && $c - psN($k['approved'] ?? 0) > 0)) && !$this->off($d); }
    private function noDesigner(array $p): bool {
        if (psT($p['order_canceled'] ?? null) || $this->jobs($p) || $this->onlyCharges($p)) return false;
        foreach ($this->of('designs', $p) as $d) if (($d['status'] ?? '') !== 'Canceled' && !(psN($d['count'] ?? 0) > 0 && psN(((array)($d['done'] ?? []))['cancel'] ?? 0) >= psN($d['count']))) return false; return true;
    }
    /* openLines(): an approved design that no job has */
    private function openLines(array $p): bool {
        if (psT($p['order_canceled'] ?? null) || $this->sheetFirst($p)) return false;
        foreach ($this->of('designs', $p) as $d) if (($d['status'] ?? '') !== 'Canceled') foreach ($this->appr[$d['id']] ?? [] as $u) {
            if (isset($this->inJob[$u['id']])) continue; if (empty($d['lines'])) return true;
            foreach ($d['lines'] as $l) if (($l['ok'] ?? '') === $u['id'] && !isset($this->inJob['D:' . $d['id'] . ':' . ($l['k'] ?? '')])) return true;
        }
        return false;
    }

    /* ---------- billing: lines() of assets/proforma.js and assets/design-jobs.js ---------- */
    private function itemName($id): string { return psKey((($this->get('masters/part-names/rows', $id) ?? $this->get('masters/items/rows', $id)) ?? [])['name'] ?? ''); }
    private function inches(array $it): float { return max(psF($it['width'] ?? 0), psF($it['height'] ?? 0)); }
    private function perInch(array $it): bool { return ($it['kind'] ?? '') !== 'charge' && preg_match('/^r(unning|un|ng)?inch(es)?$/D', (string)preg_replace('/[^a-z]/', '', strtolower((string)($it['uom'] ?? '')))) && $this->inches($it) > 0; }
    private function unit(array $it): float { return PS_AREA[strtolower(trim((string)($it['uom'] ?? '')))] ?? 0; }
    private function sized(array $it): bool { return psN($it['width'] ?? 0) > 0 && psN($it['height'] ?? 0) > 0 && $this->unit($it) > 0; }
    private function qBase(array $it): float { // the amount before GST of a line of a quotation
        if (isset($it['base'])) return psN($it['base']); $q = psF($it['qty'] ?? 0); $f = $this->unit($it); $full = fn($k) => trim((string)($it[$k] ?? '')) !== '' && (string)$it[$k] !== '0';
        return psR2(($full('width') && $full('height') && trim((string)($it['qty'] ?? '')) !== '' && $f ? $q * psF($it['width']) * psF($it['height']) * $f : ($this->perInch($it) ? $q * $this->inches($it) : $q)) * psF($it['rate'] ?? 0));
    }
    private function counts(array $x): string { if ($this->sized($x) || $this->perInch($x)) return 'nos'; $u = (string)preg_replace('/[^a-z]/', '', strtolower((string)($x['uom'] ?? ''))); return $u === '' || preg_match('/^(nos?|numbers?|pcs?|pieces?|each|units?)$/D', $u) ? 'nos' : (preg_match('/^(sqf(oo|ee)?t|squaref(oo|ee)t|sft)$/D', $u) ? 'sqft' : $u); }
    private function fit(?array $r, array $x): ?array { $per = $r['per'] ?? ''; return $r && (!psT($r['item'] ?? null) || $r['item'] === ($x['item_id'] ?? null)) && ($per === 'area' ? $this->sized($x) : ($per === 'inch' ? $this->perInch($x) : true)) ? $r : null; }
    private function auto(string $pid): array {
        $by = []; foreach ($this->approved($pid) as $q) if (($q['mode'] ?? '') !== 'upload') foreach ((array)($q['items'] ?? []) as $it) {
            if (($it['kind'] ?? '') === 'charge' || !(psN($it['rate'] ?? 0) > 0) || !psT($it['item_id'] ?? null)) continue; $n = $this->itemName($it['item_id']); if ($n === '') continue; $run = $this->perInch($it);
            $r = ['rate' => psN($it['rate']), 'per' => $run ? 'inch' : ($this->sized($it) ? 'area' : 'piece'), 'disc' => psN($it['disc_pct'] ?? 0), 'gst' => (string)psN($it['gst_pct'] ?? 0)]; $k = json_encode($r); $n = ($run ? "\1" : '') . $n; $by[$n][$k]['r'] = $r; $by[$n][$k]['u'][$this->counts($it)] = 1;
        } return $by;
    }
    private function autoRate(array $by, array $x, string $src): ?array {
        $n = $this->itemName($x['item_id'] ?? ''); $m = $n === '' ? [] : ($by[($this->perInch($x) ? "\1" : '') . $n] ?? []); if (count($m) !== 1) return null; $a = reset($m); if ($a['r']['per'] !== 'piece' || !$this->isJ($src)) return $a['r'];
        $c = $this->counts($x); return isset($a['u'][$c]) ? $a['r'] : ($this->sized($x) && isset($a['u']['sqft']) ? ['per' => 'area'] + $a['r'] : null);
    }
    private function worth(array $x, ?array $r): float {
        if (!$r || !(psN($r['rate'] ?? 0) > 0)) return 0.0; $q = psN($x['qty'] ?? 0); if (($r['per'] ?? '') === 'area') $q *= psN($x['width'] ?? 0) * psN($x['height'] ?? 0) * $this->unit($x); if (($r['per'] ?? '') === 'inch') $q *= $this->inches($x);
        return psR2($q * psN($r['rate']) * (1 - min(100, max(0, psN($r['disc'] ?? 0))) / 100));
    }
    private function sums(string $path, string $pid, callable $ok, string $list, string $val): array { $o = []; foreach ($this->by($path, 'project_id', $pid) as $r) if ($ok($r)) foreach ($list === '' ? [$r] : (array)($r[$list] ?? []) as $l) { $s = (string)($l['src'] ?? ''); $o[$s] = ($o[$s] ?? 0) + psN($l[$val] ?? 0); } return $o; }
    private function onBills(string $pid, bool $posted): array { return $this->sums('proformas', $pid, fn($p) => ($p['status'] ?? '') !== 'Canceled' && ($p['type'] ?? '') === 'Bill' && (!$posted || ($p['status'] ?? '') === 'Posted'), 'lines', 'base'); }
    private function lines(array $p): array {
        $pid = $p['id']; if (isset($this->memo[$pid])) return $this->memo[$pid]; if ($this->isFoc($p)) return $this->memo[$pid] = [];
        $used = $this->onBills($pid, false); $wv = $this->sums('bill_waivers', $pid, fn($w) => ($w['status'] ?? '') === 'Active', '', 'base'); $bk = $this->sums('sales_returns', $pid, fn($r) => ($r['status'] ?? '') === 'Active' && ($r['outcome'] ?? '') === 'Credit', 'items', 'qty');
        $cr = $this->sums('credit_notes', $pid, fn($c) => ($c['status'] ?? '') !== 'Canceled', 'lines', 'base'); $rb = $this->sums('credit_notes', $pid, fn($c) => ($c['status'] ?? '') !== 'Canceled' && ($c['kind'] ?? '') === 'return', 'lines', 'base');
        $sent = []; foreach ($this->jobs($p) as $j) foreach ((array)($j['items'] ?? []) as $it) if (psT($it['src'] ?? null)) $sent[$it['src']] = ($sent[$it['src']] ?? 0) + $this->sent($j['id'], (string)($it['lid'] ?? ''));
        // srcs(): the items of the jobs that are billed from the job, the oldest job first
        $js = array_values(array_filter($this->by('jobs', 'project_id', $pid), fn($j) => ($j['status'] ?? '') !== 'Canceled' || psT($j['short_close'] ?? null))); usort($js, fn($a, $b) => strcmp((string)($a['fy'] ?? ''), (string)($b['fy'] ?? '')) ?: psN($a['seq'] ?? 0) <=> psN($b['seq'] ?? 0));
        $own = []; $design = false; foreach ($js as $j) foreach ($this->jobItems($j) as $x) { $s = (string)($x['src'] ?? ''); if ($this->isD($s) || $this->isJ($s)) { $own[$s] = $x; if ($this->isD($s)) $design = true; } }
        $pool = []; $out = []; $oc = $p['order_canceled'] ?? null; $whole = psT($oc) && !psT($oc['by_job'] ?? null);
        foreach ($this->quotes($pid) as $q) {
            if (($q['status'] ?? '') === 'Canceled' || ($q['mode'] ?? '') === 'upload' || !psT($q['no'] ?? null)) continue;
            foreach (array_values((array)($q['items'] ?? [])) as $i => $it) {
                $src = $q['id'] . ':' . (isset($it['lk']) && $it['lk'] !== '' ? $it['lk'] : $i); $b = $used[$src] ?? 0; $total = $this->qBase($it); $charge = ($it['kind'] ?? '') === 'charge'; $qq = psN($it['qty'] ?? 0); $old = $this->old[$src] ?? 0;
                $part = $charge || ($whole && (($it['make'] ?? '') === 'Readymade' || !$design)) ? 1.0 : min(1, max($qq ? $old / $qq : 0, $total ? $b / $total : 0)); $far = $charge ? 0 : $b;
                if ($far > PS_TOL) { $far -= ($cr[$src] ?? 0) + $total * min(1, $qq ? $old / $qq : 0); if ($far > PS_TOL) { $n = $this->itemName($it['item_id'] ?? ''); $pool[$n] = ($pool[$n] ?? 0) + $far; } }
                if ($part <= 0) continue; if ($part < 1) { $total = psR2($total * $part); $qq = psQ3($qq * $part); } if ($total <= 0) continue;
                $left = max(0, psR2($total - $b - ($wv[$src] ?? 0))); if ($left < PS_TOL) $left = 0; $del = $charge ? 0 : min(1, $qq ? max(0, ($sent[$src] ?? 0) - ($bk[$src] ?? 0)) / $qq : 0);
                $out[] = ['src' => $src, 'firm' => $q['firm_id'] ?? '', 'charge' => $charge, 'own' => false, 'rated' => true, 'total' => $total, 'waived' => psR2($wv[$src] ?? 0), 'ahead' => 0, 'left' => $left, 'wait' => false,
                    'due' => $charge ? 0 : min($left, max(0, psR2($total * $del + ($rb[$src] ?? 0) - $b))), 'block' => ($q['status'] ?? '') !== 'Approved' || ($it['chk'] ?? '') === 'pending'];
            }
        }
        if ($own) {
            $aq = $this->approved($pid); ksort($aq, SORT_STRING); $q0 = $aq[$p['quotation_id'] ?? ''] ?? (reset($aq) ?: null); $rates = (array)(($this->get('project_rates', $pid) ?? [])['rates'] ?? []); $auto = $this->auto($pid); $go = [];
            foreach ($this->by('dispatches', 'project_id', $pid) as $d) foreach ((array)($d['items'] ?? []) as $x) { $s = ''; foreach ((array)(($this->get('jobs', $x['job_id'] ?? '') ?? [])['items'] ?? []) as $it) if (($it['lid'] ?? null) === ($x['lid'] ?? null)) { $s = (string)($it['src'] ?? ''); break; } if ($this->isD($s) || $this->isJ($s)) $go[$s] = ($go[$s] ?? 0) + psN($x['qty'] ?? 0); }
            foreach ($own as $s => $x) {
                $s = (string)$s; $r = $this->fit(is_array($rates[$s] ?? null) ? $rates[$s] : null, $x) ?? $this->fit($this->autoRate($auto, $x, $s), $x); $total = $this->worth($x, $r); $qq = psN($x['qty'] ?? 0); $b = $used[$s] ?? 0; $n = $this->itemName($x['item_id'] ?? '');
                $ah = $this->isJ($s) ? max(0, psR2(min($pool[$n] ?? 0, $total))) : 0; $left = max(0, psR2($total - $b - ($wv[$s] ?? 0) - $ah)); $ready = max(0, psQ3($go[$s] ?? 0) - ($bk[$s] ?? 0)); $f = $qq ? min(1, $ready / $qq) : 0; if ($ah) $pool[$n] -= $ah; if ($left < PS_TOL) $left = 0;
                $out[] = ['src' => $s, 'firm' => ($q0 ?? [])['firm_id'] ?? '', 'charge' => false, 'own' => true, 'rated' => (bool)$r, 'total' => $total, 'waived' => psR2($wv[$s] ?? 0), 'ahead' => $ah, 'left' => $left, 'wait' => !$r && $ready > 0, 'due' => min($left, max(0, psR2($total * $f + ($rb[$s] ?? 0) - $b - $ah))), 'block' => !$q0 || !$r];
            }
        }
        return $this->memo[$pid] = $out;
    }
    private function billNow(array $p): bool { // toBill() > 0, or goods on challans whose rate is missing
        foreach ($this->lines($p) as $x) if ($x['due'] >= PS_TOL || $x['wait']) return true; return false;
    }
    private function billOpen(array $p): bool { // unposted() > 0, unrated() or notesOpen()
        $post = $this->onBills($p['id'], true); $t = 0.0; foreach ($this->lines($p) as $x) { if ($x['own'] && !$x['rated']) return true; $l = $x['total'] - $x['waived'] - $x['ahead'] - ($post[$x['src']] ?? 0); if ($l >= PS_TOL) $t += $l; } if (psR2($t) > 0) return true;
        foreach ($this->by('credit_notes', 'project_id', $p['id']) as $c) if (($c['status'] ?? '') === 'Pending Tally') return true; return false;
    }

    /* ---------- vendor tasks without a Work Order: noOrder() of assets/work-orders.js ---------- */
    private function noOrders(): void {
        $V = $this->D['masters/vendors/rows']; $vid = function ($x) use ($V): string { $x = is_scalar($x) ? (string)$x : ''; if (psT($V[$x]['name'] ?? null)) return $x; $k = mb_strtolower(trim($x)); $o = []; foreach ($V as $v) if (mb_strtolower(trim((string)($v['name'] ?? ''))) === $k) $o[] = $v['id']; return count($o) === 1 ? $o[0] : ''; };
        $has = []; foreach ($this->D['work_orders'] as $w) if (($w['status'] ?? '') === 'Issued') foreach ((array)($w['lines'] ?? []) as $l) if (!(psN($l['quantity'] ?? 0) <= 0 && psN($l['cancelled'] ?? 0) > 0)) $has[(string)($l['assignment_key'] ?? '')] = 1;
        $put = function (string $kind, array $r, $vendor, string $pid, string $lead) use ($vid, &$has): void { if (!psT($vendor) || isset($has[$kind . ':' . $r['id'] . ':' . $vid($vendor)])) return; if ($pid !== '') { $this->noWo[$pid] = 1; return; } if ($lead !== '') foreach ($this->by('projects', 'lead_id', $lead) as $p) $this->noWo[$p['id']] = 1; };
        foreach (['recce', 'designs'] as $c) foreach ($this->D[$c] as $r) if (($r['status'] ?? '') !== 'Canceled') $put($c, $r, $r['vendor_id'] ?? null, (string)($r['project_id'] ?? ''), (string)($r['lead_id'] ?? ''));
        foreach ($this->D['job_assign'] as $a) $put('job_assign', $a, $a['vendor_id'] ?? null, (string)(($this->get('projects', ($this->get('jobs', $a['job_id'] ?? '') ?? [])['project_id'] ?? '') ?? [])['id'] ?? ''), (string)($a['lead_id'] ?? ''));
        foreach ($this->D['installations'] as $a) $put('installations', $a, $a['vendor_id'] ?? null, (string)(($this->get('projects', $a['project_id'] ?? '') ?? [])['id'] ?? ''), (string)($a['lead_id'] ?? ''));
        foreach ($this->D['dispatches'] as $d) if (($d['mode_type'] ?? '') === 'Outsource') $put('dispatches', $d, $d['party'] ?? null, (string)($d['project_id'] ?? ''), (string)($d['lead_id'] ?? ''));
    }

    /* openWork() */
    private function work(array $p): array {
        $s = []; $add = function (string $x) use (&$s): void { if (!in_array($x, $s, true)) $s[] = $x; }; $check = $deliver = false;
        if ($this->sheetPending($p)) $add('Pending Sheet');
        if ($this->needQuote($p)) $add('Pending Quotation');
        if ($this->noDesigner($p)) $add('Assign Designer');
        if ($this->openLines($p)) $add('Pending Job Creation');
        foreach ($this->of('recce', $p) as $r) if ($this->recceOpen($r)) { $add('In Recce'); break; }
        foreach ($this->of('designs', $p) as $d) if ($this->designOpen($d)) { $add('In Design'); break; }
        foreach ($this->jobs($p) as $j) foreach ((array)($j['items'] ?? []) as $it) {
            if (psT($it['cancel'] ?? null)) continue;
            if (($j['status'] ?? '') !== 'Completed') foreach ($this->partsOf($it) as $part) foreach ($this->openSteps($j, $it, $part) as $x) $add('In ' . $x);
            if ($this->qcPending($j, $it)) $check = true; if ($this->deliverable($j, $it) > 1e-6) $deliver = true;
        }
        if ($check) $add('In Quality Check'); if ($deliver) $add('In Delivery'); $ds = $this->by('dispatches', 'project_id', $p['id']);
        foreach ($ds as $d) if (psT($d['installation'] ?? null) && !psT($d['install_cert'] ?? null)) { $add('In Installation'); break; }
        if ($ds && $this->billNow($p)) $add('Pending Billing');
        $left = $this->isDemo($p) ? array_values(array_diff($s, ['Pending Quotation'])) : $s;
        if (!$left && $this->pendJob($p)) $add('Assign Designer');
        elseif (!$left || ($this->onlyCharges($p) && $s === ['Pending Job Creation'])) $add($this->billOpen($p) ? 'Pending Billing' : 'Pending Completion');
        if (isset($this->noWo[$p['id']])) $add('Pending Work Order');
        return $s;
    }
    /* Each project in progress with what is open in it. */
    public function all(): array { $o = []; foreach ($this->D['projects'] as $id => $p) if (($p['status'] ?? '') === 'In Progress') $o[(string)$id] = $this->work($p); return $o; }
    public function names(): array { return array_merge(['Pending Sheet', 'Pending Quotation', 'Assign Designer', 'Pending Job Creation', 'Pending Work Order', 'In Recce', 'In Design'], array_map(fn($x) => 'In ' . $x, $this->stages), ['In Quality Check', 'In Delivery', 'In Installation', 'Pending Billing', 'Pending Completion']); }
}
function psWorks(?array $D = null): array { return (new PsWork($D ?? psLoad()))->all(); }
/* The boxes over Projects In Progress: [[name, number], ...] in the order of the screen, an empty one left out, and the number of all projects. */
function psCounts(?array $D = null): array {
    $w = new PsWork($D ?? psLoad()); $all = $w->all(); $c = []; foreach ($all as $l) foreach ($l as $x) $c[$x] = ($c[$x] ?? 0) + 1;
    $rows = []; foreach ($w->names() as $n) if (!empty($c[$n])) $rows[] = [$n, $c[$n]]; return ['rows' => $rows, 'all' => count($all)];
}

/* ---------- the image ---------- */
const PS_COL = ['Pending Sheet' => ['0369a1', 'd3ecfb'], 'Pending Quotation' => ['a21caf', 'fae0fd'], 'Assign Designer' => ['5b21b6', 'e9e0fd'], 'Pending Job Creation' => ['1d4ed8', 'dbeafe'], 'Pending Work Order' => ['334155', 'dbe2ea'], 'In Recce' => ['9a3412', 'ffdcb8'], 'In Design' => ['7e22ce', 'f0ddff'],
    'In Printing' => ['0e7490', 'cffafe'], 'In Laser' => ['b91c1c', 'fee2e2'], 'In Fabrication' => ['854d0e', 'fde68a'], 'In Cutting' => ['3f6212', 'e3f5b5'], 'In Quality Check' => ['57534e', 'e7e5e4'], 'In Delivery' => ['0f766e', 'b9f3e6'], 'In Installation' => ['be185d', 'fcdcec'], 'Pending Billing' => ['9f1239', 'ffe0e4'], 'Pending Completion' => ['166534', 'd3f5dc']];
function psImage(array $c, DateTime $at): string {
    if (!function_exists('imagettftext') || !function_exists('imagepng')) throw new RuntimeException('The server can\'t draw pictures (PHP extension gd).');
    $W = 1280; $M = 44; $rh = 92; $top = 200; $hh = 84; $n = count($c['rows']); $H = $top + $hh + $n * $rh + 94 + 48; $im = imagecreatetruecolor($W, $H); $font = [__DIR__ . '/fonts/LiberationSans-Regular.ttf', __DIR__ . '/fonts/LiberationSans-Bold.ttf'];
    $col = function (string $h, $i = null) use ($im) { return imagecolorallocate($i ?? $im, hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))); };
    $tw = fn(string $t, float $px, int $b): int => (function ($x) { return $x[2] - $x[0]; })(imagettfbbox($px * 0.75, 0, $font[$b], $t));
    // $ax: 0 left, 1 centre, 2 right; $cy is the middle of the line
    $text = function (string $t, float $x, float $cy, float $px, string $c, int $b = 0, int $ax = 0) use ($im, $font, $tw, $col): void { $w = $tw($t, $px, $b); imagettftext($im, $px * 0.75, 0, (int)round($x - $w * $ax / 2), (int)round($cy + $px * 0.355), $col($c), $font[$b], $t); };
    imagefilledrectangle($im, 0, 0, $W, $H, $col('ffffff')); $logo = @imagecreatefrompng(__DIR__ . '/fonts/logo.png'); $L = $M; $R = $W - $M;
    if ($logo) { $lh = 124; imagecopyresampled($im, $logo, $L, 44, 0, 0, (int)round(imagesx($logo) * $lh / imagesy($logo)), $lh, imagesx($logo), imagesy($logo)); }
    $text('Project Status', $R, 86, 50, '003c5f', 1, 2); $text($at->format('d/m/Y') . '  ·  ' . $at->format('h:i A'), $R, 133, 34, '475569', 0, 2);
    $x1 = $L + 168; $x2 = $R - 240; $y = $top; imagefilledrectangle($im, $L, $y, $R, $y + $hh, $col('003c5f'));
    $text('Sl. No.', ($L + $x1) / 2, $y + $hh / 2, 32, 'ffffff', 1, 1); $text('Stage', $x1 + 30, $y + $hh / 2, 32, 'ffffff', 1); $text('Projects', ($x2 + $R) / 2, $y + $hh / 2, 32, 'ffffff', 1, 1); $y += $hh;
    $line = $col('d5dee7');
    foreach ($c['rows'] as $i => [$name, $num]) {
        if ($i % 2) imagefilledrectangle($im, $L, $y, $R, $y + $rh, $col('f6f9fc')); imagefilledrectangle($im, $L, $y + $rh - 2, $R, $y + $rh - 1, $line); $cy = $y + $rh / 2; [$fg, $bg] = PS_COL[$name] ?? ['3f3f8f', 'dfe0fb'];
        $text((string)($i + 1), ($L + $x1) / 2, $cy, 38, '10233a', 0, 1); $text($name, $x1 + 30, $cy, 38, '10233a');
        $pw = max(100, $tw((string)$num, 40, 1) + 44); $k = 4; $pill = imagecreatetruecolor($pw * $k, 58 * $k); imagefilledrectangle($pill, 0, 0, $pw * $k, 58 * $k, $i % 2 ? $col('f6f9fc', $pill) : $col('ffffff', $pill)); $pc = $col($bg, $pill); $r = 16 * $k; $a = $pw * $k - 1; $b = 58 * $k - 1; // drawn four times as big, so its corners are smooth
        imagefilledrectangle($pill, $r, 0, $a - $r, $b, $pc); imagefilledrectangle($pill, 0, $r, $a, $b - $r, $pc); foreach ([[$r, $r], [$a - $r, $r], [$r, $b - $r], [$a - $r, $b - $r]] as [$px, $py]) imagefilledellipse($pill, $px, $py, 2 * $r, 2 * $r, $pc);
        imagecopyresampled($im, $pill, (int)round(($x2 + $R) / 2 - $pw / 2), (int)round($cy - 29), 0, 0, $pw, 58, $pw * $k, 58 * $k); imagedestroy($pill); $text((string)$num, ($x2 + $R) / 2, $cy, 40, $fg, 1, 1); $y += $rh;
    }
    foreach ([$L, $x1, $x2, $R - 2] as $x) imagefilledrectangle($im, $x, $top + $hh, $x + 1, $y, $line);
    imagefilledrectangle($im, $L, $y, $R, $y + 94, $col('003c5f')); $text('All Projects', $x1 + 30, $y + 47, 42, 'ffffff', 1); $text((string)$c['all'], ($x2 + $R) / 2, $y + 47, 42, 'ffffff', 1, 1);
    ob_start(); imagepng($im, null, 8); $png = (string)ob_get_clean(); imagedestroy($im); return $png;
}
