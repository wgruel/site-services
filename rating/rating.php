<?php
/**
 * Ratings and comments for the visualisation experiments of the Knowledge Map.
 *
 * GET  rating.php           → 200 {"version":1,"approval":false,"entries":{"visual/netz":{"n":3,"mean":4.33,"distribution":{…},"comments":[…]}}}
 * POST rating.php (JSON)    → {"key":"visual/netz","id":"<random browser id>","stars":1-5,
 *                              "comment":"…","name":"…","role":"Lehrende|Lernende|Andere","website":""}
 *                           ← 200 {"ok":true,"approval":false,"entry":{…}}  or 4xx {"error":"…"}
 *
 * - One rating per browser id and visualisation; a new rating replaces the old one.
 *   The browser id is stored only as a hash and never returned.
 * - Comments are stored as plain text and shown as text in the browser (no HTML).
 * - No e-mail addresses; IP addresses only hashed for rate limiting and dropped after 24 hours.
 * - User-facing messages stay in German because the site is German.
 */
declare(strict_types=1);

require __DIR__ . '/_common.php';
date_default_timezone_set('Europe/Berlin');

const MAX_BODY = 8000;

function respond(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean_text(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    return mb_substr(trim($t), 0, $max);
}

$cfg = rt_config();
$origin = rtrim((string)($_SERVER['HTTP_ORIGIN'] ?? ''), '/');
$allowed = array_map(fn($o) => rtrim((string)$o, '/'), (array)($cfg['origins'] ?? []));
header('Vary: Origin');
if ($cfg && $origin !== '' && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (!$cfg) {
    respond(503, ['error' => 'Nicht eingerichtet.']);
}
$approval = !empty($cfg['approval_required']);

if ($method === 'GET' || $method === 'HEAD') {
    $data = rt_read_json(rt_file($cfg, 'ratings.json')) ?? [];
    header('Cache-Control: no-cache');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['version' => 1, 'approval' => $approval, 'entries' => (object)rt_public($data, $approval)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($method !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    respond(405, ['error' => 'Nur GET oder POST.']);
}
if ($origin === '' || !in_array($origin, $allowed, true)) {
    respond(403, ['error' => 'Diese Seite darf nicht bewerten.']);
}

// ---------- Input ----------
$raw = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($raw === false || strlen($raw) > MAX_BODY) {
    respond(413, ['error' => 'Zu lang.']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    respond(400, ['error' => 'Ungültige Anfrage.']);
}
$str = fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
$key = $str('key');
$browserId = $str('id');
if (!preg_match(RT_KEY_PATTERN, $key)) {
    respond(400, ['error' => 'Unbekannte Visualisierung.']);
}
if (!preg_match('~^[A-Za-z0-9-]{16,64}$~', $browserId)) {
    respond(400, ['error' => 'Ungültige Kennung.']);
}
if (trim($str('website')) !== '') {         // honeypot: bots get a fake confirmation
    respond(200, ['ok' => true]);
}
$stars = $in['stars'] ?? null;
$stars = is_int($stars) && $stars >= 1 && $stars <= 5 ? $stars : null;
$comment = clean_text($str('comment'), 1500);
$name = clean_text(preg_replace('/\s+/u', ' ', $str('name')) ?? '', 60);
$role = in_array($str('role'), ['Lehrende', 'Lernende', 'Andere'], true) ? $str('role') : '';
if ($stars === null && mb_strlen($comment) < 3) {
    respond(400, ['error' => 'Bitte Sterne vergeben oder einen Kommentar schreiben.']);
}

// ---------- Rate limit ----------
$salt = (string)($cfg['salt'] ?? '');
$sender = substr(hash('sha256', $salt . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 24);
$now = time();
$limitFile = rt_file($cfg, 'rate-limit.json');
$hits = array_filter(rt_read_json($limitFile) ?? [], fn($e) => is_array($e) && ($e[1] ?? 0) > $now - 86400);
$lastHour = count(array_filter($hits, fn($e) => $e[0] === $sender && $e[1] > $now - 3600));
if ($lastHour >= (int)($cfg['max_per_hour'] ?? 30) || count($hits) >= (int)($cfg['max_per_day'] ?? 1000)) {
    respond(429, ['error' => 'Gerade zu viele Rückmeldungen. Bitte später noch einmal versuchen.']);
}
$hits[] = [$sender, $now];
rt_write_json($limitFile, array_values($hits));

// ---------- Store ----------
$idHash = substr(hash('sha256', $salt . 'k' . $browserId), 0, 32);
$ok = rt_update($cfg, function (array &$data) use ($key, $idHash, $stars, $comment, $name, $role, $approval) {
    $e = $data['entries'][$key] ?? ['stars' => [], 'comments' => []];
    if ($stars !== null) {
        $e['stars'][$idHash] = $stars;          // one rating per browser, a new one replaces the old one
    }
    if (mb_strlen($comment) >= 3) {
        $e['comments'][] = ['id' => bin2hex(random_bytes(6)), 'text' => $comment, 'name' => $name, 'role' => $role,
            'time' => date('c'), 'from' => $idHash, 'approved' => !$approval, 'hidden' => false];
    }
    $data['entries'][$key] = $e;
    $data['modified'] = date('c');
    return true;
});
if ($ok === null) {
    respond(500, ['error' => 'Speichern fehlgeschlagen.']);
}
$data = rt_read_json(rt_file($cfg, 'ratings.json')) ?? [];
$pub = rt_public($data, $approval);
respond(200, ['ok' => true, 'approval' => $approval, 'entry' => $pub[$key] ?? null]);
