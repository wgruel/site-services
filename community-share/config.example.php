<?php
/*
 * Template for community-config.php. Put the real file into the folder teaching-tools/config/, which is locked
 * by an .htaccess (or outside the web root). Other location: CONFIG_PATH in share.php or the environment
 * variable COMMUNITY_CONFIG. Never commit it to the repository: it contains the token.
 *
 * Token: fine-grained personal access token, resource owner "learning-fair",
 *        Repository access → Only select repositories → knowledge-map (the token of the feedback relay works too),
 *        Repository permissions → Issues: "Read and write" (Metadata: read-only is set automatically). Nothing else.
 */
return [
    'targets' => [
        'learning-fair' => [
            'repo'    => 'learning-fair/knowledge-map',
            'token'   => 'github_pat_PUT_TOKEN_HERE',
            'origins' => ['https://learning-fair.github.io'],
        ],
    ],
    'label'          => 'einreichung',   // set on every submission
    'approve_label'  => 'freigegeben',   // only named in the issue text; moderators set it by hand
    'data_dir'       => __DIR__ . '/community-data',
    'limit_per_hour' => 3,     // per sender (IP, stored only as a hash, for 24 hours)
    'limit_per_day'  => 30,    // for all senders together
    'salt'           => 'PUT_A_RANDOM_STRING_HERE',
    'mail_to'        => '',    // optional: address for a short notification per submission
];
