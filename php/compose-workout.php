<?php
// ─── AI Workout Composer ─────────────────────────────────────────────────────
// POST { prompt, mode? } → returns a structured workout JSON (may include newExercises)
// mode "timed" (default): exercises + workDuration/restDuration.
// mode "sets": also items [{ id, sets, reps, unit: "reps"|"sec" }] with restDuration between sets.
// The prompt is passed on to Gemini and never stored or logged here.
require __DIR__ . '/lib.php';
set_time_limit(110);
start('POST');
header('Content-Type: application/json');

// ─── Parse request ───────────────────────────────────────────────────────────
$data = json_decode(file_get_contents('php://input'), true);
$userPrompt = mb_substr(trim((string)($data['prompt'] ?? '')), 0, 500);
$setsMode   = ($data['mode'] ?? '') === 'sets';

if (empty($userPrompt)) {
    http_response_code(400); echo json_encode(['error' => 'prompt is required']); exit;
}
limit('compose', 150, 30);
$apiKey = gemini_key();

// ─── Discover best available text model ─────────────────────────────────────
function pick_text_model($apiKey) {
    $url = "https://generativelanguage.googleapis.com/v1beta/models?key={$apiKey}&pageSize=100";
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    $candidates = [];
    foreach (json_decode($resp, true)['models'] ?? [] as $m) {
        $id = preg_replace('/^models\//', '', $m['name'] ?? '');
        if (!in_array('generateContent', $m['supportedGenerationMethods'] ?? [])) continue;
        // Skip specialised / non-text models
        foreach (['image','thinking','tts','computer','research','robotics','nano','banana'] as $skip) {
            if (stripos($id, $skip) !== false) continue 2;
        }
        $candidates[] = $id;
    }
    if (empty($candidates)) return [null, []];

    usort($candidates, function($a, $b) {
        $score = function($id) {
            preg_match('/gemini-(\d+)/', $id, $m);
            $major   = isset($m[1]) ? (int)$m[1] : 0;
            $flash   = stripos($id, 'flash')   !== false ?  2 : 0;
            $preview = (stripos($id, 'preview') !== false ||
                        stripos($id, 'exp')     !== false) ? -20 : 0;
            $lite    = stripos($id, 'lite')    !== false ? -1 : 0;
            return $major * 10 + $flash + $preview + $lite;
        };
        return $score($b) - $score($a);
    });

    return [$candidates[0], $candidates];
}

[$model, $allCandidates] = pick_text_model($apiKey);
if (!$model) {
    http_response_code(500);
    echo json_encode(['error' => 'No suitable text generation model found on this API key']);
    exit;
}

// ─── Built-in exercise library ───────────────────────────────────────────────
$builtInExercises = [
    ['id' => 'jumping-jacks',       'name' => 'Jumping Jacks',          'category' => 'cardio',   'muscles' => 'full-body'],
    ['id' => 'wall-sit',            'name' => 'Wall Sit',               'category' => 'strength', 'muscles' => 'quads, glutes'],
    ['id' => 'push-ups',            'name' => 'Push-Ups',               'category' => 'strength', 'muscles' => 'chest, triceps, shoulders'],
    ['id' => 'crunches',            'name' => 'Abdominal Crunches',     'category' => 'strength', 'muscles' => 'abs'],
    ['id' => 'step-ups',            'name' => 'Step-Ups',               'category' => 'strength', 'muscles' => 'quads, glutes'],
    ['id' => 'squats',              'name' => 'Squats',                 'category' => 'strength', 'muscles' => 'quads, glutes, hamstrings'],
    ['id' => 'tricep-dips',         'name' => 'Tricep Dips',            'category' => 'strength', 'muscles' => 'triceps, shoulders'],
    ['id' => 'plank',               'name' => 'Plank',                  'category' => 'strength', 'muscles' => 'core, shoulders'],
    ['id' => 'high-knees',          'name' => 'High Knees',             'category' => 'cardio',   'muscles' => 'full-body'],
    ['id' => 'lunges',              'name' => 'Lunges',                 'category' => 'strength', 'muscles' => 'quads, glutes, hamstrings'],
    ['id' => 'push-up-rotation',    'name' => 'Push-Up with Rotation',  'category' => 'strength', 'muscles' => 'chest, core, shoulders'],
    ['id' => 'side-plank',          'name' => 'Side Plank',             'category' => 'strength', 'muscles' => 'obliques, core'],
    ['id' => 'cat-cow',             'name' => 'Cat-Cow Flow',           'category' => 'yoga',     'muscles' => 'spine, core'],
    ['id' => 'downward-dog',        'name' => 'Downward Dog',           'category' => 'yoga',     'muscles' => 'hamstrings, shoulders, back'],
    ['id' => 'warrior-ii',          'name' => 'Warrior II',             'category' => 'yoga',     'muscles' => 'legs, hips, shoulders'],
    ['id' => 'childs-pose',         'name' => "Child's Pose",          'category' => 'yoga',     'muscles' => 'back, hips'],
    ['id' => 'seated-forward-fold', 'name' => 'Seated Forward Fold',    'category' => 'yoga',     'muscles' => 'hamstrings, back'],
    ['id' => 'bridge-pose', 'name' => 'Bridge Pose', 'category' => 'yoga', 'muscles' => 'glutes, back'],
    ['id' => 'low-lunge-twist', 'name' => 'Low Lunge Twist', 'category' => 'yoga', 'muscles' => 'hips, spine'],
    ['id' => 'triangle-pose', 'name' => 'Triangle Pose', 'category' => 'yoga', 'muscles' => 'hamstrings, obliques'],
    ['id' => 'seated-spinal-twist', 'name' => 'Seated Spinal Twist', 'category' => 'yoga', 'muscles' => 'spine, hips'],
    ['id' => 'supine-spinal-twist', 'name' => 'Lying Spinal Twist', 'category' => 'yoga', 'muscles' => 'spine, back'],
    ['id' => 'thread-the-needle', 'name' => 'Thread the Needle', 'category' => 'yoga', 'muscles' => 'shoulders, back'],
    ['id' => 'happy-baby-pose', 'name' => 'Happy Baby Pose', 'category' => 'yoga', 'muscles' => 'hips, back'],
    ['id' => 'eagle-arms', 'name' => 'Eagle Arms', 'category' => 'yoga', 'muscles' => 'shoulders, back'],
    ['id' => 'neck-rolls', 'name' => 'Neck Rolls', 'category' => 'yoga', 'muscles' => 'neck'],
    ['id' => 'shoulder-shrugs', 'name' => 'Shoulder Shrugs', 'category' => 'yoga', 'muscles' => 'shoulders, neck'],
    ['id' => 'savasana', 'name' => 'Savasana', 'category' => 'yoga', 'muscles' => 'full-body'],
];

$builtInIds = array_column($builtInExercises, 'id');


$exerciseLines = implode("\n", array_map(
    fn($e) => "- {$e['id']} ({$e['category']}): {$e['name']}, targets {$e['muscles']}",
    $builtInExercises
));

$shape = '{"name":"...","description":"...","category":"hiit|yoga|strength|cardio|core","workDuration":30,"restDuration":10,"exercises":["id1","id2"],"newExercises":[{"id":"new-ex","name":"New Exercise","description":"How to do it.","category":"strength","muscles":["core","abs"]}]}';
$modeRules = '- Include 4-16 exercises total (repetition is fine)
- workDuration and restDuration are in seconds
- Yoga: work 30-60s, rest 10-15s
- HIIT: work 20-40s, rest 5-15s
- Strength: work 30-45s, rest 15-20s';
if ($setsMode) {
    $shape = '{"name":"...","description":"...","category":"hiit|yoga|strength|cardio|core","restDuration":60,"items":[{"id":"id1","sets":3,"reps":10,"unit":"reps"},{"id":"plank","sets":3,"reps":30,"unit":"sec"}],"newExercises":[{"id":"new-ex","name":"New Exercise","description":"How to do it.","category":"strength","muscles":["core","abs"]}]}';
    $modeRules = '- This is a sets-and-repetitions workout: the user finishes a set, rests, then does the next one
- Include 3-8 different exercises in "items", each exercise once
- For each item give sets (1-6) and reps (1-30) with unit "reps"
- For holds such as planks and wall sits use unit "sec" and put the seconds (10-90) in reps
- If the user names sets or reps (e.g. 3 x 10), use exactly those
- restDuration is the rest between sets in seconds, usually 45-90';
}

$fullPrompt = <<<PROMPT
You are a fitness program designer. Create a workout routine based on this request: "{$userPrompt}"

Known exercises (prefer these, use their exact IDs):
{$exerciseLines}

Rules:
- Prefer exercises from the known list above
- You MAY invent NEW exercises if the request calls for movements not covered above
- For each NEW exercise, add an entry to "newExercises" with:
    - id: kebab-case, unique, not matching any known ID above
    - name: display name (max 50 chars)
    - description: 1-2 sentences on how to perform it
    - category: one of "cardio", "strength", or "yoga"
    - muscles: JSON array of target muscle group strings
{$modeRules}
- Match the requested duration as closely as possible
- If all exercises are from the known list, set "newExercises" to []

Respond with ONLY valid JSON and nothing else:
{$shape}
PROMPT;

// ─── Call Gemini API ─────────────────────────────────────────────────────────
$payload = [
    'contents' => [['parts' => [['text' => $fullPrompt]]]],
    'generationConfig' => [
        'temperature'     => 0.7,
        'maxOutputTokens' => 8192,
        // Disable thinking tokens so the full budget goes to JSON output.
        // Ignored by non-thinking models, safe to send unconditionally.
        'thinkingConfig'  => ['thinkingBudget' => 0],
    ],
];

// The model list can include models this key can't use any more (404), or that are busy (429/503).
// So go down the list until one answers, within the time we have.
$startedAt = time();
$response  = '';
$httpCode  = 0;
$curlErr   = '';
// Google's own "latest" name first, when it's there: it moves along when models are retired.
if (in_array('gemini-flash-latest', $allCandidates, true)) {
    $allCandidates = array_values(array_unique(array_merge(['gemini-flash-latest'], $allCandidates)));
}
$attempts = [];
foreach (array_slice($allCandidates, 0, 6) as $c) {
    $attempts[] = [$c, $payload];
}
// Some models refuse the thinking setting (400): last, try the first ones again without it.
$plain = $payload;
unset($plain['generationConfig']['thinkingConfig']);
foreach (array_slice($allCandidates, 0, 3) as $c) {
    $attempts[] = [$c, $plain];
}
foreach ($attempts as [$candidateModel, $body]) {
    $timeLeft = 85 - (time() - $startedAt);
    if ($timeLeft < 10) break;
    $model = $candidateModel;
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,  // fail fast if server unreachable
        CURLOPT_TIMEOUT        => min(60, $timeLeft),
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);
    if (!$curlErr && $httpCode === 200) break;
}

if ($curlErr) {
    http_response_code(502); echo json_encode(['error' => 'cURL error: ' . $curlErr]); exit;
}
if ($httpCode !== 200) {
    http_response_code(502);
    echo json_encode(['error' => 'Gemini HTTP ' . $httpCode, 'model' => $model, 'detail' => json_decode($response, true)]);
    exit;
}

// ─── Extract JSON ──────────────────────────────────────────────────────────────
$result    = json_decode($response, true);
$candidate = $result['candidates'][0] ?? null;
$text      = $candidate['content']['parts'][0]['text'] ?? '';

if (empty($text)) {
    http_response_code(500);
    echo json_encode([
        'error'         => 'Empty text from Gemini',
        'model'         => $model,
        'finish_reason' => $candidate['finishReason'] ?? null,
        'gemini_raw'    => $result,
    ]);
    exit;
}

$start = strpos($text, '{');
$end   = strrpos($text, '}');

if ($start === false || $end === false || $end <= $start) {
    http_response_code(500);
    echo json_encode(['error' => 'No JSON object in AI response', 'model' => $model, 'raw' => $text]);
    exit;
}

$json    = substr($text, $start, $end - $start + 1);
$workout = json_decode($json, true);
if ($setsMode && is_array($workout['items'] ?? null)) {
    $workout['exercises'] = array_map(fn($it) => $it['id'] ?? '', $workout['items']);
}

if (!$workout || !isset($workout['exercises']) || !is_array($workout['exercises'])) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not parse workout JSON', 'model' => $model, 'raw' => $json]);
    exit;
}

// ─── Validate & sanitise new exercises ───────────────────────────────────────
$sanitisedNew = [];
$newExIds     = [];

foreach ($workout['newExercises'] ?? [] as $ne) {
    // Sanitise ID: lowercase kebab-case only
    $neId = preg_replace('/[^a-z0-9\-]/', '-', strtolower(trim($ne['id'] ?? '')));
    $neId = preg_replace('/-+/', '-', trim($neId, '-'));

    if (!$neId) continue;
    if (in_array($neId, $builtInIds, true)) continue;   // don't shadow built-ins
    if (in_array($neId, $newExIds,   true)) continue;   // no duplicates

    $validCategories = ['cardio', 'strength', 'yoga'];
    $cat = in_array($ne['category'] ?? '', $validCategories, true) ? $ne['category'] : 'strength';

    $muscles = [];
    foreach ((array)($ne['muscles'] ?? []) as $m) {
        $muscles[] = substr(strip_tags((string)$m), 0, 40);
    }

    $sanitisedNew[] = [
        'id'          => $neId,
        'name'        => substr(strip_tags(trim($ne['name']        ?? $neId)), 0, 80),
        'description' => substr(strip_tags(trim($ne['description'] ?? '')),    0, 400),
        'category'    => $cat,
        'muscles'     => array_slice($muscles, 0, 8),
    ];
    $newExIds[] = $neId;
}

// ─── Validate exercise list (built-ins + newly invented) ────────────────────
$allValidIds = array_merge($builtInIds, $newExIds);
$workout['exercises'] = array_values(
    array_filter($workout['exercises'], fn($id) => in_array($id, $allValidIds, true))
);

if (empty($workout['exercises'])) {
    http_response_code(500);
    echo json_encode(['error' => 'No valid exercise IDs in AI response', 'model' => $model, 'raw' => $json]);
    exit;
}

if ($setsMode) {
    $items = [];
    foreach ($workout['items'] ?? [] as $it) {
        if (!in_array($it['id'] ?? '', $allValidIds, true)) continue;
        $sec     = ($it['unit'] ?? 'reps') === 'sec';
        $items[] = [
            'id'   => $it['id'],
            'sets' => max(1, min(10, intval($it['sets'] ?? 3))),
            'reps' => max($sec ? 5 : 1, min($sec ? 300 : 100, intval($it['reps'] ?? ($sec ? 30 : 10)))),
            'unit' => $sec ? 'sec' : 'reps',
        ];
    }
    $workout['items'] = $items;
    $workout['mode']  = 'sets';
} else {
    unset($workout['items']);
    $workout['mode'] = 'timed';
}

$workout['workDuration'] = max(10, min(120, intval($workout['workDuration'] ?? 30)));
$workout['restDuration'] = max(5,  min($setsMode ? 180 : 60, intval($workout['restDuration'] ?? ($setsMode ? 60 : 10))));
$workout['newExercises'] = $sanitisedNew;
$workout['_model']       = $model;

echo json_encode($workout);
