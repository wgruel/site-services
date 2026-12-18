<?php
/**
 * Shared functions for status.php and admin.php. Only included, never called directly.
 * Compatible with PHP 7.4 or later.
 */
declare(strict_types=1);

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

// Path to the configuration file: adjust here or set the environment variable MENU_CONFIG.
// Default: protected sub folder next to the script folder, e.g. <web>/teaching-tools/shared/menu/ → <web>/teaching-tools/config/.
// If the file is inside the web root, its folder (or a folder above it) must contain an .htaccess with "Require all denied";
// otherwise the script refuses to run. A folder outside the web root works as well.
const MENU_CONFIG_PATH = __DIR__ . '/../../config/menu-config.php';
const MENU_STATES = ['on', 'link', 'off'];

// Older versions used German names. They are still accepted so an existing setup keeps working.
const MENU_LEGACY_STATES = ['an' => 'on', 'aus' => 'off'];
const MENU_LEGACY_CONFIG = [
    'passwort_hash' => 'password_hash',
    'katalog_url' => 'catalog_url',
    'seite_url' => 'site_url',
    'datenordner' => 'data_dir',
    'sitzung_minuten' => 'session_minutes',
    'salz' => 'salt',
];
// Old menu keys (see docs/routes.js): top level and sub sections.
const MENU_LEGACY_KEYS = [
    'kurs' => 'course', 'finden' => 'find', 'baukasten' => 'builder', 'bibliothek' => 'library',
    'methoden' => 'methods', 'konzepte' => 'concepts', 'prinzipien' => 'principles',
    'experimente' => 'experiments', 'erkunden' => 'explore', 'ideen' => 'ideas',
    'ros-spielplatz' => 'ros-playground',
];
const MENU_LEGACY_SUBS = [
    'visual' => [
        'uebersicht' => 'overview', 'roentgen' => 'xray', 'stapel' => 'stack', 'netz' => 'network',
        'galaxie' => 'galaxy', 'pfade' => 'paths', 'lektionsweg' => 'lesson-path', 'buendel' => 'bundle',
        'kette' => 'flow',
    ],
    'explore' => [
        'kompass' => 'compass', 'leinwand' => 'canvas', 'ubahn' => 'metro', 'stadt' => 'city',
        'nebel' => 'fog', 'sprung' => 'leap', 'liste' => 'list',
    ],
];

/** str_starts_with() for PHP 7.4 (the server still runs it). */
function menu_starts_with(string $haystack, string $needle): bool
{
    return substr($haystack, 0, strlen($needle)) === $needle;
}

/** Current name of a state ('an' → 'on'); null if unknown. */
function menu_state($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = MENU_LEGACY_STATES[$value] ?? $value;
    return in_array($value, MENU_STATES, true) ? $value : null;
}

/** Current name of a menu key ('erkunden/kompass' → 'explore/compass'). */
function menu_key(string $key): string
{
    $parts = explode('/', $key, 2);
    $parts[0] = MENU_LEGACY_KEYS[$parts[0]] ?? $parts[0];
    if (isset($parts[1])) {
        $parts[1] = MENU_LEGACY_SUBS[$parts[0]][$parts[1]] ?? $parts[1];
    }
    return implode('/', $parts);
}

/** true if $path could be fetched by a browser: inside the web root and not blocked by an .htaccess. */
function menu_in_web_root(string $path): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $real = realpath($path);
    if (!$root || !$real || !menu_starts_with($real . '/', rtrim($root, '/') . '/')) {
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

/** Load the configuration; null if it is missing, incomplete or inside the web root. */
function menu_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $path = getenv('MENU_CONFIG') ?: MENU_CONFIG_PATH;
    if (!is_file($path) || menu_in_web_root($path)) {
        return $cfg = null;
    }
    $c = require $path;
    if (!is_array($c)) {
        return $cfg = null;
    }
    foreach (MENU_LEGACY_CONFIG as $old => $new) {
        if (!array_key_exists($new, $c) && array_key_exists($old, $c)) {
            $c[$new] = $c[$old];
        }
    }
    if (empty($c['data_dir'])) {
        return $cfg = null;
    }
    if (!is_dir($c['data_dir'])) {
        @mkdir($c['data_dir'], 0700, true);
    }
    if (!is_dir($c['data_dir']) || menu_in_web_root($c['data_dir'])) {
        return $cfg = null;
    }
    return $cfg = $c;
}

function menu_file(array $cfg, string $name): string
{
    return rtrim($cfg['data_dir'], '/') . '/' . $name;
}

function menu_read_json(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $d = json_decode((string)file_get_contents($path), true);
    return is_array($d) ? $d : null;
}

/** Write atomically (temporary file, then rename) so status.php never reads half a file. */
function menu_write_json(string $path, array $data): bool
{
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
    if ($ok) {
        @chmod($tmp, 0600);
        $ok = rename($tmp, $path);
    }
    if (!$ok) {
        @unlink($tmp);
    }
    return $ok;
}

/** Stored settings, with old key and state names converted to the current ones. */
function menu_read_status(array $cfg): array
{
    $d = menu_read_json(menu_file($cfg, 'status.json')) ?? [];
    $status = [];
    foreach ((array)($d['status'] ?? []) as $k => $v) {
        $state = menu_state($v);
        if (is_string($k) && preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)?$~', $k) && $state) {
            $status[menu_key($k)] = $state;
        }
    }
    return ['version' => 2, 'changed' => (string)($d['changed'] ?? $d['geaendert'] ?? ''), 'status' => (object)$status];
}
