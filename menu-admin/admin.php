<?php
/**
 * Menu admin: switch the menu items of the Knowledge Map on and off.
 *
 * - Login with a password (stored only as a hash in the configuration outside the web root).
 * - The list of menu items and their defaults come from menu.json of the published site
 *   (configuration: catalog_url). New menu items therefore appear here automatically after the next merge.
 * - Only deviations from the default are saved, in status.json in the data folder. status.php serves them.
 * - Every change is recorded with its time in changes.log (without IP address).
 * - Texts are English and German (?lang=en|de, otherwise the browser language).
 */
declare(strict_types=1);

require __DIR__ . '/_common.php';
date_default_timezone_set('Europe/Berlin');

const MAX_FAILED_LOGINS = 5;     // per 15 minutes and sender
const LOCKOUT_SECONDS = 900;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');

// ---------- Language ----------
const GERMAN = [
    'Menu admin' => 'Menü-Admin',
    'Not set up' => 'Nicht eingerichtet',
    'Menu admin is not set up' => 'Menü-Admin ist nicht eingerichtet',
    'The configuration file is missing, incomplete or inside the web root. See the README in the repository under %s.' => 'Die Konfigurationsdatei fehlt, ist unvollständig oder liegt im Web-Verzeichnis. Siehe README im Repository unter %s.',
    'Please use at least 12 characters.' => 'Bitte mindestens 12 Zeichen verwenden.',
    'The two entries do not match.' => 'Die beiden Eingaben stimmen nicht überein.',
    'Set password' => 'Passwort festlegen',
    'No password is set in the configuration yet. Create its hash here. The password itself is not stored anywhere.' => 'In der Konfiguration ist noch kein Passwort eingetragen. Hier erzeugen Sie den Hash dafür. Das Passwort selbst wird nirgends gespeichert.',
    'Enter this line in %s at %s and reload the page:' => 'Tragen Sie diese Zeile in %s bei %s ein und laden Sie die Seite neu:',
    'New password' => 'Neues Passwort',
    'Repeat' => 'Wiederholen',
    'Create hash' => 'Hash erzeugen',
    'Expired' => 'Abgelaufen',
    'Form expired' => 'Formular abgelaufen',
    'Reload' => 'Neu laden',
    'Too many failed attempts. Please try again in 15 minutes.' => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.',
    'Wrong password.' => 'Passwort falsch.',
    'Log in' => 'Anmelden',
    'Log out' => 'Abmelden',
    'Knowledge Map · switch menu items on and off' => 'Knowledge Map · Menüpunkte ein- und ausschalten',
    'Password' => 'Passwort',
    'Default' => 'Standard',
    'Saved. The site shows the change on its next load (after about 30 seconds at most).' => 'Gespeichert. Die Seite zeigt die Änderung beim nächsten Laden (spätestens nach etwa 30 Sekunden).',
    'No change.' => 'Keine Änderung.',
    'Saving failed: the data folder is not writable.' => 'Speichern fehlgeschlagen: Der Datenordner ist nicht beschreibbar.',
    'In menu' => 'Im Menü',
    'Link only' => 'Nur per Link',
    'Off' => 'Aus',
    'Menu items' => 'Menüpunkte',
    'Menu item' => 'Menüpunkt',
    'last changed %s' => 'zuletzt geändert %s Uhr',
    'The current list of menu items could not be fetched; showing the last saved one.' => 'Die aktuelle Liste der Menüpunkte war nicht abrufbar; angezeigt wird die zuletzt gespeicherte.',
    'No menu items found. Check %s in the configuration.' => 'Keine Menüpunkte gefunden. Prüfen Sie %s in der Konfiguration.',
    '"Link only": not in the menu, but reachable via a direct link or references on the site. "Off": the site shows a notice instead. A parent item that is off also switches off its sub items. ● = differs from the default.' => '„Nur per Link“: nicht im Menü, aber über einen direkten Link oder Verweise auf der Seite erreichbar. „Aus“: Die Seite zeigt stattdessen einen Hinweis. Ein ausgeschalteter Oberpunkt schaltet seine Unterpunkte mit aus. ● = weicht vom Standard ab.',
    'Save' => 'Speichern',
    'Open site ↗' => 'Seite öffnen ↗',
    'Reset all to default' => 'Alles auf Standard',
    'English' => 'English',
    'Deutsch' => 'Deutsch',
];

function detect_language(): string
{
    $asked = (string)($_GET['lang'] ?? '');
    if (in_array($asked, ['de', 'en'], true)) {
        setcookie('menuadmin_lang', $asked, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Strict', 'httponly' => true]);
        return $asked;
    }
    $saved = (string)($_COOKIE['menuadmin_lang'] ?? '');
    if (in_array($saved, ['de', 'en'], true)) {
        return $saved;
    }
    return menu_starts_with(strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')), 'de') ? 'de' : 'en';
}
$LANG = detect_language();

/** Translate an English text into the current language; %s placeholders are filled with the arguments. */
function t(string $text, string ...$args): string
{
    global $LANG;
    $out = $LANG === 'de' ? (GERMAN[$text] ?? $text) : $text;
    return $args ? sprintf($out, ...$args) : $out;
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page(string $title, string $body): void
{
    global $LANG;
    $other = $LANG === 'de' ? 'en' : 'de';
    $switch = '<p class="small" style="text-align:right;margin:0"><a href="admin.php?lang=' . $other . '">' . h(t($other === 'en' ? 'English' : 'Deutsch')) . '</a></p>';
    echo '<!doctype html><html lang="' . $LANG . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' · ' . h(t('Menu admin')) . '</title><style>'
        . 'body{font:16px/1.5 Inter,"Helvetica Neue",Arial,sans-serif;background:#FAFAF8;color:#1F1C19;margin:0}'
        . 'main{max-width:760px;margin:0 auto;padding:28px 18px 60px}h1{font-family:Archivo,"Arial Narrow",Arial,sans-serif;font-size:28px;margin:0 0 6px}'
        . '.muted{color:#726C65}.small{font-size:14px}.card{background:#fff;border:1px solid #E2DED7;border-radius:.6rem;padding:16px 18px;margin:16px 0}'
        . 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #EDEBE6;vertical-align:middle}'
        . 'th{font-size:13px;color:#726C65;font-weight:600}td.c{text-align:center;width:92px}tr.sub td:first-child{padding-left:28px;color:#3A3632}'
        . 'tr.diff td:first-child::after{content:" ●";color:#FF5A14}input[type=radio]{width:18px;height:18px;accent-color:#FF5A14}'
        . 'button,.btn{font:inherit;border:1.5px solid #1F1C19;background:#fff;color:#1F1C19;border-radius:.6rem;padding:8px 16px;cursor:pointer;text-decoration:none;display:inline-block}'
        . 'button.primary{background:#FF5A14;border-color:#FF5A14;color:#fff}button:hover,.btn:hover{background:#1F1C19;color:#fff}'
        . 'input[type=password]{font:inherit;padding:8px 10px;border:1px solid #CFCAC1;border-radius:.6rem;width:100%;box-sizing:border-box;margin:6px 0 12px}'
        . '.msg{padding:10px 14px;border-radius:.6rem;background:#FFE7DC;margin:12px 0}.ok{background:#E6F2E6}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}'
        . 'code{font-family:"IBM Plex Mono",monospace;font-size:13px;word-break:break-all;background:#EDEBE6;padding:2px 5px;border-radius:4px}'
        . '</style></head><body><main>' . $switch . $body . '</main></body></html>';
    exit;
}

// ---------- Configuration ----------
$cfg = menu_config();
if (!$cfg) {
    page(t('Not set up'), '<h1>' . h(t('Menu admin is not set up')) . '</h1><p>'
        . t(h('The configuration file is missing, incomplete or inside the web root. See the README in the repository under %s.'), '<code>server/menu-admin/</code>') . '</p>');
}

// ---------- Create password hash (only while none is set) ----------
if (empty($cfg['password_hash'])) {
    $hash = '';
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $p1 = (string)($_POST['p1'] ?? '');
        $p2 = (string)($_POST['p2'] ?? '');
        if (mb_strlen($p1) < 12) {
            $error = t('Please use at least 12 characters.');
        } elseif ($p1 !== $p2) {
            $error = t('The two entries do not match.');
        } else {
            $hash = password_hash($p1, PASSWORD_DEFAULT);
        }
    }
    page(t('Set password'), '<h1>' . h(t('Set password')) . '</h1>'
        . '<p class="muted">' . h(t('No password is set in the configuration yet. Create its hash here. The password itself is not stored anywhere.')) . '</p>'
        . ($error ? '<div class="msg">' . h($error) . '</div>' : '')
        . ($hash ? '<div class="card"><p>' . t(h('Enter this line in %s at %s and reload the page:'), '<code>menu-config.php</code>', '<code>password_hash</code>') . '</p><p><code>' . h($hash) . '</code></p></div>' : '')
        . '<form method="post" class="card" autocomplete="off"><label>' . h(t('New password')) . '<input type="password" name="p1" minlength="12" required autocomplete="new-password"></label>'
        . '<label>' . h(t('Repeat')) . '<input type="password" name="p2" minlength="12" required autocomplete="new-password"></label><button class="primary">' . h(t('Create hash')) . '</button></form>');
}

// ---------- Session ----------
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
$minutes = (int)($cfg['session_minutes'] ?? 60);
if (!empty($_SESSION['logged_in']) && time() - (int)($_SESSION['last_seen'] ?? 0) > $minutes * 60) {
    $_SESSION = [];
    session_regenerate_id(true);
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($isPost && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    page(t('Expired'), '<h1>' . h(t('Form expired')) . '</h1><p><a class="btn" href="admin.php">' . h(t('Reload')) . '</a></p>');
}
$action = $isPost ? (string)($_POST['action'] ?? '') : '';

// ---------- Log in / log out ----------
$lockFile = menu_file($cfg, 'login-attempts.json');
$sender = hash('sha256', ($cfg['salt'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? ''));
$attempts = array_filter(menu_read_json($lockFile) ?? [], fn($time) => is_int($time) && $time > time() - LOCKOUT_SECONDS);

if ($action === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: admin.php', true, 303);
    exit;
}

if (empty($_SESSION['logged_in'])) {
    $message = '';
    $mine = array_filter($attempts, fn($k) => menu_starts_with((string)$k, $sender), ARRAY_FILTER_USE_KEY);
    if ($action === 'login') {
        if (count($mine) >= MAX_FAILED_LOGINS) {
            $message = t('Too many failed attempts. Please try again in 15 minutes.');
        } elseif (password_verify((string)($_POST['password'] ?? ''), (string)$cfg['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            $_SESSION['last_seen'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: admin.php', true, 303);
            exit;
        } else {
            $attempts[$sender . '-' . bin2hex(random_bytes(3))] = time();
            menu_write_json($lockFile, $attempts);
            usleep(400000);
            $message = t('Wrong password.');
        }
    }
    page(t('Log in'), '<h1>' . h(t('Menu admin')) . '</h1><p class="muted">' . h(t('Knowledge Map · switch menu items on and off')) . '</p>'
        . ($message ? '<div class="msg">' . h($message) . '</div>' : '')
        . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="action" value="login">'
        . '<label>' . h(t('Password')) . '<input type="password" name="password" required autofocus autocomplete="current-password"></label><button class="primary">' . h(t('Log in')) . '</button></form>');
}
$_SESSION['last_seen'] = time();

// ---------- Catalog of menu items ----------
/** Menu items from menu.json; reads the current format (entries/children/fixed/note) and the old German one. */
function load_catalog(array $cfg): array
{
    $cache = menu_file($cfg, 'catalog.json');
    $url = (string)($cfg['catalog_url'] ?? '');
    $entriesOf = fn($d) => is_array($d) ? ($d['entries'] ?? $d['eintraege'] ?? null) : null;
    $fresh = null;
    if ($url !== '' && function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Cache-Control: no-cache']]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $d = ($code === 200 && is_string($body)) ? json_decode($body, true) : null;
        if (is_array($entriesOf($d))) {
            $fresh = $d;
            menu_write_json($cache, $d);
        }
    }
    $d = $fresh ?? menu_read_json($cache);
    $rows = [];
    $valid = fn($k) => is_string($k) && preg_match('~^[a-z0-9-]*$~', $k);
    foreach ((array)($entriesOf($d) ?? []) as $e) {
        if (!is_array($e) || !$valid($e['key'] ?? null)) {
            continue;
        }
        $fixed = !empty($e['fixed'] ?? $e['fest'] ?? false) || $e['key'] === '';
        $rows[] = ['key' => $e['key'], 'label' => (string)($e['label'] ?? $e['key']), 'default' => menu_state($e['status'] ?? 'on') ?? 'on',
            'sub' => false, 'fixed' => $fixed, 'note' => (string)($e['note'] ?? $e['hinweis'] ?? '')];
        foreach ((array)($e['children'] ?? $e['unter'] ?? []) as $c) {
            if (is_array($c) && $valid($c['key'] ?? null) && $c['key'] !== '' && !$fixed) {
                $rows[] = ['key' => $e['key'] . '/' . $c['key'], 'label' => (string)($c['label'] ?? $c['key']), 'default' => menu_state($c['status'] ?? 'on') ?? 'on',
                    'sub' => true, 'fixed' => false, 'note' => ''];
            }
        }
    }
    return ['rows' => $rows, 'fresh' => $fresh !== null];
}

$catalog = load_catalog($cfg);
$stored = menu_read_status($cfg);
$status = (array)$stored['status'];
$message = '';

// ---------- Save ----------
if ($action === 'save' || $action === 'reset') {
    $new = [];
    $input = $action === 'save' ? (array)($_POST['s'] ?? []) : [];
    foreach ($catalog['rows'] as $row) {
        if ($row['fixed']) {
            continue;
        }
        $v = menu_state($input[$row['key']] ?? $row['default']);
        if ($v && $v !== $row['default']) {
            $new[$row['key']] = $v;
        }
    }
    $data = ['version' => 2, 'changed' => gmdate('c'), 'status' => (object)$new];
    if (menu_write_json(menu_file($cfg, 'status.json'), $data)) {
        $diff = [];
        foreach (array_unique(array_merge(array_keys($status), array_keys($new))) as $k) {
            $before = $status[$k] ?? 'default';
            $after = $new[$k] ?? 'default';
            if ($before !== $after) {
                $diff[] = "$k: $before → $after";
            }
        }
        if ($diff) {
            file_put_contents(menu_file($cfg, 'changes.log'), gmdate('c') . ' ' . implode('; ', $diff) . "\n", FILE_APPEND | LOCK_EX);
        }
        $_SESSION['message'] = $diff ? 'Saved. The site shows the change on its next load (after about 30 seconds at most).' : 'No change.';
    } else {
        $_SESSION['message'] = 'Saving failed: the data folder is not writable.';
    }
    header('Location: admin.php', true, 303);
    exit;
}
if (!empty($_SESSION['message'])) {
    $message = t((string)$_SESSION['message']);
    unset($_SESSION['message']);
}

// ---------- View ----------
$names = ['on' => t('In menu'), 'link' => t('Link only'), 'off' => t('Off')];
$rowsHtml = '';
foreach ($catalog['rows'] as $row) {
    $current = $status[$row['key']] ?? $row['default'];
    $class = trim(($row['sub'] ? 'sub' : '') . ($current !== $row['default'] ? ' diff' : ''));
    $rowsHtml .= '<tr class="' . $class . '"><td>' . h($row['label']) . ($row['note'] ? ' <span class="muted small">· ' . h($row['note']) . '</span>' : '') . '</td>';
    foreach (MENU_STATES as $s) {
        $rowsHtml .= $row['fixed']
            ? '<td class="c">' . ($s === 'on' ? '✓' : '') . '</td>'
            : '<td class="c"><input type="radio" name="s[' . h($row['key']) . ']" value="' . $s . '" aria-label="' . h($row['label'] . ': ' . $names[$s]) . '"' . ($current === $s ? ' checked' : '') . '></td>';
    }
    $rowsHtml .= '</tr>';
}
$changed = $stored['changed'];
$siteUrl = (string)($cfg['site_url'] ?? '');

page(t('Menu items'), '<div class="row"><div><h1>' . h(t('Menu items')) . '</h1><p class="muted small" style="margin:0">Knowledge Map'
    . ($changed ? ' · ' . h(t('last changed %s', date($LANG === 'de' ? 'd.m.Y, H:i' : 'Y-m-d H:i', strtotime($changed)))) : '') . '</p></div>'
    . '<form method="post"><input type="hidden" name="csrf" value="' . h($csrf) . '"><button name="action" value="logout">' . h(t('Log out')) . '</button></form></div>'
    . ($message ? '<div class="msg ok">' . h($message) . '</div>' : '')
    . ($catalog['fresh'] ? '' : '<div class="msg">' . h(t('The current list of menu items could not be fetched; showing the last saved one.')) . '</div>')
    . ($catalog['rows'] ? '' : '<div class="msg">' . t(h('No menu items found. Check %s in the configuration.'), '<code>catalog_url</code>') . '</div>')
    . '<form method="post" class="card"><input type="hidden" name="csrf" value="' . h($csrf) . '">'
    . '<table><thead><tr><th>' . h(t('Menu item')) . '</th><th class="c">' . h($names['on']) . '</th><th class="c">' . h($names['link']) . '</th><th class="c">' . h($names['off']) . '</th></tr></thead><tbody>' . $rowsHtml . '</tbody></table>'
    . '<p class="small muted">' . h(t('"Link only": not in the menu, but reachable via a direct link or references on the site. "Off": the site shows a notice instead. A parent item that is off also switches off its sub items. ● = differs from the default.')) . '</p>'
    . '<div class="row"><button class="primary" name="action" value="save">' . h(t('Save')) . '</button>'
    . '<span>' . ($siteUrl ? '<a class="btn" href="' . h($siteUrl) . '" target="_blank" rel="noopener">' . h(t('Open site ↗')) . '</a> ' : '')
    . '<button name="action" value="reset">' . h(t('Reset all to default')) . '</button></span></div></form>');
