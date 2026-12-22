<?php
// Runs ON one.com, piped over SSH into `php` in the web root (HTTP is behind one.com's bot wall). Read-only: writes the
// exercise pictures as JSON lines to stdout. Uses the credentials in the live illustrations.php there.
$src = (string) @file_get_contents('illustrations.php');
$c = [];
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $k) {
    if (!preg_match("/define\\('$k',\\s*'((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m)) { fwrite(STDERR, "no $k in illustrations.php\n"); exit(1); }
    $c[$k] = stripcslashes($m[1]);
}
$pdo = new PDO("mysql:host={$c['DB_HOST']};dbname={$c['DB_NAME']};charset=utf8mb4", $c['DB_USER'], $c['DB_PASS'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ids = $pdo->query('SELECT exercise_id FROM exercise_illustrations WHERE frame_number = 1 ORDER BY exercise_id')->fetchAll(PDO::FETCH_COLUMN);
$one = $pdo->prepare('SELECT image_base64, prompt_used FROM exercise_illustrations WHERE exercise_id = ? AND frame_number = 1');
foreach ($ids as $id) {
    $one->execute([$id]);
    $r = $one->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['id' => $id, 'image' => $r['image_base64'], 'prompt' => (string) $r['prompt_used']]), "\n";
}
echo json_encode(['end' => true, 'count' => count($ids)]), "\n";
