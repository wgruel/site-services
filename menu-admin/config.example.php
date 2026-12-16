<?php
/*
 * Vorlage für menu-config.php. Die echte Datei gehört AUSSERHALB des Web-Verzeichnisses,
 * standardmäßig nach /config/menu-config.php (zwei Ebenen über /httpdocs/_menu/),
 * oder Pfad über die Umgebungsvariable MENU_CONFIG bzw. MENU_CONFIG_PFAD in _gemeinsam.php.
 * Nicht ins Repository einchecken.
 */
return [
    // Leer lassen: admin.php zeigt dann ein Formular, das den Hash erzeugt. Diesen hier eintragen.
    'passwort_hash'   => '',
    // Liste der Menüpunkte mit Standardwerten (aus dem Repository, nach jedem Merge aktuell)
    'katalog_url'     => 'https://learning-fair.github.io/knowledge-map/menu.json',
    // Für den Knopf „Seite öffnen“
    'seite_url'       => 'https://learning-fair.github.io/knowledge-map/',
    // Seiten, die status.php lesen dürfen (CORS)
    'origins'         => ['https://learning-fair.github.io'],
    // Ordner für status.json, Änderungsprotokoll und Anmeldesperre; außerhalb des Web-Verzeichnisses
    'datenordner'     => __DIR__ . '/menu-daten',
    // Abmeldung nach so vielen Minuten ohne Aktion
    'sitzung_minuten' => 60,
    // Zufällige Zeichenkette; damit werden IP-Adressen für die Anmeldesperre gehasht
    'salz'            => 'HIER_EINE_ZUFAELLIGE_ZEICHENKETTE',
];
