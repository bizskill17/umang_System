<?php
/* One time only: makes the Part Names master ready to be the one item list (owner, 25/12/2026).
   1. Corrects the spelling of the words below. If the right name is there already, the wrong one is made Inactive. Nothing is deleted.
   2. Adds the charges of the Items master, and the items used in saved quotations, if that name is not in Part Names yet. They keep their id, so the quotation stays linked.
   The Items master itself is not changed. */
const PART_SPELLING = [
    'acrlic'=>'acrylic', 'adhevsive'=>'adhesive', 'adhisive'=>'adhesive', 'alluminium'=>'aluminium', 'alumimium'=>'aluminium', 'aluminum'=>'aluminium',
    'alumminium'=>'aluminium', 'alumunium'=>'aluminium', 'angel'=>'angle', 'angile'=>'angle', 'angl'=>'angle', 'arcylic'=>'acrylic', 'backloit'=>'backlit',
    'baklit'=>'backlit', 'ballon'=>'balloon', 'baloon'=>'balloon', 'bithside'=>'bothside', 'blacklist'=>'backlit', 'blacklit'=>'backlit', 'bloclkout'=>'blockout',
    'bothisde'=>'bothside', 'brint'=>'print', 'brocher'=>'brochure', 'calender'=>'calendar', 'carylic'=>'acrylic', 'celo'=>'cello', 'chanel'=>'channel',
    'channnel'=>'channel', 'chsnnel'=>'channel', 'clading'=>'cladding', 'claer'=>'clear', 'clame'=>'clamp', 'clippon'=>'clipon', 'clouth'=>'cloth',
    'coneection'=>'connection', 'cotted'=>'coated', 'cuter'=>'cutter', 'danglar'=>'dangler', 'edgelet'=>'edgelit', 'eith'=>'with', 'envelop'=>'envelope',
    'eyelid'=>'eyelet', 'eyelit'=>'eyelet', 'eyelite'=>'eyelet', 'fas'=>'fast', 'fflex'=>'flex', 'forletter'=>'for letter', 'fram'=>'frame', 'frodted'=>'frosted',
    'gazeebo'=>'gazebo', 'gazibo'=>'gazebo', 'gloos'=>'gloss', 'glosy'=>'glossy', 'goldwn'=>'golden', 'grean'=>'green', 'gril'=>'grill', 'gsmm'=>'gsm',
    'hallogen'=>'halogen', 'hanghing'=>'hanging', 'indrustrial'=>'industrial', 'installaed'=>'installed', 'lamanation'=>'lamination', 'lanyerd'=>'lanyard',
    'laryard'=>'lanyard', 'lazer'=>'laser', 'leaftlet'=>'leaflet', 'lesar'=>'laser', 'leter'=>'letter', 'letterb'=>'letter', 'ligth'=>'light', 'lolipop'=>'lollipop',
    'matalic'=>'metallic', 'mate'=>'matt', 'matellic'=>'metallic', 'metalic'=>'metallic', 'mirroe'=>'mirror', 'momento'=>'memento', 'nonlituv'=>'nonlit uv',
    'pati'=>'patti', 'photer'=>'plotter', 'piller'=>'pillar', 'plateform'=>'platform', 'playcard'=>'placard', 'poll'=>'pole', 'prunt'=>'print', 'raisng'=>'raising',
    'rasin'=>'raising', 'redium'=>'radium', 'repellant'=>'repellent', 'rol'=>'roll', 'rolup'=>'rollup', 'scafhoalding'=>'scaffolding', 'seafty'=>'safety',
    'sidec'=>'side', 'siripole'=>'siri pole', 'solduring'=>'soldering', 'sovenir'=>'souvenir', 'sponsers'=>'sponsors', 'squre'=>'square', 'stancil'=>'stencil',
    'stell'=>'steel', 'stricker'=>'sticker', 'stucture'=>'structure', 'studd'=>'stud', 'suboard'=>'sunboard', 'sunbaord'=>'sunboard', 'totum'=>'totem',
    'traingle'=>'triangle', 'triplate'=>'triplicate', 'uvprint'=>'uv print', 'vinayl'=>'vinyl', 'vinly'=>'vinyl', 'viny'=>'vinyl', 'vinylwith'=>'vinyl with',
    'whit'=>'white', 'withn'=>'with', 'wiyh'=>'with', 'wodden'=>'wooden', 'woobler'=>'wobbler', 'wraping'=>'wrapping', 'wth'=>'with', 'wtt'=>'watt', 'yeloow'=>'yellow',
];
function partSpell(string $n): string {
    return preg_replace_callback('/[A-Za-z]+/', function ($m) { $w = $m[0]; $g = PART_SPELLING[strtolower($w)] ?? null; return $g === null ? $w : ($w === strtoupper($w) ? strtoupper($g) : (ctype_upper($w[0]) ? ucfirst($g) : $g)); }, $n);
}
function partNamesOnce(): void {
    $path = 'masters/part-names/rows'; $key = fn($n) => strtolower(preg_replace('/\s+/', ' ', trim((string)$n))); $t = gmdate('Y-m-d\TH:i:s\Z');
    $all = fn($p) => array_column(array_map(fn($r) => [$r['id'], json_decode($r['body'], true) ?: []], query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id', [$p])->fetchAll(PDO::FETCH_ASSOC)), 1, 0);
    $have = $wrong = [];
    foreach ($all($path) as $id => $b) { $n = (string)($b['name'] ?? ''); if (partSpell($n) === $n) $have[$key($n)] = 1; else $wrong[$id] = $b; }
    foreach ($wrong as $id => $b) {
        $n = partSpell((string)$b['name']); $b['updatedAt'] = $t;
        if (isset($have[$key($n)])) $b['status'] = 'Inactive'; else { $b['name'] = $n; $have[$key($n)] = 1; }
        query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $path, (string)$id]);
    }
    $used = []; foreach ($all('quotations') as $q) foreach ((array)($q['items'] ?? []) as $it) if (!empty($it['item_id'])) $used[(string)$it['item_id']] = 1;
    foreach ($all('masters/items/rows') as $id => $b) {
        $ch = ($b['category'] ?? '') === 'Charge'; $k = $key($b['name'] ?? ''); if ($k === '') continue; if ($ch) $k = 'charge: ' . $k; // a charge may have the name of an item
        if ((!$ch && !isset($used[(string)$id])) || isset($have[$k]) || document($path, (string)$id)) continue;
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', [$path, (string)$id, json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]); $have[$k] = 1;
    }
}
