<?php
// Shared by all endpoints: CORS, JSON answers, the Gemini key, daily limits and the picture files.
// No database: pictures are files in FILES_DIR (a Google Cloud Storage bucket mounted into Cloud Run).

const PICTURE_SIZE = 800;

function files_dir(): string { return rtrim(getenv('FILES_DIR') ?: '/data', '/'); }

function start(string $methods): void {
    header('Access-Control-Allow-Origin: *');
    header("Access-Control-Allow-Methods: $methods, OPTIONS");
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
    if ($_SERVER['REQUEST_METHOD'] !== $methods) answer(['error' => 'Method not allowed'], 405);
}

function answer(array $body, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
}

function gemini_key(): string {
    $key = trim((string) getenv('GEMINI_API_KEY'));
    if ($key === '') answer(['error' => 'Gemini API key not configured'], 500);
    return $key;
}

/**
 * Anyone can call the AI endpoints, so they have a daily ceiling: in total (kept in the bucket) and per caller.
 * Callers are counted under a hash that changes every day, in this container's memory disk only: no IP is stored.
 */
function limit(string $name, int $perDay, int $perCaller): void {
    $day    = gmdate('Ymd');
    $caller = sys_get_temp_dir() . "/limit-$name-" . hash('sha256', $day . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $dir    = files_dir() . '/limits';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $total  = "$dir/$name-$day.txt";

    $mine = (int) @file_get_contents($caller);
    $all  = (int) @file_get_contents($total);
    if ($mine >= $perCaller || $all >= $perDay) answer(['error' => 'Daily limit reached, try again tomorrow'], 429);
    file_put_contents($caller, $mine + 1);
    // If the count can't be kept, don't run up a bill without one.
    if (file_put_contents($total, $all + 1) === false) answer(['error' => 'Not available right now'], 503);
}

function valid_id(string $id): bool { return (bool) preg_match('/^[a-z0-9\-]{1,80}$/', $id); }
function picture_path(string $id): string { return files_dir() . "/pictures/$id.jpg"; }

/** Stores a picture as a small JPEG on white, with its prompt next to it. */
function save_picture(string $id, string $bytes, string $prompt): bool {
    $img = @imagecreatefromstring($bytes);
    if (!$img) return false;
    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, PICTURE_SIZE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start();
    imagejpeg($out, null, 86);
    $jpg = ob_get_clean();
    $dir = files_dir() . '/pictures';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return file_put_contents("$dir/$id.txt", $prompt) !== false && file_put_contents(picture_path($id), $jpg) !== false;
}
