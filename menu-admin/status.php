<?php
/**
 * Menü-Status (öffentlich, nur lesen): liefert die im Admin-Tool gespeicherten Einstellungen als JSON.
 * Die Knowledge Map ruft diese Adresse beim Laden ab (docs/menu.js, Konstante MENU_URL).
 *
 * Antwort: 200 {"version":1,"geaendert":"…","status":{"finden":"aus","visual/netz":"link",…}}
 * Enthalten sind nur Punkte, die vom Standard in menu.json abweichen.
 */
declare(strict_types=1);

require __DIR__ . '/_gemeinsam.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$cfg = menu_config();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=30');
header('Vary: Origin');
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($cfg && $origin !== '' && in_array($origin, $cfg['origins'] ?? [], true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}
if (!$cfg) {
    http_response_code(503);
    echo '{"fehler":"Nicht eingerichtet."}';
    exit;
}
echo json_encode(menu_status_lesen($cfg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
