<?php
// php tools/import-pictures.php dump.jsonl → pictures/ in FILES_DIR, made small by the same code the service uses.
require __DIR__ . '/../php/lib.php';
$n = 0; $end = null;
foreach (new SplFileObject($argv[1]) as $line) {
    $r = json_decode((string) $line, true);
    if (!is_array($r)) continue;
    if (!empty($r['end'])) { $end = $r['count']; continue; }
    if (!valid_id($r['id']) || !save_picture($r['id'], (string) base64_decode($r['image']), $r['prompt'])) {
        fwrite(STDERR, "could not convert {$r['id']}\n"); exit(1);
    }
    $n++;
}
if ($end === null || $end !== $n) { fwrite(STDERR, "incomplete: $n of " . var_export($end, true) . "\n"); exit(1); }
echo "$n pictures\n";
