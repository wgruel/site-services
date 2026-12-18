<?php
/**
 * Feedback relay: receives feedback from the feedback button and turns it into a GitHub issue.
 *
 * - One script for several sites (e.g. Knowledge Map and it2). Which site maps to which repository
 *   is defined in the config file (see config.example.php).
 * - The script only calls "create issue" (POST /repos/{repo}/issues). It cannot read, edit, comment on,
 *   close or delete issues.
 * - Title, label and layout of the issue are fixed by the script; senders cannot choose a label or another
 *   repository. HTML comments and @-mentions in the text are defused so that feedback is never detected
 *   as a story, node or course and never notifies anyone.
 * - The e-mail address never goes into the issue, only into a file on the server.
 * - The GitHub token is stored only in the protected config file.
 * - User-facing messages stay in German because the sites are German.
 *
 * Request:  POST, Content-Type: application/json
 *           {"target":"knowledge-map","context":"…","url":"…","email":"…","improvement":"…","suggestion":"…","website":""}
 *           The German field names of older clients (ziel, kontext, verbesserung, vorschlag) are still accepted.
 * Response: 200 {"number": 123}   or   4xx/5xx {"error": "…"}
 *           Both also carry the old keys "nummer" and "fehler" for older clients.
 */
declare(strict_types=1);

// PHP 7.4 compatibility (str_starts_with exists only from PHP 8.0 on)
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

const MAX_BODY = 20000;

function respond(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    // Legacy keys for older clients
    if (array_key_exists('number', $data)) {
        $data['nummer'] = $data['number'];
    }
    if (isset($data['error'])) {
        $data['fehler'] = $data['error'];
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Defuse text so that it shows up in the issue as plain text only. */
function defuse(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    $t = mb_substr(trim($t), 0, $max);
    $t = str_replace('<', '&lt;', $t);                      // no HTML comments or tags (story markers)
    $t = preg_replace('/@(?=[A-Za-z0-9_-])/u', "@\u{200B}", $t) ?? '';  // no mentions
    return $t;
}

function single_line(string $t, int $max): string
{
    return defuse(preg_replace('/\s+/u', ' ', $t) ?? '', $max);
}

// ---------- Config ----------
// Path to the config file: change it here or set the environment variable FEEDBACK_CONFIG.
// Default: protected folder two levels up, e.g. <web>/teaching-tools/shared/feedback/ → <web>/teaching-tools/config/feedback-config.php.
// If the file is inside the web root, its folder (or a folder above it) must contain an .htaccess with "Require all denied";
// otherwise the script refuses to run. A folder outside the web root works as well.
const CONFIG_PATH = __DIR__ . '/../../config/feedback-config.php';

/** true if $path could be fetched by a browser: inside the web root and not blocked by an .htaccess. */
function is_public(string $path): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $real = realpath($path);
    if (!$root || !$real || !str_starts_with($real . '/', rtrim($root, '/') . '/')) {
        return false;
    }
    // Walk up to the web root looking for an .htaccess that denies all requests
    for ($dir = is_dir($real) ? $real : dirname($real); strlen($dir) >= strlen($root); $dir = dirname($dir)) {
        $ht = @file_get_contents($dir . '/.htaccess');
        if ($ht !== false && preg_match('/^\s*(Require\s+all\s+denied|Deny\s+from\s+all)\b/mi', $ht)) {
            return false;
        }
        if ($dir === dirname($dir)) {
            break;
        }
    }
    return true;
}

$configPath = getenv('FEEDBACK_CONFIG') ?: CONFIG_PATH;
if (!is_readable($configPath)) {
    respond(500, ['error' => 'Relay ist nicht eingerichtet.']);
}
if (is_public($configPath)) {
    error_log('feedback-relay: config file is publicly reachable: ' . $configPath);
    respond(500, ['error' => 'Relay ist unsicher eingerichtet.']);
}
$cfg = require $configPath;
// Config keys: English names first, the old German names still work
$opt = fn(string $en, string $de, $default = null) => $cfg[$en] ?? $cfg[$de] ?? $default;
$targets = (array)$opt('targets', 'ziele', []);
$label = (string)($cfg['label'] ?? 'feedback');
$dataDir = rtrim((string)$opt('data_dir', 'datenordner', dirname($configPath) . '/feedback-data'), '/');

// ---------- CORS ----------
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = [];
foreach ($targets as $t) {
    foreach ($t['origins'] ?? [] as $o) {
        $allowed[] = rtrim($o, '/');
    }
}
if ($origin !== '' && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, ['error' => 'Nur POST.']);
}
if ($origin === '' || !in_array($origin, $allowed, true)) {
    respond(403, ['error' => 'Diese Seite darf kein Feedback senden.']);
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
// Field by English name, falling back to the German name of older clients
$str = function (string $en, string $de = '') use ($in): string {
    foreach ([$en, $de] as $k) {
        if ($k !== '' && is_string($in[$k] ?? null)) {
            return $in[$k];
        }
    }
    return '';
};

// Target: given explicitly or derived from the origin; the origin must match the target
$originsOf = fn(array $t): array => array_map(fn($o) => rtrim($o, '/'), $t['origins'] ?? []);
$targetName = $str('target', 'ziel');
if ($targetName === '') {
    foreach ($targets as $name => $t) {
        if (in_array($origin, $originsOf($t), true)) {
            $targetName = (string)$name;
            break;
        }
    }
}
$target = $targets[$targetName] ?? null;
if (!$target || !in_array($origin, $originsOf($target), true)) {
    respond(403, ['error' => 'Unbekanntes Ziel.']);
}

// Honeypot: bots fill the hidden field and get a fake confirmation
if (trim($str('website')) !== '') {
    respond(200, ['number' => null]);
}

$improvement = trim($str('improvement', 'verbesserung'));
$suggestion = trim($str('suggestion', 'vorschlag'));
$context = trim($str('context', 'kontext'));
$url = trim($str('url'));
$email = trim($str('email'));
if (mb_strlen($improvement) < 5 || mb_strlen($improvement) > 2000 || mb_strlen($suggestion) > 2000) {
    respond(400, ['error' => 'Bitte beschreiben Sie kurz, was verbessert werden könnte (höchstens 2000 Zeichen).']);
}
if ($email !== '' && (mb_strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    respond(400, ['error' => 'Die E-Mail-Adresse ist ungültig.']);
}
// Only keep URLs of the sending site
if (!str_starts_with($url, $origin . '/')) {
    $url = '';
}

// ---------- Rate limit ----------
if (!is_dir($dataDir) && !@mkdir($dataDir, 0700, true)) {
    respond(500, ['error' => 'Relay kann nicht speichern.']);
}
if (is_public($dataDir)) {
    error_log('feedback-relay: data folder is publicly reachable: ' . $dataDir);
    respond(500, ['error' => 'Relay ist unsicher eingerichtet.']);
}
$now = time();
$ipHash = hash('sha256', $opt('salt', 'salz', 'feedback') . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$limitFile = $dataDir . '/limit.json';
$fh = fopen($limitFile, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) {
    respond(500, ['error' => 'Relay kann nicht speichern.']);
}
$limits = json_decode(stream_get_contents($fh) ?: '{}', true) ?: [];
foreach ($limits as $k => $times) {
    $limits[$k] = array_values(array_filter($times, fn($t) => $t > $now - 86400));
    if (!$limits[$k]) {
        unset($limits[$k]);
    }
}
$perHour = count(array_filter($limits[$ipHash] ?? [], fn($t) => $t > $now - 3600));
$perDay = array_sum(array_map('count', $limits));
if ($perHour >= (int)$opt('limit_per_hour', 'limit_pro_stunde', 5) || $perDay >= (int)$opt('limit_per_day', 'limit_pro_tag', 100)) {
    flock($fh, LOCK_UN);
    fclose($fh);
    respond(429, ['error' => 'Gerade sind zu viele Rückmeldungen eingegangen. Bitte später noch einmal versuchen.']);
}
$limits[$ipHash][] = $now;
ftruncate($fh, 0);
rewind($fh);
fwrite($fh, json_encode($limits));
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

// ---------- Create the issue ----------
$contextText = single_line($context !== '' ? $context : 'Startseite', 200);
$title = 'Feedback: ' . mb_substr($contextText, 0, 80);
$body = "**Seite/Element:** {$contextText}\n"
    . ($url !== '' ? '**URL:** ' . single_line($url, 500) . "\n" : '')
    . "\n### Was könnte verbessert werden?\n" . defuse($improvement, 2000)
    . "\n\n### Wie sollte es aussehen?\n" . ($suggestion !== '' ? defuse($suggestion, 2000) : '–')
    . "\n\n---\n_Über den Feedback-Button eingereicht" . ($email !== '' ? '; Rückfragen möglich (Adresse liegt nur auf dem Server)' : '') . "._";

$api = rtrim((string)($cfg['api'] ?? 'https://api.github.com'), '/'); // change only for tests
$ch = curl_init($api . '/repos/' . $target['repo'] . '/issues');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Accept: application/vnd.github+json',
        'Authorization: Bearer ' . $target['token'],
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: feedback-relay',
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode(['title' => $title, 'body' => $body, 'labels' => [$label]], JSON_UNESCAPED_UNICODE),
]);
$res = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$issue = is_string($res) ? json_decode($res, true) : null;
if ($code !== 201 || !is_array($issue) || !isset($issue['number'])) {
    error_log('feedback-relay: GitHub answered ' . $code . ' for ' . $target['repo']);
    respond(502, ['error' => 'GitHub hat das Feedback nicht angenommen.']);
}
$number = (int)$issue['number'];

// ---------- E-mail only on the server ----------
if ($email !== '') {
    $row = [date('c', $now), $targetName, (string)$number, $email];
    $f = fopen($dataDir . '/follow-ups.csv', 'a');
    if ($f) {
        flock($f, LOCK_EX);
        fputcsv($f, $row, ',', '"', '');
        flock($f, LOCK_UN);
        fclose($f);
    }
}
$mailTo = (string)$opt('mail_to', 'mail_an', '');
if ($mailTo !== '') {
    $text = "Neues Feedback (#{$number}) für {$target['repo']}\nhttps://github.com/{$target['repo']}/issues/{$number}\n"
        . ($email !== '' ? "Rückfragen an: {$email}\n" : '');
    @mail($mailTo, "Feedback #{$number} ({$targetName})", $text);
}

respond(200, ['number' => $number]);
