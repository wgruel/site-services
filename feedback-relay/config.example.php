<?php
/*
 * Template for feedback-config.php. Put the real file into the folder teaching-tools/config/, which is locked
 * by an .htaccess (or outside the web root).
 * Other location: CONFIG_PATH in feedback.php or the environment variable FEEDBACK_CONFIG.
 * Never commit it to the repository: it contains the tokens.
 * Older config files with German keys (ziele, datenordner, salz, mail_an, limit_pro_stunde, limit_pro_tag)
 * keep working.
 *
 * One fine-grained personal access token per target, because such a token only covers repositories
 * of ONE owner (organisation learning-fair or account wgruel).
 * Permissions: Repository access → "Only select repositories" → just that one repository;
 *              Repository permissions → Issues: "Read and write" (Metadata: read-only is set automatically).
 *              Nothing else.
 */
return [
    'targets' => [
        'knowledge-map' => [
            'repo'    => 'learning-fair/knowledge-map',
            'token'   => 'github_pat_PUT_TOKEN_HERE',
            'origins' => ['https://learning-fair.github.io'],
        ],
        'it2' => [
            'repo'    => 'wgruel/it2',
            'token'   => 'github_pat_PUT_TOKEN_HERE',
            'origins' => ['https://wgruel.github.io'],
        ],
    ],
    'label'          => 'feedback',
    // Folder for the rate limit and e-mail addresses; inside the locked config folder or outside the web root
    'data_dir'       => __DIR__ . '/feedback-data',
    'limit_per_hour' => 5,     // per sender (IP, stored only as a hash, for 24 hours)
    'limit_per_day'  => 100,   // for all senders together
    'salt'           => 'PUT_A_RANDOM_STRING_HERE',
    'mail_to'        => '',    // optional: address for a short notification per feedback (PHP mail())
];
