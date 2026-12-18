<?php
/**
 * Community relay: receives a workshop ("Share with the community") or a new competency from the course site and
 * turns it into a GitHub issue with the label "einreichung" in the knowledge repository (learning-fair/knowledge-map).
 *
 * - Built like the feedback relay (../feedback-relay/feedback.php): one fixed action ("create issue"),
 *   origin check, honeypot, rate limit, token only in the protected config file.
 * - The issue is only a submission without a story, node or course marker. The owner approves it with the label
 *   "freigegeben"; data/generator/submissions.py in the knowledge repository then turns a workshop into a course
 *   issue and a competency into a new node.
 * - Senders cannot choose a label or a repository. Text fields are defused (no HTML comments, no mentions).
 *   The workshop JSON is cleaned (allowed keys, lengths, depth) and re-encoded by this script, so it cannot
 *   break out of its code block.
 * - The e-mail address never goes into the issue, only into a file on the server.
 * - User-facing messages stay in German because the sites are German.
 *
 * Request:  POST, Content-Type: application/json
 *           {"target":"learning-fair","kind":"workshop","title":"…","description":"…","author":"…","email":"…",
 *            "license":true,"workshop":{…},"url":"…","website":""}
 *           {"target":"learning-fair","kind":"competence","title":"…","area":"SA","description":"…","links":"G3, J1",
 *            "author":"…","email":"…","license":true,"url":"…","website":""}
 * Response: 200 {"number": 12, "url": "https://github.com/learning-fair/knowledge-map/issues/12"}   or   4xx/5xx {"error": "…"}
 */
declare(strict_types=1);

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

const MAX_BODY = 120000;      // raw request
const MAX_WORKSHOP = 45000;   // re-encoded workshop JSON (an issue holds about 65,000 characters)
const MARKER = 'community-workshop:v1';
const MARKER_COMPETENCE = 'community-kompetenz:v1';
// Areas of the knowledge graph (as in the issue template "Neuer Knoten" of learning-fair/knowledge-map)
const AREAS = [
    'ST' => 'Technologie- und Stadtentwicklung', 'KO' => 'Kollaborative Entwicklungsprozesse', 'RE' => 'Recht',
    'UR' => 'Urban Robots', 'RO' => 'Robotik-Schwerpunkt', 'SI' => 'Simulation', 'AK' => 'Aktoren', 'SE' => 'Sensoren',
    'CO' => 'Regelung (Control)', 'IR' => 'Industrieroboter', 'KI' => 'Künstliche Intelligenz', 'GE' => 'Gesellschaft',
    'SO' => 'Soziales', 'OE' => 'Ökologie', 'NA' => 'Navigation und Kartierung', 'MR' => 'Mensch-Roboter-Interaktion',
    'SA' => 'Sicherheit (Safety und Security)', 'SW' => 'Software und ROS', 'EN' => 'Energie und Elektronik',
    'GM' => 'Geschäftsmodelle und Produktmanagement',
];

function respond(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Defuse text so that it shows up in the issue as plain text only. */
function defuse(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    $t = mb_substr(trim($t), 0, $max);
    $t = str_replace('<', '&lt;', $t);
    $t = str_replace('`', '\\`', $t);                      // no code fences in the readable part
    $t = preg_replace('/^(#+|---)/m', '\\\\$1', $t) ?? '';      // no headings or separators that would change the sections
    $t = preg_replace('/@(?=[A-Za-z0-9_-])/u', "@\u{200B}", $t) ?? '';
    return $t;
}

function single_line(string $t, int $max): string
{
    return defuse(preg_replace('/\s+/u', ' ', $t) ?? '', $max);
}

/** Plain text without defusing (for the JSON, which is escaped separately). */
function clean_text(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    return mb_substr(trim($t), 0, $max);
}

/**
 * Cleans the workshop object: only keys made of letters, digits, "_" and "-", strings at most 2000 characters,
 * at most 8 levels and 400 entries per list. Anything else is dropped.
 */
function clean_value($v, int $depth)
{
    if ($depth > 8) {
        return null;
    }
    if (is_string($v)) {
        return clean_text($v, 2000);
    }
    if (is_int($v) || is_float($v) || is_bool($v) || $v === null) {
        return $v;
    }
    if (is_array($v)) {
        $isList = $v === [] || array_keys($v) === range(0, count($v) - 1);
        $out = [];
        $n = 0;
        foreach ($v as $k => $x) {
            if (++$n > 400) {
                break;
            }
            if (!$isList && !preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string)$k)) {
                continue;
            }
            $c = clean_value($x, $depth + 1);
            if ($isList) {
                $out[] = $c;
            } else {
                $out[(string)$k] = $c;
            }
        }
        return $isList ? $out : (object)$out;
    }
    return null;
}

// ---------- Config ----------
const CONFIG_PATH = __DIR__ . '/../../config/community-config.php';

function is_public(string $path): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $real = realpath($path);
    if (!$root || !$real || !str_starts_with($real . '/', rtrim($root, '/') . '/')) {
        return false;
    }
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

$configPath = getenv('COMMUNITY_CONFIG') ?: CONFIG_PATH;
if (!is_readable($configPath)) {
    respond(500, ['error' => 'Einreichung ist nicht eingerichtet.']);
}
if (is_public($configPath)) {
    error_log('community-share: config file is publicly reachable: ' . $configPath);
    respond(500, ['error' => 'Einreichung ist unsicher eingerichtet.']);
}
$cfg = require $configPath;
$targets = (array)($cfg['targets'] ?? []);
$label = (string)($cfg['label'] ?? 'einreichung');
$approveLabel = (string)($cfg['approve_label'] ?? 'freigegeben');
$dataDir = rtrim((string)($cfg['data_dir'] ?? dirname($configPath) . '/community-data'), '/');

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
    respond(403, ['error' => 'Diese Seite darf nichts einreichen.']);
}

// ---------- Input ----------
$raw = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($raw === false || strlen($raw) > MAX_BODY) {
    respond(413, ['error' => 'Der Workshop ist zu umfangreich für eine Einreichung.']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    respond(400, ['error' => 'Ungültige Anfrage.']);
}
$str = fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';

$originsOf = fn(array $t): array => array_map(fn($o) => rtrim($o, '/'), $t['origins'] ?? []);
$targetName = $str('target');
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

if ($str('website') !== '') {
    respond(200, ['number' => null]);
}

$title = $str('title');
$description = $str('description');
$author = $str('author');
$email = $str('email');
$url = $str('url');
$workshop = $in['workshop'] ?? null;

if (($in['license'] ?? false) !== true) {
    respond(400, ['error' => 'Bitte stimmen Sie der Lizenz CC BY 4.0 zu.']);
}
if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
    respond(400, ['error' => 'Bitte geben Sie einen Titel mit 3 bis 120 Zeichen an.']);
}
if (mb_strlen($description) < 20 || mb_strlen($description) > 1500) {
    respond(400, ['error' => 'Bitte beschreiben Sie es in 20 bis 1500 Zeichen.']);
}
if (mb_strlen($author) > 80) {
    respond(400, ['error' => 'Der Name ist zu lang (höchstens 80 Zeichen).']);
}
if ($email !== '' && (mb_strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    respond(400, ['error' => 'Die E-Mail-Adresse ist ungültig.']);
}
if (!str_starts_with($url, $origin . '/')) {
    $url = '';
}

$kind = $str('kind') === 'competence' ? 'competence' : 'workshop';
if ($kind === 'competence') {
    // New competency: becomes a node of the knowledge graph after approval (layout of the template "Neuer Knoten")
    $area = strtoupper(substr($str('area'), 0, 2));
    if (!isset(AREAS[$area])) {
        respond(400, ['error' => 'Bitte wählen Sie ein Gebiet.']);
    }
    $links = $str('links');
    if (mb_strlen($links) > 200) {
        respond(400, ['error' => 'Die Andockpunkte sind zu lang (höchstens 200 Zeichen).']);
    }
} else {
    // Workshop: must have phases (lanes) with blocks that name a story id
    if (!is_array($workshop) || !is_array($workshop['lanes'] ?? null) || !$workshop['lanes'] || count($workshop['lanes']) > 20) {
        respond(400, ['error' => 'Der Workshop hat keine gültigen Phasen.']);
    }
    $blocks = 0;
    foreach ($workshop['lanes'] as $lane) {
        if (!is_array($lane) || !is_array($lane['items'] ?? null)) {
            respond(400, ['error' => 'Der Workshop hat keine gültigen Phasen.']);
        }
        foreach ($lane['items'] as $it) {
            if (!is_array($it) || !is_string($it['id'] ?? null) || !preg_match('/^[A-Za-z0-9._-]{1,20}$/', $it['id'])) {
                respond(400, ['error' => 'Ein Baustein des Workshops ist ungültig.']);
            }
            $blocks++;
        }
    }
    if ($blocks < 1 || $blocks > 200) {
        respond(400, ['error' => 'Der Workshop braucht mindestens einen Baustein.']);
    }
    unset($workshop['savedAt'], $workshop['started'], $workshop['format'], $workshop['version'], $workshop['community']);
    $workshop['title'] = $title;
    $clean = (array)clean_value($workshop, 0);
    if (($clean['plan'] ?? null) === []) {
        $clean['plan'] = new stdClass(); // keep an empty plan an object, not a list
    }

    $data = ['format' => 'teaching-unit', 'version' => '1.0'] + $clean + [
        'community' => [
            'title' => clean_text($title, 120),
            'description' => clean_text($description, 1500),
            'author' => clean_text($author, 80),
            'license' => 'CC BY 4.0',
            'submitted' => gmdate('Y-m-d'),
        ],
    ];
    // Escape <, >, &, quotes and backticks so that the JSON can neither close its code block nor carry HTML
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    if (!is_string($json)) {
        respond(400, ['error' => 'Der Workshop ließ sich nicht verarbeiten.']);
    }
    $json = str_replace(['`', '@'], ['\u0060', '\u0040'], $json);
    if (strlen($json) > MAX_WORKSHOP) {
        respond(413, ['error' => 'Der Workshop ist zu umfangreich für eine Einreichung.']);
    }
}

// ---------- Rate limit ----------
if (!is_dir($dataDir) && !@mkdir($dataDir, 0700, true)) {
    respond(500, ['error' => 'Einreichung kann nicht speichern.']);
}
if (is_public($dataDir)) {
    error_log('community-share: data folder is publicly reachable: ' . $dataDir);
    respond(500, ['error' => 'Einreichung ist unsicher eingerichtet.']);
}
$now = time();
$ipHash = hash('sha256', ($cfg['salt'] ?? 'community') . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$fh = fopen($dataDir . '/limit.json', 'c+');
if (!$fh || !flock($fh, LOCK_EX)) {
    respond(500, ['error' => 'Einreichung kann nicht speichern.']);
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
if ($perHour >= (int)($cfg['limit_per_hour'] ?? 3) || $perDay >= (int)($cfg['limit_per_day'] ?? 30)) {
    flock($fh, LOCK_UN);
    fclose($fh);
    respond(429, ['error' => 'Gerade sind zu viele Einreichungen eingegangen. Bitte später noch einmal versuchen.']);
}
$limits[$ipHash][] = $now;
ftruncate($fh, 0);
rewind($fh);
fwrite($fh, json_encode($limits));
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

// ---------- Issue text ----------
if ($kind === 'competence') {
    $issueTitle = 'Knoten: ' . single_line($title, 120);
    $body = "> Kompetenz eingereicht über die Kursseite. **Moderation:** prüfen und zum Übernehmen das Label `{$approveLabel}` vergeben; "
        . "sie wird dann zum neuen Knoten und bekommt eine ID. Die Felder unten lassen sich vorher anpassen (Überschriften nicht ändern).\n\n"
        . "**Von:** " . ($author !== '' ? single_line($author, 80) : 'ohne Namensangabe') . " · **Lizenz:** CC BY 4.0 (bei der Einreichung zugestimmt)\n"
        . ($url !== '' ? '**Eingereicht von:** ' . single_line($url, 300) . "\n" : '')
        . "\n### Gebiet\n{$area} – " . AREAS[$area]
        . "\n\n### Frage oder Beschreibung\n" . defuse($description, 1500)
        . "\n\n### Andockpunkte und Brücken\n" . ($links !== '' ? single_line($links, 200) : '_No response_')
        . "\n\n### Status\nvorschlag\n\n<!-- " . MARKER_COMPETENCE . " -->\n";
} else {
    $minutes = 0;
    $plan = [];
    foreach ($clean['lanes'] as $lane) {
        $lane = (array)$lane;
        $items = array_map(fn($i) => (array)$i, (array)($lane['items'] ?? []));
        $m = array_sum(array_map(fn($i) => is_numeric($i['min'] ?? null) ? (int)$i['min'] : 0, $items));
        $minutes += $m;
        $ids = array_map(fn($i) => single_line((string)$i['id'], 20) . (is_numeric($i['min'] ?? null) ? ' (' . (int)$i['min'] . ' min)' : ''), $items);
        $plan[] = '- **' . single_line((string)($lane['name'] ?? 'Phase'), 80) . "** ({$m} min): " . ($ids ? implode(', ', $ids) : '–');
    }
    $authorText = $author !== '' ? single_line($author, 80) : 'ohne Namensangabe';

    $issueTitle = 'Workshop: ' . single_line($title, 120);
    $body = "> Eingereicht über den Workshop-Builder. **Moderation:** prüfen und zum Veröffentlichen das Label `{$approveLabel}` vergeben. "
        . "Titel und Beschreibung lassen sich vorher im JSON unter `community` anpassen.\n\n"
        . "**Titel:** " . single_line($title, 120) . "\n"
        . "**Von:** {$authorText}\n"
        . "**Umfang:** {$minutes} min, {$blocks} Bausteine\n"
        . "**Lizenz:** CC BY 4.0 (bei der Einreichung zugestimmt)\n"
        . ($url !== '' ? '**Eingereicht von:** ' . single_line($url, 300) . "\n" : '')
        . "\n### Beschreibung\n" . defuse($description, 1500)
        . "\n\n### Ablauf\n" . implode("\n", $plan)
        . "\n\n<details><summary>Workshop-Daten (JSON)</summary>\n\n<!-- " . MARKER . " -->\n```json\n{$json}\n```\n</details>\n";
}

$api = rtrim((string)($cfg['api'] ?? 'https://api.github.com'), '/');
$ch = curl_init($api . '/repos/' . $target['repo'] . '/issues');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Accept: application/vnd.github+json',
        'Authorization: Bearer ' . $target['token'],
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: community-share',
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode(['title' => $issueTitle, 'body' => $body, 'labels' => [$label]], JSON_UNESCAPED_UNICODE),
]);
$res = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$issue = is_string($res) ? json_decode($res, true) : null;
if ($code !== 201 || !is_array($issue) || !isset($issue['number'])) {
    error_log('community-share: GitHub answered ' . $code . ' for ' . $target['repo']);
    respond(502, ['error' => 'GitHub hat die Einreichung nicht angenommen.']);
}
$number = (int)$issue['number'];

if ($email !== '') {
    $f = fopen($dataDir . '/follow-ups.csv', 'a');
    if ($f) {
        flock($f, LOCK_EX);
        fputcsv($f, [date('c', $now), $targetName, (string)$number, $email], ',', '"', '');
        flock($f, LOCK_UN);
        fclose($f);
    }
}
$mailTo = (string)($cfg['mail_to'] ?? '');
if ($mailTo !== '') {
    $text = ($kind === 'competence' ? 'Neue Kompetenz' : 'Neuer Workshop') . " zur Moderation (#{$number}) in {$target['repo']}\nhttps://github.com/{$target['repo']}/issues/{$number}\n"
        . ($email !== '' ? "Rückfragen an: {$email}\n" : '');
    @mail($mailTo, "Einreichung #{$number}", $text);
}

respond(200, ['number' => $number, 'url' => 'https://github.com/' . $target['repo'] . '/issues/' . $number]);
