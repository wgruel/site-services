<?php
/**
 * Shared helpers for rating.php and admin.php. Included only, never called directly.
 */
declare(strict_types=1);

// PHP 7.4 compatibility (str_starts_with exists only from PHP 8.0 on)
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

// Path to the config file: change it here or set the environment variable RATING_CONFIG.
// Default: protected sub folder next to the script folder, e.g. <web>/teaching-tools/shared/rating/ → <web>/teaching-tools/config/.
// If the file is inside the web root, its folder (or a folder above it) must contain an .htaccess with "Require all denied";
// otherwise the script refuses to run. A folder outside the web root works as well.
const RATING_CONFIG_PATH = __DIR__ . '/../../config/rating-config.php';
// Allowed keys of a visualisation, e.g. "visual/netz", "erkunden/nebel", "proto/context-map", "konzept/k8"
const RT_KEY_PATTERN = '~^[a-z0-9-]{1,40}(/[a-z0-9-]{1,40})?$~';

/** true if $path could be fetched by a browser: inside the web root and not blocked by an .htaccess. */
function rt_is_public(string $path): bool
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

/** Load the config; null if it is missing, incomplete or publicly reachable. */
function rt_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $path = getenv('RATING_CONFIG') ?: RATING_CONFIG_PATH;
    if (!is_file($path) || rt_is_public($path)) {
        return $cfg = null;
    }
    $c = require $path;
    if (!is_array($c) || empty($c['data_dir'])) {
        return $cfg = null;
    }
    if (!is_dir($c['data_dir'])) {
        @mkdir($c['data_dir'], 0700, true);
    }
    if (!is_dir($c['data_dir']) || rt_is_public($c['data_dir'])) {
        return $cfg = null;
    }
    return $cfg = $c;
}

function rt_file(array $cfg, string $name): string
{
    return rtrim($cfg['data_dir'], '/') . '/' . $name;
}

function rt_read_json(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

/** Write atomically (temp file first, then rename). */
function rt_write_json(string $path, array $data): bool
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

/**
 * Read, modify and write under an exclusive lock so that concurrent ratings do not overwrite each other.
 * $fn receives the data by reference and returns false if nothing should be written.
 */
function rt_update(array $cfg, callable $fn)
{
    $lock = fopen(rt_file($cfg, 'ratings.lock'), 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        return null;
    }
    try {
        $path = rt_file($cfg, 'ratings.json');
        $data = rt_read_json($path) ?? ['version' => 1, 'entries' => []];
        $result = $fn($data);
        if ($result !== false) {
            rt_write_json($path, $data);
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Public view: per key the count, mean, distribution and visible comments (without browser ids). */
function rt_public(array $data, bool $approval): array
{
    $out = [];
    foreach ((array)($data['entries'] ?? []) as $key => $e) {
        $stars = array_values(array_map('intval', (array)($e['stars'] ?? [])));
        $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($stars as $s) {
            if (isset($dist[$s])) {
                $dist[$s]++;
            }
        }
        $comments = [];
        foreach ((array)($e['comments'] ?? []) as $c) {
            $visible = empty($c['hidden']) && (!$approval || !empty($c['approved']));
            if ($visible) {
                $comments[] = ['id' => (string)$c['id'], 'text' => (string)$c['text'], 'name' => (string)($c['name'] ?? ''), 'role' => (string)($c['role'] ?? ''), 'time' => (string)$c['time']];
            }
        }
        $n = count($stars);
        $out[$key] = ['n' => $n, 'mean' => $n ? round(array_sum($stars) / $n, 2) : null, 'distribution' => $dist, 'comments' => array_reverse($comments)];
    }
    return $out;
}
