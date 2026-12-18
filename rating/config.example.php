<?php
/*
 * Template for rating-config.php. Put the real file into the folder teaching-tools/config/, which is locked
 * by an .htaccess (or outside the web root), next to feedback-config.php of the feedback relay.
 * Other location: RATING_CONFIG_PATH in _common.php or the environment variable RATING_CONFIG.
 * Never commit it to the repository.
 */
return [
    // Leave empty: admin.php then shows a form that creates the hash. Paste it here.
    // You may also reuse the hash from the menu admin.
    'password_hash'     => '',
    // Sites allowed to read and send ratings (CORS and origin check)
    'origins'           => ['https://learning-fair.github.io'],
    // Folder for ratings.json, rate limit and login lock; inside the locked config folder or outside the web root
    'data_dir'          => __DIR__ . '/rating-data',
    // false = comments appear at once (can be hidden in the admin); true = only after approval in the admin
    'approval_required' => false,
    // Limit per sender and hour, and in total per day
    'max_per_hour'      => 30,
    'max_per_day'       => 1000,
    // Log out after this many minutes without activity
    'session_minutes'   => 60,
    // Random string used to hash IP addresses and browser ids
    'salt'              => 'PUT_A_RANDOM_STRING_HERE',
];
