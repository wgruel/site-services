<?php
/**
 * Rating admin: view ratings and comments of the visualisation experiments and moderate comments.
 *
 * - Login with one password (stored only as a hash in the protected config).
 * - Approve, hide, show again or delete comments; download everything as CSV.
 * - Every moderation step is logged with its time in moderation.log (without IP address).
 * - The page text stays in German because the admins are German speakers.
 */
declare(strict_types=1);

require __DIR__ . '/_common.php';
date_default_timezone_set('Europe/Berlin');

const MAX_FAILED_LOGINS = 5;     // per 15 minutes and sender
const LOCK_SECONDS = 900;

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

function page(string $title, string $body): never
{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' · Bewertungs-Admin</title><style>'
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
        . '</style></head><body><main>' . $body . '</main></body></html>';
    exit;
}

// ---------- Config ----------
$cfg = rt_config();
if (!$cfg) {
    page('Nicht eingerichtet', '<h1>Bewertungs-Admin ist nicht eingerichtet</h1><p>Die Konfigurationsdatei fehlt, ist unvollständig oder liegt im Web-Verzeichnis. '
        . 'Siehe README im Repository unter <code>server/rating/</code>.</p>');
}

// ---------- Create the password hash (only while none is set) ----------
if (empty($cfg['password_hash'])) {
    $hash = '';
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $p1 = (string)($_POST['p1'] ?? '');
        $p2 = (string)($_POST['p2'] ?? '');
        if (mb_strlen($p1) < 12) {
            $error = 'Bitte mindestens 12 Zeichen verwenden.';
        } elseif ($p1 !== $p2) {
            $error = 'Die beiden Eingaben stimmen nicht überein.';
        } else {
            $hash = password_hash($p1, PASSWORD_DEFAULT);
        }
    }
    page('Passwort festlegen', '<h1>Passwort festlegen</h1>'
        . '<p class="muted">In der Konfiguration ist noch kein Passwort eingetragen. Hier erzeugen Sie den Hash dafür. Das Passwort selbst wird nirgends gespeichert.</p>'
        . ($error ? '<div class="msg">' . h($error) . '</div>' : '')
        . ($hash ? '<div class="card"><p>Tragen Sie diese Zeile in <code>rating-config.php</code> bei <code>password_hash</code> ein und laden Sie die Seite neu:</p><p><code>' . h($hash) . '</code></p></div>' : '')
        . '<form method="post" class="card" autocomplete="off"><label>Neues Passwort<input type="password" name="p1" minlength="12" required autocomplete="new-password"></label>'
        . '<label>Wiederholen<input type="password" name="p2" minlength="12" required autocomplete="new-password"></label><button class="primary">Hash erzeugen</button></form>');
}

// ---------- Session ----------
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('ratingadmin');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
$minutes = (int)($cfg['session_minutes'] ?? 60);
if (!empty($_SESSION['logged_in']) && time() - (int)($_SESSION['last_seen'] ?? 0) > $minutes * 60) {
    $_SESSION = [];
    session_regenerate_id(true);
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    page('Abgelaufen', '<h1>Formular abgelaufen</h1><p><a class="btn" href="admin.php">Neu laden</a></p>');
}
$action = $post ? (string)($_POST['action'] ?? '') : '';

// ---------- Login / logout ----------
$lockFile = rt_file($cfg, 'login-attempts.json');
$sender = hash('sha256', ($cfg['salt'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? ''));
$attempts = array_filter(rt_read_json($lockFile) ?? [], fn($t) => is_int($t) && $t > time() - LOCK_SECONDS);

if ($action === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: admin.php', true, 303);
    exit;
}

if (empty($_SESSION['logged_in'])) {
    $message = '';
    $mine = array_filter($attempts, fn($k) => str_starts_with((string)$k, $sender), ARRAY_FILTER_USE_KEY);
    if ($action === 'login') {
        if (count($mine) >= MAX_FAILED_LOGINS) {
            $message = 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.';
        } elseif (password_verify((string)($_POST['password'] ?? ''), (string)$cfg['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            $_SESSION['last_seen'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: admin.php', true, 303);
            exit;
        } else {
            $attempts[$sender . '-' . bin2hex(random_bytes(3))] = time();
            rt_write_json($lockFile, $attempts);
            usleep(400000);
            $message = 'Passwort falsch.';
        }
    }
    page('Anmelden', '<h1>Bewertungs-Admin</h1><p class="muted">Knowledge Map · Visualisierungs-Experimente</p>'
        . ($message ? '<div class="msg">' . h($message) . '</div>' : '')
        . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="action" value="login">'
        . '<label>Passwort<input type="password" name="password" required autofocus autocomplete="current-password"></label><button class="primary">Anmelden</button></form>');
}
$_SESSION['last_seen'] = time();

// ---------- Moderation ----------
$approval = !empty($cfg['approval_required']);
$message = '';
$log = function (string $what) use ($cfg) {
    @file_put_contents(rt_file($cfg, 'moderation.log'), date('c') . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
};
if (in_array($action, ['approve', 'hide', 'show', 'delete'], true)) {
    $key = (string)($_POST['key'] ?? '');
    $id = (string)($_POST['id'] ?? '');
    $ok = rt_update($cfg, function (array &$d) use ($key, $id, $action) {
        $list = &$d['entries'][$key]['comments'];
        if (!is_array($list)) {
            return false;
        }
        foreach ($list as $i => &$c) {
            if (($c['id'] ?? '') !== $id) {
                continue;
            }
            if ($action === 'delete') {
                array_splice($list, $i, 1);
            } elseif ($action === 'approve' || $action === 'show') {
                $c['approved'] = true;
                $c['hidden'] = false;
            } else {
                $c['hidden'] = true;
            }
            return true;
        }
        return false;
    });
    if ($ok) {
        $log($action . ' ' . $key . ' ' . $id);
        header('Location: admin.php?ok=' . urlencode($action) . '#' . urlencode($key), true, 303);
        exit;
    }
    $message = 'Kommentar nicht gefunden.';
}
$d = rt_read_json(rt_file($cfg, 'ratings.json')) ?? ['entries' => []];
$entries = (array)($d['entries'] ?? []);
ksort($entries);

// ---------- CSV ----------
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ratings-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Visualisierung', 'Art', 'Sterne', 'Zeit', 'Rolle', 'Name', 'Kommentar', 'Status'], ';');
    foreach ($entries as $key => $e) {
        foreach ((array)($e['stars'] ?? []) as $s) {
            fputcsv($out, [$key, 'Bewertung', (int)$s, '', '', '', '', ''], ';');
        }
        foreach ((array)($e['comments'] ?? []) as $c) {
            $status = !empty($c['hidden']) ? 'ausgeblendet' : (empty($c['approved']) ? 'wartet' : 'sichtbar');
            fputcsv($out, [$key, 'Kommentar', '', $c['time'] ?? '', $c['role'] ?? '', $c['name'] ?? '', $c['text'] ?? '', $status], ';');
        }
    }
    exit;
}

// ---------- Page ----------
$button = fn(string $a, string $label, string $key, string $id) => '<form method="post"><input type="hidden" name="csrf" value="' . h($GLOBALS['csrf']) . '">'
    . '<input type="hidden" name="action" value="' . $a . '"><input type="hidden" name="key" value="' . h($key) . '"><input type="hidden" name="id" value="' . h($id) . '">'
    . '<button' . ($a === 'approve' ? ' class="primary"' : '') . '>' . $label . '</button></form>';
$html = '<div class="row"><div><h1>Bewertungen</h1><p class="muted">Visualisierungs-Experimente · ' . count($entries) . ' bewertete oder kommentierte Sichten'
    . ($approval ? ' · Kommentare erst nach Freigabe sichtbar' : ' · Kommentare sofort sichtbar') . '</p></div>'
    . '<div><a class="btn" href="admin.php?csv=1">CSV</a> <form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="action" value="logout"><button>Abmelden</button></form></div></div>';
if (isset($_GET['ok'])) {
    $html .= '<div class="msg ok">Gespeichert.</div>';
}
if ($message) {
    $html .= '<div class="msg">' . h($message) . '</div>';
}
if (!$entries) {
    $html .= '<div class="card">Noch keine Bewertungen.</div>';
}
foreach ($entries as $key => $e) {
    $stars = array_map('intval', array_values((array)($e['stars'] ?? [])));
    $n = count($stars);
    $html .= '<div class="card" id="' . h((string)$key) . '"><div class="row"><strong>' . h((string)$key) . '</strong><span>'
        . ($n ? '<span class="st">' . number_format(array_sum($stars) / $n, 1, ',', '') . ' ★</span> aus ' . $n . ' Bewertung' . ($n === 1 ? '' : 'en') : '<span class="muted">keine Sterne</span>') . '</span></div>';
    foreach (array_reverse((array)($e['comments'] ?? [])) as $c) {
        $isHidden = !empty($c['hidden']);
        $pending = !$isHidden && empty($c['approved']);
        $html .= '<div class="kom' . ($isHidden ? ' aus' : '') . '"><div class="small muted">' . h(substr((string)($c['time'] ?? ''), 0, 16)) . ' · '
            . h(($c['name'] ?? '') ?: 'ohne Namen') . (($c['role'] ?? '') ? ' · ' . h($c['role']) : '')
            . ($isHidden ? ' · <b>ausgeblendet</b>' : ($pending ? ' · <b>wartet auf Freigabe</b>' : '')) . '</div>'
            . '<p style="white-space:pre-wrap;margin:4px 0 8px">' . h((string)($c['text'] ?? '')) . '</p>'
            . ($pending ? $button('approve', 'Freigeben', (string)$key, (string)$c['id']) : '')
            . ($isHidden ? $button('show', 'Wieder zeigen', (string)$key, (string)$c['id']) : $button('hide', 'Ausblenden', (string)$key, (string)$c['id']))
            . $button('delete', 'Löschen', (string)$key, (string)$c['id']) . '</div>';
    }
    $html .= '</div>';
}
page('Bewertungen', $html);
