<?php
/*
 * Template for menu-config.php. Put the real file into the folder teaching-tools/config/, which is locked
 * by an .htaccess (or outside the web root), next to feedback-config.php and rating-config.php.
 * Other location: MENU_CONFIG_PATH in _common.php or the environment variable MENU_CONFIG.
 * Do not commit it to the repository.
 *
 * Older configurations with German keys (passwort_hash, katalog_url, seite_url, datenordner,
 * sitzung_minuten, salz) keep working.
 */
return [
    // Leave empty: admin.php then shows a form that creates the hash. Enter it here.
    'password_hash'   => '',
    // List of menu items with defaults (from the repository, current after every merge)
    'catalog_url'     => 'https://learning-fair.github.io/knowledge-map/menu.json',
    // For the "Open site" button
    'site_url'        => 'https://learning-fair.github.io/knowledge-map/',
    // Pages allowed to read status.php (CORS)
    'origins'         => ['https://learning-fair.github.io'],
    // Folder for status.json, change log and login lockout; outside the web root
    'data_dir'        => __DIR__ . '/menu-daten',
    // Log out after this many minutes without activity
    'session_minutes' => 60,
    // Random string; used to hash IP addresses for the login lockout
    'salt'            => 'PUT_A_RANDOM_STRING_HERE',
];
