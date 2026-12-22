<?php
// GET ?exercise_id=squats → the picture (JPEG)
require __DIR__ . '/lib.php';
start('GET');

$id = trim((string) ($_GET['exercise_id'] ?? ''));
if (!valid_id($id)) answer(['error' => 'exercise_id required'], 400);
$file = picture_path($id);
if (!is_file($file)) answer(['error' => 'Not found'], 404);

$etag = '"' . md5($id . filemtime($file) . filesize($file)) . '"';
header('Cache-Control: public, max-age=604800');
header('ETag: ' . $etag);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($file));
readfile($file);
