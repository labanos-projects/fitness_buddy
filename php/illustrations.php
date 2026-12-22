<?php
// GET                     → exercises that have a picture: [{ exercise_id, frame_count, last_updated }]
// GET ?exercise_id=squats → { exercise_id, prompt_used, frames: [{ exercise_id, frame_number, mime_type, updated_at }] }
require __DIR__ . '/lib.php';
start('GET');

$updated = fn(string $f) => gmdate('Y-m-d\TH:i:s\Z', filemtime($f));
$id = trim((string) ($_GET['exercise_id'] ?? ''));
if ($id !== '') {
    if (!valid_id($id)) answer(['error' => 'Invalid exercise_id'], 400);
    $file = picture_path($id);
    $has  = is_file($file);
    answer([
        'exercise_id' => $id,
        'prompt_used' => $has ? (string) @file_get_contents(files_dir() . "/pictures/$id.txt") : '',
        'frames'      => $has ? [['exercise_id' => $id, 'frame_number' => 1, 'mime_type' => 'image/jpeg', 'updated_at' => $updated($file)]] : [],
    ]);
}
$list = [];
foreach (glob(files_dir() . '/pictures/*.jpg') ?: [] as $f) {
    $list[] = ['exercise_id' => basename($f, '.jpg'), 'frame_count' => 1, 'last_updated' => $updated($f)];
}
answer($list);
