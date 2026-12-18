<?php
/**
 * Feedback-Relay: nimmt Feedback vom Feedback-Button entgegen und legt daraus ein GitHub-Issue an.
 *
 * - Ein Skript für mehrere Seiten (z. B. Knowledge Map und it2). Welche Seite welches Repository
 *   beschreibt, steht in der Konfigurationsdatei (siehe config.example.php).
 * - Das Skript ruft ausschließlich „Issue anlegen“ auf (POST /repos/{repo}/issues). Es kann keine
 *   Issues lesen, ändern, kommentieren, schließen oder löschen.
 * - Titel, Label und Aufbau des Issues legt das Skript fest; Absendende können kein Label und kein
 *   anderes Repository wählen. HTML-Kommentare und @-Erwähnungen im Text werden entschärft, damit
 *   Feedback nie als Story, Knoten oder Kurs erkannt wird und niemanden benachrichtigt.
 * - Die E-Mail-Adresse kommt nicht ins Issue, sondern nur in eine Datei auf dem Server.
 * - Der GitHub-Token steht nur in der Konfigurationsdatei außerhalb des Web-Verzeichnisses.
 *
 * Anfrage:  POST, Content-Type: application/json
 *           {"ziel":"knowledge-map","kontext":"…","url":"…","email":"…","verbesserung":"…","vorschlag":"…","website":""}
 * Antwort:  200 {"nummer": 123}   oder   4xx/5xx {"fehler": "…"}
 */
declare(strict_types=1);

const MAX_BODY = 20000;

function antwort(int $status, array $daten): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Text so entschärfen, dass er im Issue nur als Text erscheint. */
function entschaerfen(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    $t = mb_substr(trim($t), 0, $max);
    $t = str_replace('<', '&lt;', $t);                      // keine HTML-Kommentare oder Tags (Story-Markierungen)
    $t = preg_replace('/@(?=[A-Za-z0-9_-])/u', "@\u{200B}", $t) ?? '';  // keine Erwähnungen
    return $t;
}

function einzeilig(string $t, int $max): string
{
    return entschaerfen(preg_replace('/\s+/u', ' ', $t) ?? '', $max);
}

// ---------- Konfiguration ----------
// Pfad zur Konfigurationsdatei: hier anpassen oder Umgebungsvariable FEEDBACK_CONFIG setzen.
// Standard: geschützter Unterordner config/ neben dem Skript, z. B. <Web>/teaching-tools/config/feedback-config.php.
// Liegt die Datei im Web-Verzeichnis, muss ihr Ordner (oder ein Ordner darüber) eine .htaccess mit „Require all denied“
// haben; sonst verweigert das Skript den Dienst. Ein Ordner außerhalb des Web-Verzeichnisses geht ebenfalls.
const CONFIG_PFAD = __DIR__ . '/config/feedback-config.php';

/** true, wenn $pfad per Browser abrufbar wäre: im Web-Verzeichnis und ohne sperrende .htaccess. */
function imWebVerzeichnis(string $pfad): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $echt = realpath($pfad);
    if (!$root || !$echt || !str_starts_with($echt . '/', rtrim($root, '/') . '/')) {
        return false;
    }
    // Ordner bis hinauf zum Web-Verzeichnis nach einer .htaccess absuchen, die jeden Abruf sperrt
    for ($d = is_dir($echt) ? $echt : dirname($echt); strlen($d) >= strlen($root); $d = dirname($d)) {
        $h = @file_get_contents($d . '/.htaccess');
        if ($h !== false && preg_match('/^\s*(Require\s+all\s+denied|Deny\s+from\s+all)\b/mi', $h)) {
            return false;
        }
        if ($d === dirname($d)) {
            break;
        }
    }
    return true;
}

$configPfad = getenv('FEEDBACK_CONFIG') ?: CONFIG_PFAD;
if (!is_readable($configPfad)) {
    antwort(500, ['fehler' => 'Relay ist nicht eingerichtet.']);
}
if (imWebVerzeichnis($configPfad)) {
    error_log('feedback-relay: Konfiguration liegt im Web-Verzeichnis: ' . $configPfad);
    antwort(500, ['fehler' => 'Relay ist unsicher eingerichtet.']);
}
$cfg = require $configPfad;
$ziele = $cfg['ziele'] ?? [];
$label = (string)($cfg['label'] ?? 'feedback');
$datenordner = rtrim((string)($cfg['datenordner'] ?? (dirname($configPfad) . '/feedback-daten')), '/');

// ---------- CORS ----------
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$erlaubt = [];
foreach ($ziele as $z) {
    foreach ($z['origins'] ?? [] as $o) {
        $erlaubt[] = rtrim($o, '/');
    }
}
if ($origin !== '' && in_array($origin, $erlaubt, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($methode === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($methode !== 'POST') {
    header('Allow: POST, OPTIONS');
    antwort(405, ['fehler' => 'Nur POST.']);
}
if ($origin === '' || !in_array($origin, $erlaubt, true)) {
    antwort(403, ['fehler' => 'Diese Seite darf kein Feedback senden.']);
}

// ---------- Eingabe ----------
$roh = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($roh === false || strlen($roh) > MAX_BODY) {
    antwort(413, ['fehler' => 'Zu lang.']);
}
$d = json_decode($roh, true);
if (!is_array($d)) {
    antwort(400, ['fehler' => 'Ungültige Anfrage.']);
}
$s = fn(string $k): string => is_string($d[$k] ?? null) ? $d[$k] : '';

// Ziel: ausdrücklich angegeben oder aus der Herkunft abgeleitet; die Herkunft muss zum Ziel passen
$zielName = $s('ziel');
if ($zielName === '') {
    foreach ($ziele as $name => $z) {
        if (in_array($origin, array_map(fn($o) => rtrim($o, '/'), $z['origins'] ?? []), true)) {
            $zielName = (string)$name;
            break;
        }
    }
}
$ziel = $ziele[$zielName] ?? null;
if (!$ziel || !in_array($origin, array_map(fn($o) => rtrim($o, '/'), $ziel['origins'] ?? []), true)) {
    antwort(403, ['fehler' => 'Unbekanntes Ziel.']);
}

// Honigtopf: Bots füllen das versteckte Feld; sie bekommen eine scheinbare Bestätigung
if (trim($s('website')) !== '') {
    antwort(200, ['nummer' => null]);
}

$verbesserung = trim($s('verbesserung'));
$vorschlag = trim($s('vorschlag'));
$kontext = trim($s('kontext'));
$url = trim($s('url'));
$email = trim($s('email'));
if (mb_strlen($verbesserung) < 5 || mb_strlen($verbesserung) > 2000 || mb_strlen($vorschlag) > 2000) {
    antwort(400, ['fehler' => 'Bitte beschreiben Sie kurz, was verbessert werden könnte (höchstens 2000 Zeichen).']);
}
if ($email !== '' && (mb_strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    antwort(400, ['fehler' => 'Die E-Mail-Adresse ist ungültig.']);
}
// Nur Adressen der eigenen Seite übernehmen
if (!str_starts_with($url, $origin . '/')) {
    $url = '';
}

// ---------- Begrenzung ----------
if (!is_dir($datenordner) && !@mkdir($datenordner, 0700, true)) {
    antwort(500, ['fehler' => 'Relay kann nicht speichern.']);
}
if (imWebVerzeichnis($datenordner)) {
    error_log('feedback-relay: Datenordner liegt im Web-Verzeichnis: ' . $datenordner);
    antwort(500, ['fehler' => 'Relay ist unsicher eingerichtet.']);
}
$jetzt = time();
$ipHash = hash('sha256', ($cfg['salz'] ?? 'feedback') . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$limitDatei = $datenordner . '/limit.json';
$fh = fopen($limitDatei, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) {
    antwort(500, ['fehler' => 'Relay kann nicht speichern.']);
}
$limits = json_decode(stream_get_contents($fh) ?: '{}', true) ?: [];
foreach ($limits as $k => $zeiten) {
    $limits[$k] = array_values(array_filter($zeiten, fn($t) => $t > $jetzt - 86400));
    if (!$limits[$k]) {
        unset($limits[$k]);
    }
}
$proStunde = count(array_filter($limits[$ipHash] ?? [], fn($t) => $t > $jetzt - 3600));
$proTag = array_sum(array_map('count', $limits));
if ($proStunde >= (int)($cfg['limit_pro_stunde'] ?? 5) || $proTag >= (int)($cfg['limit_pro_tag'] ?? 100)) {
    flock($fh, LOCK_UN);
    fclose($fh);
    antwort(429, ['fehler' => 'Gerade sind zu viele Rückmeldungen eingegangen. Bitte später noch einmal versuchen.']);
}
$limits[$ipHash][] = $jetzt;
ftruncate($fh, 0);
rewind($fh);
fwrite($fh, json_encode($limits));
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

// ---------- Issue anlegen ----------
$kontextText = einzeilig($kontext !== '' ? $kontext : 'Startseite', 200);
$titel = 'Feedback: ' . mb_substr($kontextText, 0, 80);
$body = "**Seite/Element:** {$kontextText}\n"
    . ($url !== '' ? '**URL:** ' . einzeilig($url, 500) . "\n" : '')
    . "\n### Was könnte verbessert werden?\n" . entschaerfen($verbesserung, 2000)
    . "\n\n### Wie sollte es aussehen?\n" . ($vorschlag !== '' ? entschaerfen($vorschlag, 2000) : '–')
    . "\n\n---\n_Über den Feedback-Button eingereicht" . ($email !== '' ? '; Rückfragen möglich (Adresse liegt nur auf dem Server)' : '') . "._";

$api = rtrim((string)($cfg['api'] ?? 'https://api.github.com'), '/'); // nur für Tests ändern
$ch = curl_init($api . '/repos/' . $ziel['repo'] . '/issues');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Accept: application/vnd.github+json',
        'Authorization: Bearer ' . $ziel['token'],
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: feedback-relay',
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode(['title' => $titel, 'body' => $body, 'labels' => [$label]], JSON_UNESCAPED_UNICODE),
]);
$res = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$issue = is_string($res) ? json_decode($res, true) : null;
if ($code !== 201 || !is_array($issue) || !isset($issue['number'])) {
    error_log('feedback-relay: GitHub antwortet ' . $code . ' für ' . $ziel['repo']);
    antwort(502, ['fehler' => 'GitHub hat das Feedback nicht angenommen.']);
}
$nummer = (int)$issue['number'];

// ---------- E-Mail nur auf dem Server ----------
if ($email !== '') {
    $zeile = [date('c', $jetzt), $zielName, (string)$nummer, $email];
    $f = fopen($datenordner . '/rueckfragen.csv', 'a');
    if ($f) {
        flock($f, LOCK_EX);
        fputcsv($f, $zeile, ',', '"', '');
        flock($f, LOCK_UN);
        fclose($f);
    }
}
if (!empty($cfg['mail_an'])) {
    $text = "Neues Feedback (#{$nummer}) für {$ziel['repo']}\nhttps://github.com/{$ziel['repo']}/issues/{$nummer}\n"
        . ($email !== '' ? "Rückfragen an: {$email}\n" : '');
    @mail((string)$cfg['mail_an'], "Feedback #{$nummer} ({$zielName})", $text);
}

antwort(200, ['nummer' => $nummer]);
