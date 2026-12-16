<?php
/**
 * Gemeinsame Funktionen für status.php und admin.php. Wird nur eingebunden, nie direkt aufgerufen.
 */
declare(strict_types=1);

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

// Pfad zur Konfigurationsdatei: hier anpassen oder Umgebungsvariable MENU_CONFIG setzen.
// Standard für Plesk: /httpdocs/_menu/ → /config/menu-config.php
const MENU_CONFIG_PFAD = __DIR__ . '/../../config/menu-config.php';
const MENU_STATI = ['an', 'link', 'aus'];

/** true, wenn $pfad innerhalb des Web-Verzeichnisses liegt (dort wäre er abrufbar). */
function menu_im_web(string $pfad): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $echt = realpath($pfad);
    return $root && $echt && str_starts_with($echt . '/', rtrim($root, '/') . '/');
}

/** Konfiguration laden; null, wenn sie fehlt, unvollständig ist oder im Web-Verzeichnis liegt. */
function menu_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $pfad = getenv('MENU_CONFIG') ?: MENU_CONFIG_PFAD;
    if (!is_file($pfad) || menu_im_web($pfad)) {
        return $cfg = null;
    }
    $c = require $pfad;
    if (!is_array($c) || empty($c['datenordner'])) {
        return $cfg = null;
    }
    if (!is_dir($c['datenordner'])) {
        @mkdir($c['datenordner'], 0700, true);
    }
    if (!is_dir($c['datenordner']) || menu_im_web($c['datenordner'])) {
        return $cfg = null;
    }
    return $cfg = $c;
}

function menu_datei(array $cfg, string $name): string
{
    return rtrim($cfg['datenordner'], '/') . '/' . $name;
}

function menu_json_lesen(string $pfad): ?array
{
    if (!is_file($pfad)) {
        return null;
    }
    $d = json_decode((string)file_get_contents($pfad), true);
    return is_array($d) ? $d : null;
}

/** Atomar schreiben (erst Hilfsdatei, dann umbenennen), damit status.php nie eine halbe Datei liest. */
function menu_json_schreiben(string $pfad, array $daten): bool
{
    $tmp = $pfad . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = file_put_contents($tmp, json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
    if ($ok) {
        @chmod($tmp, 0600);
        $ok = rename($tmp, $pfad);
    }
    if (!$ok) {
        @unlink($tmp);
    }
    return $ok;
}

function menu_status_lesen(array $cfg): array
{
    $d = menu_json_lesen(menu_datei($cfg, 'status.json')) ?? [];
    $status = [];
    foreach ((array)($d['status'] ?? []) as $k => $v) {
        if (is_string($k) && preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)?$~', $k) && in_array($v, MENU_STATI, true)) {
            $status[$k] = $v;
        }
    }
    return ['version' => 1, 'geaendert' => (string)($d['geaendert'] ?? ''), 'status' => (object)$status];
}
