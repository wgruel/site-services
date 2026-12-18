<?php
/*
 * Vorlage für feedback-config.php. Die echte Datei gehört in den per .htaccess gesperrten Ordner teaching-tools/config/ (oder außerhalb des Web-Verzeichnisses),
 * Anderer Ort: CONFIG_PFAD in feedback.php oder Umgebungsvariable FEEDBACK_CONFIG.
 * Nie ins Repository einchecken: Sie enthält die Tokens.
 *
 * Je Ziel ein eigener fein begrenzter Token (Fine-grained personal access token), weil ein solcher
 * Token nur für Repositories EINES Besitzers gilt (Organisation learning-fair bzw. Konto wgruel).
 * Rechte: Repository access → „Only select repositories“ → nur das eine Repository;
 *         Repository permissions → Issues: „Read and write“ (Metadata: Read-only wird automatisch gesetzt).
 *         Sonst nichts.
 */
return [
    'ziele' => [
        'knowledge-map' => [
            'repo'    => 'learning-fair/knowledge-map',
            'token'   => 'github_pat_HIER_EINTRAGEN',
            'origins' => ['https://learning-fair.github.io'],
        ],
        'it2' => [
            'repo'    => 'wgruel/it2',
            'token'   => 'github_pat_HIER_EINTRAGEN',
            'origins' => ['https://wgruel.github.io'],
        ],
    ],
    'label'            => 'feedback',
    // Ordner für Begrenzung und E-Mail-Adressen; außerhalb des Web-Verzeichnisses, nur für PHP schreibbar
    'datenordner'      => __DIR__ . '/feedback-daten',
    'limit_pro_stunde' => 5,     // je Absender (IP, nur als Hash gespeichert, 24 Stunden lang)
    'limit_pro_tag'    => 100,   // für alle zusammen
    'salz'             => 'HIER_EINE_ZUFAELLIGE_ZEICHENKETTE',
    'mail_an'          => '',    // optional: Adresse für eine kurze Benachrichtigung je Feedback (PHP mail())
];
