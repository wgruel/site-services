<?php
/**
 * Bewertungs-Admin: Bewertungen und Kommentare der Visualisierungs-Experimente ansehen und Kommentare moderieren.
 *
 * - Anmeldung mit einem Passwort (nur als Hash in der Konfiguration außerhalb des Web-Verzeichnisses).
 * - Kommentare freigeben, ausblenden, wieder zeigen oder löschen; alles als CSV herunterladen.
 * - Jede Moderation wird mit Zeit in moderation.log festgehalten (ohne IP-Adresse).
 */
declare(strict_types=1);

require __DIR__ . '/_gemeinsam.php';
date_default_timezone_set('Europe/Berlin');

const MAX_FEHLVERSUCHE = 5;      // je 15 Minuten und Absender
const SPERRZEIT = 900;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');

function h(string $t): string
{
    return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function seite(string $titel, string $inhalt): never
{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($titel) . ' · Bewertungs-Admin</title><style>'
        . 'body{font:16px/1.5 Inter,"Helvetica Neue",Arial,sans-serif;background:#FAFAF8;color:#1F1C19;margin:0}'
        . 'main{max-width:900px;margin:0 auto;padding:28px 18px 60px}h1{font-family:Archivo,"Arial Narrow",Arial,sans-serif;font-size:28px;margin:0 0 6px}'
        . '.muted{color:#726C65}.small{font-size:14px}.card{background:#fff;border:1px solid #E2DED7;border-radius:.6rem;padding:16px 18px;margin:16px 0}'
        . 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #EDEBE6;vertical-align:middle}'
        . 'th{font-size:13px;color:#726C65;font-weight:600}td.c{text-align:center;width:92px}tr.sub td:first-child{padding-left:28px;color:#3A3632}'
        . 'tr.abw td:first-child::after{content:" ●";color:#FF5A14}input[type=radio]{width:18px;height:18px;accent-color:#FF5A14}'
        . 'button,.btn{font:inherit;border:1.5px solid #1F1C19;background:#fff;color:#1F1C19;border-radius:.6rem;padding:8px 16px;cursor:pointer;text-decoration:none;display:inline-block}'
        . 'button.primary{background:#FF5A14;border-color:#FF5A14;color:#fff}button:hover,.btn:hover{background:#1F1C19;color:#fff}'
        . 'input[type=password]{font:inherit;padding:8px 10px;border:1px solid #CFCAC1;border-radius:.6rem;width:100%;box-sizing:border-box;margin:6px 0 12px}'
        . '.msg{padding:10px 14px;border-radius:.6rem;background:#FFE7DC;margin:12px 0}.ok{background:#E6F2E6}.kom{border-top:1px solid #EDEBE6;padding:10px 0}.kom.aus{opacity:.5}.kom form{display:inline}.kom button{padding:4px 10px;font-size:13px;margin-right:6px}.st{color:#FF5A14;font-weight:700}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}'
        . 'code{font-family:"IBM Plex Mono",monospace;font-size:13px;word-break:break-all;background:#EDEBE6;padding:2px 5px;border-radius:4px}'
        . '</style></head><body><main>' . $inhalt . '</main></body></html>';
    exit;
}

// ---------- Konfiguration ----------
$cfg = bw_config();
if (!$cfg) {
    seite('Nicht eingerichtet', '<h1>Bewertungs-Admin ist nicht eingerichtet</h1><p>Die Konfigurationsdatei fehlt, ist unvollständig oder liegt im Web-Verzeichnis. '
        . 'Siehe README im Repository unter <code>server/bewertung/</code>.</p>');
}

// ---------- Passwort-Hash erzeugen (nur solange keiner eingetragen ist) ----------
if (empty($cfg['passwort_hash'])) {
    $hash = '';
    $fehler = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $p1 = (string)($_POST['p1'] ?? '');
        $p2 = (string)($_POST['p2'] ?? '');
        if (mb_strlen($p1) < 12) {
            $fehler = 'Bitte mindestens 12 Zeichen verwenden.';
        } elseif ($p1 !== $p2) {
            $fehler = 'Die beiden Eingaben stimmen nicht überein.';
        } else {
            $hash = password_hash($p1, PASSWORD_DEFAULT);
        }
    }
    seite('Passwort festlegen', '<h1>Passwort festlegen</h1>'
        . '<p class="muted">In der Konfiguration ist noch kein Passwort eingetragen. Hier erzeugen Sie den Hash dafür. Das Passwort selbst wird nirgends gespeichert.</p>'
        . ($fehler ? '<div class="msg">' . h($fehler) . '</div>' : '')
        . ($hash ? '<div class="card"><p>Tragen Sie diese Zeile in <code>bewertung-config.php</code> bei <code>passwort_hash</code> ein und laden Sie die Seite neu:</p><p><code>' . h($hash) . '</code></p></div>' : '')
        . '<form method="post" class="card" autocomplete="off"><label>Neues Passwort<input type="password" name="p1" minlength="12" required autocomplete="new-password"></label>'
        . '<label>Wiederholen<input type="password" name="p2" minlength="12" required autocomplete="new-password"></label><button class="primary">Hash erzeugen</button></form>');
}

// ---------- Sitzung ----------
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('bwadmin');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
$minuten = (int)($cfg['sitzung_minuten'] ?? 60);
if (!empty($_SESSION['angemeldet']) && time() - (int)($_SESSION['zuletzt'] ?? 0) > $minuten * 60) {
    $_SESSION = [];
    session_regenerate_id(true);
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    seite('Abgelaufen', '<h1>Formular abgelaufen</h1><p><a class="btn" href="admin.php">Neu laden</a></p>');
}
$aktion = $post ? (string)($_POST['aktion'] ?? '') : '';

// ---------- Anmelden / Abmelden ----------
$sperrDatei = bw_datei($cfg, 'anmeldung.json');
$wer = hash('sha256', ($cfg['salz'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? ''));
$versuche = array_filter(bw_json_lesen($sperrDatei) ?? [], fn($t) => is_int($t) && $t > time() - SPERRZEIT);

if ($aktion === 'abmelden') {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: admin.php', true, 303);
    exit;
}

if (empty($_SESSION['angemeldet'])) {
    $meldung = '';
    $meine = array_filter($versuche, fn($k) => str_starts_with((string)$k, $wer), ARRAY_FILTER_USE_KEY);
    if ($aktion === 'anmelden') {
        if (count($meine) >= MAX_FEHLVERSUCHE) {
            $meldung = 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.';
        } elseif (password_verify((string)($_POST['passwort'] ?? ''), (string)$cfg['passwort_hash'])) {
            session_regenerate_id(true);
            $_SESSION['angemeldet'] = true;
            $_SESSION['zuletzt'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: admin.php', true, 303);
            exit;
        } else {
            $versuche[$wer . '-' . bin2hex(random_bytes(3))] = time();
            bw_json_schreiben($sperrDatei, $versuche);
            usleep(400000);
            $meldung = 'Passwort falsch.';
        }
    }
    seite('Anmelden', '<h1>Bewertungs-Admin</h1><p class="muted">Knowledge Map · Visualisierungs-Experimente</p>'
        . ($meldung ? '<div class="msg">' . h($meldung) . '</div>' : '')
        . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="aktion" value="anmelden">'
        . '<label>Passwort<input type="password" name="passwort" required autofocus autocomplete="current-password"></label><button class="primary">Anmelden</button></form>');
}
$_SESSION['zuletzt'] = time();

// ---------- Moderation ----------
$freigabe = !empty($cfg['freigabe_noetig']);
$meldung = '';
$log = function (string $was) use ($cfg) {
    @file_put_contents(bw_datei($cfg, 'moderation.log'), date('c') . ' ' . $was . "\n", FILE_APPEND | LOCK_EX);
};
if (in_array($aktion, ['freigeben', 'verstecken', 'zeigen', 'loeschen'], true)) {
    $key = (string)($_POST['key'] ?? '');
    $id = (string)($_POST['id'] ?? '');
    $ok = bw_aendern($cfg, function (array &$d) use ($key, $id, $aktion) {
        $k = &$d['eintraege'][$key]['kommentare'];
        if (!is_array($k)) {
            return false;
        }
        foreach ($k as $i => &$c) {
            if (($c['id'] ?? '') !== $id) {
                continue;
            }
            if ($aktion === 'loeschen') {
                array_splice($k, $i, 1);
            } elseif ($aktion === 'freigeben' || $aktion === 'zeigen') {
                $c['frei'] = true;
                $c['versteckt'] = false;
            } else {
                $c['versteckt'] = true;
            }
            return true;
        }
        return false;
    });
    if ($ok) {
        $log($aktion . ' ' . $key . ' ' . $id);
        header('Location: admin.php?ok=' . urlencode($aktion) . '#' . urlencode($key), true, 303);
        exit;
    }
    $meldung = 'Kommentar nicht gefunden.';
}
$d = bw_json_lesen(bw_datei($cfg, 'bewertungen.json')) ?? ['eintraege' => []];
$eintraege = (array)($d['eintraege'] ?? []);
ksort($eintraege);

// ---------- CSV ----------
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bewertungen-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Visualisierung', 'Art', 'Sterne', 'Zeit', 'Rolle', 'Name', 'Kommentar', 'Status'], ';');
    foreach ($eintraege as $key => $e) {
        foreach ((array)($e['sterne'] ?? []) as $s) {
            fputcsv($out, [$key, 'Bewertung', (int)$s, '', '', '', '', ''], ';');
        }
        foreach ((array)($e['kommentare'] ?? []) as $c) {
            $st = !empty($c['versteckt']) ? 'ausgeblendet' : (empty($c['frei']) ? 'wartet' : 'sichtbar');
            fputcsv($out, [$key, 'Kommentar', '', $c['zeit'] ?? '', $c['rolle'] ?? '', $c['name'] ?? '', $c['text'] ?? '', $st], ';');
        }
    }
    exit;
}

// ---------- Seite ----------
$knopf = fn(string $a, string $label, string $key, string $id) => '<form method="post"><input type="hidden" name="csrf" value="' . h($GLOBALS['csrf']) . '">'
    . '<input type="hidden" name="aktion" value="' . $a . '"><input type="hidden" name="key" value="' . h($key) . '"><input type="hidden" name="id" value="' . h($id) . '">'
    . '<button' . ($a === 'freigeben' ? ' class="primary"' : '') . '>' . $label . '</button></form>';
$html = '<div class="row"><div><h1>Bewertungen</h1><p class="muted">Visualisierungs-Experimente · ' . count($eintraege) . ' bewertete oder kommentierte Sichten'
    . ($freigabe ? ' · Kommentare erst nach Freigabe sichtbar' : ' · Kommentare sofort sichtbar') . '</p></div>'
    . '<div><a class="btn" href="admin.php?csv=1">CSV</a> <form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="aktion" value="abmelden"><button>Abmelden</button></form></div></div>';
if (isset($_GET['ok'])) {
    $html .= '<div class="msg ok">Gespeichert.</div>';
}
if ($meldung) {
    $html .= '<div class="msg">' . h($meldung) . '</div>';
}
if (!$eintraege) {
    $html .= '<div class="card">Noch keine Bewertungen.</div>';
}
foreach ($eintraege as $key => $e) {
    $st = array_map('intval', array_values((array)($e['sterne'] ?? [])));
    $n = count($st);
    $html .= '<div class="card" id="' . h((string)$key) . '"><div class="row"><strong>' . h((string)$key) . '</strong><span>'
        . ($n ? '<span class="st">' . number_format(array_sum($st) / $n, 1, ',', '') . ' ★</span> aus ' . $n . ' Bewertung' . ($n === 1 ? '' : 'en') : '<span class="muted">keine Sterne</span>') . '</span></div>';
    foreach (array_reverse((array)($e['kommentare'] ?? [])) as $c) {
        $aus = !empty($c['versteckt']);
        $wartet = !$aus && empty($c['frei']);
        $html .= '<div class="kom' . ($aus ? ' aus' : '') . '"><div class="small muted">' . h(substr((string)($c['zeit'] ?? ''), 0, 16)) . ' · '
            . h(($c['name'] ?? '') ?: 'ohne Namen') . (($c['rolle'] ?? '') ? ' · ' . h($c['rolle']) : '')
            . ($aus ? ' · <b>ausgeblendet</b>' : ($wartet ? ' · <b>wartet auf Freigabe</b>' : '')) . '</div>'
            . '<p style="white-space:pre-wrap;margin:4px 0 8px">' . h((string)($c['text'] ?? '')) . '</p>'
            . ($wartet ? $knopf('freigeben', 'Freigeben', (string)$key, (string)$c['id']) : '')
            . ($aus ? $knopf('zeigen', 'Wieder zeigen', (string)$key, (string)$c['id']) : $knopf('verstecken', 'Ausblenden', (string)$key, (string)$c['id']))
            . $knopf('loeschen', 'Löschen', (string)$key, (string)$c['id']) . '</div>';
    }
    $html .= '</div>';
}
seite('Bewertungen', $html);
