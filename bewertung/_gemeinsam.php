<?php
/**
 * Gemeinsame Funktionen für bewertung.php und admin.php. Wird nur eingebunden, nie direkt aufgerufen.
 */
declare(strict_types=1);

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

// Pfad zur Konfigurationsdatei: hier anpassen oder Umgebungsvariable BEWERTUNG_CONFIG setzen.
// Standard: geschützter Unterordner neben dem Skriptordner, z. B. <Web>/teaching-tools/bewertung/ → <Web>/teaching-tools/config/.
// Liegt die Datei im Web-Verzeichnis, muss ihr Ordner (oder ein Ordner darüber) eine .htaccess mit „Require all denied“ haben;
// sonst verweigert das Skript den Dienst. Ein Ordner außerhalb des Web-Verzeichnisses geht ebenfalls.
const BEWERTUNG_CONFIG_PFAD = __DIR__ . '/../config/bewertung-config.php';
// Erlaubte Schlüssel einer Visualisierung, z. B. "visual/netz", "erkunden/nebel", "proto/context-map", "konzept/k8"
const BW_KEY_MUSTER = '~^[a-z0-9-]{1,40}(/[a-z0-9-]{1,40})?$~';

/** true, wenn $pfad per Browser abrufbar wäre: im Web-Verzeichnis und ohne sperrende .htaccess. */
function bw_im_web(string $pfad): bool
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

/** Konfiguration laden; null, wenn sie fehlt, unvollständig ist oder im Web-Verzeichnis liegt. */
function bw_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $pfad = getenv('BEWERTUNG_CONFIG') ?: BEWERTUNG_CONFIG_PFAD;
    if (!is_file($pfad) || bw_im_web($pfad)) {
        return $cfg = null;
    }
    $c = require $pfad;
    if (!is_array($c) || empty($c['datenordner'])) {
        return $cfg = null;
    }
    if (!is_dir($c['datenordner'])) {
        @mkdir($c['datenordner'], 0700, true);
    }
    if (!is_dir($c['datenordner']) || bw_im_web($c['datenordner'])) {
        return $cfg = null;
    }
    return $cfg = $c;
}

function bw_datei(array $cfg, string $name): string
{
    return rtrim($cfg['datenordner'], '/') . '/' . $name;
}

function bw_json_lesen(string $pfad): ?array
{
    if (!is_file($pfad)) {
        return null;
    }
    $d = json_decode((string)file_get_contents($pfad), true);
    return is_array($d) ? $d : null;
}

/** Atomar schreiben (erst Hilfsdatei, dann umbenennen). */
function bw_json_schreiben(string $pfad, array $daten): bool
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

/**
 * Lesen, ändern, schreiben unter einer exklusiven Sperre, damit gleichzeitige Bewertungen nichts überschreiben.
 * $fn bekommt die Daten als Referenz und gibt false zurück, wenn nichts geschrieben werden soll.
 */
function bw_aendern(array $cfg, callable $fn): mixed
{
    $sperre = fopen(bw_datei($cfg, 'bewertungen.lock'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX)) {
        return null;
    }
    try {
        $pfad = bw_datei($cfg, 'bewertungen.json');
        $d = bw_json_lesen($pfad) ?? ['version' => 1, 'eintraege' => []];
        $erg = $fn($d);
        if ($erg !== false) {
            bw_json_schreiben($pfad, $d);
        }
        return $erg;
    } finally {
        flock($sperre, LOCK_UN);
        fclose($sperre);
    }
}

/** Öffentliche Sicht: je Schlüssel Anzahl, Mittelwert, Verteilung und sichtbare Kommentare (ohne Kennungen). */
function bw_oeffentlich(array $d, bool $freigabe): array
{
    $aus = [];
    foreach ((array)($d['eintraege'] ?? []) as $key => $e) {
        $sterne = array_values(array_map('intval', (array)($e['sterne'] ?? [])));
        $vert = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($sterne as $s) {
            if (isset($vert[$s])) {
                $vert[$s]++;
            }
        }
        $kom = [];
        foreach ((array)($e['kommentare'] ?? []) as $k) {
            $sichtbar = empty($k['versteckt']) && (!$freigabe || !empty($k['frei']));
            if ($sichtbar) {
                $kom[] = ['id' => (string)$k['id'], 'text' => (string)$k['text'], 'name' => (string)($k['name'] ?? ''), 'rolle' => (string)($k['rolle'] ?? ''), 'zeit' => (string)$k['zeit']];
            }
        }
        $n = count($sterne);
        $aus[$key] = ['n' => $n, 'mittel' => $n ? round(array_sum($sterne) / $n, 2) : null, 'verteilung' => $vert, 'kommentare' => array_reverse($kom)];
    }
    return $aus;
}
