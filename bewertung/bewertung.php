<?php
/**
 * Bewertungen und Kommentare für die Visualisierungs-Experimente der Knowledge Map.
 *
 * GET  bewertung.php                → 200 {"version":1,"eintraege":{"visual/netz":{"n":3,"mittel":4.33,"verteilung":{…},"kommentare":[…]}}}
 * POST bewertung.php (JSON)         → {"key":"visual/netz","kennung":"<zufällige ID aus dem Browser>","sterne":1-5,
 *                                      "kommentar":"…","name":"…","rolle":"Lehrende|Lernende|Andere","website":""}
 *                                   ← 200 {"ok":true,"eintrag":{…}}  oder 4xx {"fehler":"…"}
 *
 * - Je Browser-Kennung zählt eine Bewertung pro Visualisierung; eine neue Bewertung ersetzt die alte.
 *   Die Kennung wird nur gehasht gespeichert und nie ausgeliefert.
 * - Kommentare werden als reiner Text gespeichert und im Browser als Text angezeigt (kein HTML).
 * - Keine E-Mail-Adressen, IP-Adressen nur gehasht für die Begrenzung, nach 24 Stunden verworfen.
 */
declare(strict_types=1);

require __DIR__ . '/_gemeinsam.php';
date_default_timezone_set('Europe/Berlin');

const MAX_BODY = 8000;

function antwort(int $status, array $daten): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function text(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    return mb_substr(trim($t), 0, $max);
}

$cfg = bw_config();
$origin = rtrim((string)($_SERVER['HTTP_ORIGIN'] ?? ''), '/');
$erlaubt = array_map(fn($o) => rtrim((string)$o, '/'), (array)($cfg['origins'] ?? []));
header('Vary: Origin');
if ($cfg && $origin !== '' && in_array($origin, $erlaubt, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($methode === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (!$cfg) {
    antwort(503, ['fehler' => 'Nicht eingerichtet.']);
}
$freigabe = !empty($cfg['freigabe_noetig']);

if ($methode === 'GET' || $methode === 'HEAD') {
    $d = bw_json_lesen(bw_datei($cfg, 'bewertungen.json')) ?? [];
    header('Cache-Control: no-cache');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['version' => 1, 'freigabe' => $freigabe, 'eintraege' => (object)bw_oeffentlich($d, $freigabe)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($methode !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    antwort(405, ['fehler' => 'Nur GET oder POST.']);
}
if ($origin === '' || !in_array($origin, $erlaubt, true)) {
    antwort(403, ['fehler' => 'Diese Seite darf nicht bewerten.']);
}

// ---------- Eingabe ----------
$roh = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($roh === false || strlen($roh) > MAX_BODY) {
    antwort(413, ['fehler' => 'Zu lang.']);
}
$in = json_decode($roh, true);
if (!is_array($in)) {
    antwort(400, ['fehler' => 'Ungültige Anfrage.']);
}
$s = fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
$key = $s('key');
$kennung = $s('kennung');
if (!preg_match(BW_KEY_MUSTER, $key)) {
    antwort(400, ['fehler' => 'Unbekannte Visualisierung.']);
}
if (!preg_match('~^[A-Za-z0-9-]{16,64}$~', $kennung)) {
    antwort(400, ['fehler' => 'Ungültige Kennung.']);
}
if (trim($s('website')) !== '') {           // Honigtopf: Bots bekommen eine scheinbare Bestätigung
    antwort(200, ['ok' => true]);
}
$sterne = $in['sterne'] ?? null;
$sterne = is_int($sterne) && $sterne >= 1 && $sterne <= 5 ? $sterne : null;
$kommentar = text($s('kommentar'), 1500);
$name = text(preg_replace('/\s+/u', ' ', $s('name')) ?? '', 60);
$rolle = in_array($s('rolle'), ['Lehrende', 'Lernende', 'Andere'], true) ? $s('rolle') : '';
if ($sterne === null && mb_strlen($kommentar) < 3) {
    antwort(400, ['fehler' => 'Bitte Sterne vergeben oder einen Kommentar schreiben.']);
}

// ---------- Begrenzung ----------
$salz = (string)($cfg['salz'] ?? '');
$wer = substr(hash('sha256', $salz . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 24);
$jetzt = time();
$limDatei = bw_datei($cfg, 'begrenzung.json');
$lim = array_filter(bw_json_lesen($limDatei) ?? [], fn($e) => is_array($e) && ($e[1] ?? 0) > $jetzt - 86400);
$stunde = count(array_filter($lim, fn($e) => $e[0] === $wer && $e[1] > $jetzt - 3600));
if ($stunde >= (int)($cfg['max_pro_stunde'] ?? 30) || count($lim) >= (int)($cfg['max_pro_tag'] ?? 1000)) {
    antwort(429, ['fehler' => 'Gerade zu viele Rückmeldungen. Bitte später noch einmal versuchen.']);
}
$lim[] = [$wer, $jetzt];
bw_json_schreiben($limDatei, array_values($lim));

// ---------- Speichern ----------
$kh = substr(hash('sha256', $salz . 'k' . $kennung), 0, 32);
$ok = bw_aendern($cfg, function (array &$d) use ($key, $kh, $sterne, $kommentar, $name, $rolle, $freigabe) {
    $e = $d['eintraege'][$key] ?? ['sterne' => [], 'kommentare' => []];
    if ($sterne !== null) {
        $e['sterne'][$kh] = $sterne;            // eine Bewertung je Browser, neue ersetzt alte
    }
    if (mb_strlen($kommentar) >= 3) {
        $e['kommentare'][] = ['id' => bin2hex(random_bytes(6)), 'text' => $kommentar, 'name' => $name, 'rolle' => $rolle,
            'zeit' => date('c'), 'von' => $kh, 'frei' => !$freigabe, 'versteckt' => false];
    }
    $d['eintraege'][$key] = $e;
    $d['geaendert'] = date('c');
    return true;
});
if ($ok === null) {
    antwort(500, ['fehler' => 'Speichern fehlgeschlagen.']);
}
$d = bw_json_lesen(bw_datei($cfg, 'bewertungen.json')) ?? [];
$pub = bw_oeffentlich($d, $freigabe);
antwort(200, ['ok' => true, 'freigabe' => $freigabe, 'eintrag' => $pub[$key] ?? null]);
