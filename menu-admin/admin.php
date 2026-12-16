<?php
/**
 * Menü-Admin: Menüpunkte der Knowledge Map ein- und ausschalten.
 *
 * - Anmeldung mit einem Passwort (nur als Hash in der Konfiguration außerhalb des Web-Verzeichnisses).
 * - Die Liste der Menüpunkte und ihr Standard kommen aus menu.json der veröffentlichten Seite
 *   (Konfiguration: katalog_url). Neue Menüpunkte erscheinen hier also automatisch nach dem nächsten Merge.
 * - Gespeichert werden nur Abweichungen vom Standard, in status.json im Datenordner. status.php liefert sie aus.
 * - Jede Änderung wird mit Zeit in aenderungen.log festgehalten (ohne IP-Adresse).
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
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($titel) . ' · Menü-Admin</title><style>'
        . 'body{font:16px/1.5 Inter,"Helvetica Neue",Arial,sans-serif;background:#FAFAF8;color:#1F1C19;margin:0}'
        . 'main{max-width:760px;margin:0 auto;padding:28px 18px 60px}h1{font-family:Archivo,"Arial Narrow",Arial,sans-serif;font-size:28px;margin:0 0 6px}'
        . '.muted{color:#726C65}.small{font-size:14px}.card{background:#fff;border:1px solid #E2DED7;border-radius:.6rem;padding:16px 18px;margin:16px 0}'
        . 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #EDEBE6;vertical-align:middle}'
        . 'th{font-size:13px;color:#726C65;font-weight:600}td.c{text-align:center;width:92px}tr.sub td:first-child{padding-left:28px;color:#3A3632}'
        . 'tr.abw td:first-child::after{content:" ●";color:#FF5A14}input[type=radio]{width:18px;height:18px;accent-color:#FF5A14}'
        . 'button,.btn{font:inherit;border:1.5px solid #1F1C19;background:#fff;color:#1F1C19;border-radius:.6rem;padding:8px 16px;cursor:pointer;text-decoration:none;display:inline-block}'
        . 'button.primary{background:#FF5A14;border-color:#FF5A14;color:#fff}button:hover,.btn:hover{background:#1F1C19;color:#fff}'
        . 'input[type=password]{font:inherit;padding:8px 10px;border:1px solid #CFCAC1;border-radius:.6rem;width:100%;box-sizing:border-box;margin:6px 0 12px}'
        . '.msg{padding:10px 14px;border-radius:.6rem;background:#FFE7DC;margin:12px 0}.ok{background:#E6F2E6}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}'
        . 'code{font-family:"IBM Plex Mono",monospace;font-size:13px;word-break:break-all;background:#EDEBE6;padding:2px 5px;border-radius:4px}'
        . '</style></head><body><main>' . $inhalt . '</main></body></html>';
    exit;
}

// ---------- Konfiguration ----------
$cfg = menu_config();
if (!$cfg) {
    seite('Nicht eingerichtet', '<h1>Menü-Admin ist nicht eingerichtet</h1><p>Die Konfigurationsdatei fehlt, ist unvollständig oder liegt im Web-Verzeichnis. '
        . 'Siehe README im Repository unter <code>server/menu-admin/</code>.</p>');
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
        . ($hash ? '<div class="card"><p>Tragen Sie diese Zeile in <code>menu-config.php</code> bei <code>passwort_hash</code> ein und laden Sie die Seite neu:</p><p><code>' . h($hash) . '</code></p></div>' : '')
        . '<form method="post" class="card" autocomplete="off"><label>Neues Passwort<input type="password" name="p1" minlength="12" required autocomplete="new-password"></label>'
        . '<label>Wiederholen<input type="password" name="p2" minlength="12" required autocomplete="new-password"></label><button class="primary">Hash erzeugen</button></form>');
}

// ---------- Sitzung ----------
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('menuadmin');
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
$sperrDatei = menu_datei($cfg, 'anmeldung.json');
$wer = hash('sha256', ($cfg['salz'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? ''));
$versuche = array_filter(menu_json_lesen($sperrDatei) ?? [], fn($t) => is_int($t) && $t > time() - SPERRZEIT);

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
            menu_json_schreiben($sperrDatei, $versuche);
            usleep(400000);
            $meldung = 'Passwort falsch.';
        }
    }
    seite('Anmelden', '<h1>Menü-Admin</h1><p class="muted">Knowledge Map · Menüpunkte ein- und ausschalten</p>'
        . ($meldung ? '<div class="msg">' . h($meldung) . '</div>' : '')
        . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="aktion" value="anmelden">'
        . '<label>Passwort<input type="password" name="passwort" required autofocus autocomplete="current-password"></label><button class="primary">Anmelden</button></form>');
}
$_SESSION['zuletzt'] = time();

// ---------- Katalog der Menüpunkte ----------
function katalog_laden(array $cfg): array
{
    $cache = menu_datei($cfg, 'katalog.json');
    $url = (string)($cfg['katalog_url'] ?? '');
    $frisch = null;
    if ($url !== '' && function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Cache-Control: no-cache']]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $d = ($code === 200 && is_string($body)) ? json_decode($body, true) : null;
        if (is_array($d) && is_array($d['eintraege'] ?? null)) {
            $frisch = $d;
            menu_json_schreiben($cache, $d);
        }
    }
    $d = $frisch ?? menu_json_lesen($cache);
    $zeilen = [];
    $gueltig = fn($k) => is_string($k) && preg_match('~^[a-z0-9-]*$~', $k);
    $stat = fn($v) => in_array($v, MENU_STATI, true) ? $v : 'an';
    foreach ((array)($d['eintraege'] ?? []) as $e) {
        if (!is_array($e) || !$gueltig($e['key'] ?? null)) {
            continue;
        }
        $fest = !empty($e['fest']) || $e['key'] === '';
        $zeilen[] = ['key' => $e['key'], 'label' => (string)($e['label'] ?? $e['key']), 'standard' => $stat($e['status'] ?? 'an'), 'unter' => false, 'fest' => $fest, 'hinweis' => (string)($e['hinweis'] ?? '')];
        foreach ((array)($e['unter'] ?? []) as $u) {
            if (is_array($u) && $gueltig($u['key'] ?? null) && $u['key'] !== '' && !$fest) {
                $zeilen[] = ['key' => $e['key'] . '/' . $u['key'], 'label' => (string)($u['label'] ?? $u['key']), 'standard' => $stat($u['status'] ?? 'an'), 'unter' => true, 'fest' => false, 'hinweis' => ''];
            }
        }
    }
    return ['zeilen' => $zeilen, 'frisch' => $frisch !== null];
}

$kat = katalog_laden($cfg);
$status = (array)menu_status_lesen($cfg)['status'];
$meldung = '';

// ---------- Speichern ----------
if ($aktion === 'speichern' || $aktion === 'zuruecksetzen') {
    $neu = [];
    $eingabe = $aktion === 'speichern' ? (array)($_POST['s'] ?? []) : [];
    foreach ($kat['zeilen'] as $z) {
        if ($z['fest']) {
            continue;
        }
        $v = $eingabe[$z['key']] ?? $z['standard'];
        if (in_array($v, MENU_STATI, true) && $v !== $z['standard']) {
            $neu[$z['key']] = $v;
        }
    }
    $daten = ['version' => 1, 'geaendert' => gmdate('c'), 'status' => (object)$neu];
    if (menu_json_schreiben(menu_datei($cfg, 'status.json'), $daten)) {
        $diff = [];
        foreach (array_unique(array_merge(array_keys($status), array_keys($neu))) as $k) {
            $a = $status[$k] ?? 'Standard';
            $b = $neu[$k] ?? 'Standard';
            if ($a !== $b) {
                $diff[] = "$k: $a → $b";
            }
        }
        if ($diff) {
            file_put_contents(menu_datei($cfg, 'aenderungen.log'), gmdate('c') . ' ' . implode('; ', $diff) . "\n", FILE_APPEND | LOCK_EX);
        }
        $_SESSION['meldung'] = $diff ? 'Gespeichert. Die Seite zeigt die Änderung beim nächsten Laden (spätestens nach etwa 30 Sekunden).' : 'Keine Änderung.';
    } else {
        $_SESSION['meldung'] = 'Speichern fehlgeschlagen: Der Datenordner ist nicht beschreibbar.';
    }
    header('Location: admin.php', true, 303);
    exit;
}
if (!empty($_SESSION['meldung'])) {
    $meldung = (string)$_SESSION['meldung'];
    unset($_SESSION['meldung']);
}

// ---------- Ansicht ----------
$namen = ['an' => 'Im Menü', 'link' => 'Nur per Link', 'aus' => 'Aus'];
$rows = '';
foreach ($kat['zeilen'] as $z) {
    $ist = $status[$z['key']] ?? $z['standard'];
    $klasse = trim(($z['unter'] ? 'sub' : '') . ($ist !== $z['standard'] ? ' abw' : ''));
    $rows .= '<tr class="' . $klasse . '"><td>' . h($z['label']) . ($z['hinweis'] ? ' <span class="muted small">· ' . h($z['hinweis']) . '</span>' : '') . '</td>';
    foreach (MENU_STATI as $s) {
        $rows .= $z['fest']
            ? '<td class="c">' . ($s === 'an' ? '✓' : '') . '</td>'
            : '<td class="c"><input type="radio" name="s[' . h($z['key']) . ']" value="' . $s . '" aria-label="' . h($z['label'] . ': ' . $namen[$s]) . '"' . ($ist === $s ? ' checked' : '') . '></td>';
    }
    $rows .= '</tr>';
}
$stand = (string)(menu_status_lesen($cfg)['geaendert'] ?? '');
$seiteUrl = (string)($cfg['seite_url'] ?? '');

seite('Menüpunkte', '<div class="row"><div><h1>Menüpunkte</h1><p class="muted small" style="margin:0">Knowledge Map'
    . ($stand ? ' · zuletzt geändert ' . h(date('d.m.Y, H:i', strtotime($stand))) . ' Uhr' : '') . '</p></div>'
    . '<form method="post"><input type="hidden" name="csrf" value="' . h($csrf) . '"><button name="aktion" value="abmelden">Abmelden</button></form></div>'
    . ($meldung ? '<div class="msg ok">' . h($meldung) . '</div>' : '')
    . ($kat['frisch'] ? '' : '<div class="msg">Die aktuelle Liste der Menüpunkte war nicht abrufbar; angezeigt wird die zuletzt gespeicherte.</div>')
    . ($kat['zeilen'] ? '' : '<div class="msg">Keine Menüpunkte gefunden. Prüfen Sie <code>katalog_url</code> in der Konfiguration.</div>')
    . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '">'
    . '<table><thead><tr><th>Menüpunkt</th><th class="c">Im Menü</th><th class="c">Nur per Link</th><th class="c">Aus</th></tr></thead><tbody>' . $rows . '</tbody></table>'
    . '<p class="small muted">„Nur per Link“: nicht im Menü, aber über einen direkten Link oder Verweise auf der Seite erreichbar. „Aus“: Die Seite zeigt stattdessen einen Hinweis. Ein ausgeschalteter Oberpunkt schaltet seine Unterpunkte mit aus. ● = weicht vom Standard ab.</p>'
    . '<div class="row"><button class="primary" name="aktion" value="speichern">Speichern</button>'
    . '<span>' . ($seiteUrl ? '<a class="btn" href="' . h($seiteUrl) . '" target="_blank" rel="noopener">Seite öffnen ↗</a> ' : '')
    . '<button name="aktion" value="zuruecksetzen">Alles auf Standard</button></span></div></form>');
