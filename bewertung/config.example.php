<?php
/*
 * Vorlage für bewertung-config.php. Die echte Datei gehört in den per .htaccess gesperrten Ordner teaching-tools/config/ (oder außerhalb des Web-Verzeichnisses),
 * neben feedback-config.php des Feedback-Relays. Anderer Ort: BEWERTUNG_CONFIG_PFAD in _gemeinsam.php
 * eintragen oder über die Umgebungsvariable BEWERTUNG_CONFIG setzen.
 * Nicht ins Repository einchecken.
 */
return [
    // Leer lassen: admin.php zeigt dann ein Formular, das den Hash erzeugt. Diesen hier eintragen.
    // Sie können auch denselben Hash wie im Menü-Admin verwenden.
    'passwort_hash'    => '',
    // Seiten, die Bewertungen lesen und senden dürfen (CORS und Herkunftsprüfung)
    'origins'          => ['https://learning-fair.github.io'],
    // Ordner für bewertungen.json, Begrenzung und Anmeldesperre; außerhalb des Web-Verzeichnisses
    'datenordner'      => __DIR__ . '/bewertung-daten',
    // false = Kommentare erscheinen sofort (im Admin ausblendbar); true = erst nach Freigabe im Admin
    'freigabe_noetig'  => false,
    // Begrenzung je Absender und Stunde sowie insgesamt je Tag
    'max_pro_stunde'   => 30,
    'max_pro_tag'      => 1000,
    // Abmeldung nach so vielen Minuten ohne Aktion
    'sitzung_minuten'  => 60,
    // Zufällige Zeichenkette; damit werden IP-Adressen und Browser-Kennungen gehasht
    'salz'             => 'HIER_EINE_ZUFAELLIGE_ZEICHENKETTE',
];
