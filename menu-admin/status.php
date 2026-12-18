<?php
/**
 * Menu status (public, read only): returns the settings saved in the admin tool as JSON.
 * The Knowledge Map fetches this address on load (docs/menu.js, constant MENU_URL).
 *
 * Response: 200 {"version":2,"changed":"…","status":{"find":"off","visual/netz":"link",…}}
 * Only items that differ from the default in menu.json are included.
 */
declare(strict_types=1);

require __DIR__ . '/_common.php';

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
    echo '{"error":"Not set up."}';
    exit;
}
echo json_encode(menu_read_status($cfg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
