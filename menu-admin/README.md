# Menü-Admin (PHP)

Ein kleines Admin-Tool auf Ihrem eigenen Server, mit dem Sie die Menüpunkte der Knowledge Map ein- und ausschalten, ohne das Repository zu ändern. Es deckt die obere Menüebene ab und zusätzlich die Unterpunkte von „Visualisierungen“ und „Erkunden“.

Je Menüpunkt gibt es drei Zustände:

| Zustand | Wirkung |
| --- | --- |
| **Im Menü** | normal sichtbar |
| **Nur per Link** | nicht im Menü, aber über direkte Links und Verweise auf der Seite erreichbar (z. B. für einen Test mit einer Gruppe) |
| **Aus** | die Seite zeigt statt des Bereichs den Hinweis „gerade nicht verfügbar“; bei Unterpunkten erscheint die Übersicht des Oberpunkts |

Ein ausgeschalteter Oberpunkt schaltet seine Unterpunkte mit aus. „Kurse“ (Startseite) bleibt immer an.

## So greift alles ineinander

```
docs/menu.json              Liste der Menüpunkte und Standardwerte (im Repository)
        │  liest admin.php (katalog_url)
        ▼
/httpdocs/_menu/admin.php   Oberfläche mit Passwort; speichert nur Abweichungen vom Standard
        │  schreibt
        ▼
/config/menu-daten/status.json
        │  liefert status.php (öffentlich, nur lesen, CORS nur für die Seite)
        ▼
docs/menu.js                lädt beim Seitenaufruf menu.json und status.php (max. 1,5 s Wartezeit)
```

- **Fällt der Server aus**, gilt der Standard aus `docs/menu.json`. Die Seite bleibt also immer benutzbar.
- **Ohne Server** lässt sich ein Menüpunkt auch direkt im Repository abschalten: in `docs/menu.json` bei `status` den Wert `an`, `link` oder `aus` eintragen.
- **Neue Menüpunkte** trägt man in `docs/menu.json` ein; nach dem Merge erscheinen sie automatisch im Admin-Tool.
- Die Seite speichert nichts im Browser. Der Abruf von `status.php` ist eine gewöhnliche Anfrage an den eigenen Server, ohne Cookies.

## Einrichten (Plesk, einmalig)

Voraussetzung: PHP ab 8.1 mit `curl`, HTTPS.

1. **Dateien hochladen** in einen neuen Ordner `/httpdocs/_menu/`: `admin.php`, `status.php`, `_gemeinsam.php`.
2. **Konfiguration:** `config.example.php` als `/config/menu-config.php` speichern (außerhalb von `/httpdocs`, wie beim Feedback-Relay). Ein zufälliges `salz` eintragen, `passwort_hash` vorerst leer lassen. Liegt die Datei woanders, oben in `_gemeinsam.php` `MENU_CONFIG_PFAD` anpassen.
3. **Passwort:** `https://learning-fair.org/_menu/admin.php` aufrufen. Solange kein Hash eingetragen ist, zeigt die Seite ein Formular, das einen Hash erzeugt. Diesen bei `passwort_hash` eintragen und die Seite neu laden. Das Passwort selbst wird nirgends gespeichert.
4. **Test:** `https://learning-fair.org/_menu/status.php` liefert `{"version":1,"geaendert":"","status":{}}`.

Die Adresse von `status.php` steht in `docs/menu.js` (`MENU_URL`). Ist der Ordner ein anderer, dort anpassen.

Optional als zweite Schicht: in Plesk unter **Websites & Domains → Passwortgeschützte Verzeichnisse** nur die Datei `admin.php` bzw. den Ordner schützen. Dann aber `status.php` in einen eigenen, ungeschützten Ordner legen, sonst kann die Seite den Status nicht lesen.

## Sicherheit

- Passwort nur als Hash (`password_hash`) in der Konfiguration außerhalb des Web-Verzeichnisses; das Skript verweigert den Dienst, wenn Konfiguration oder Datenordner im Web-Verzeichnis liegen.
- Sitzung mit `HttpOnly`-, `Secure`- und `SameSite=Strict`-Cookie, Abmeldung nach 60 Minuten ohne Aktion, CSRF-Token in jedem Formular.
- Höchstens 5 Fehlversuche je 15 Minuten und Absender (IP nur als Hash gespeichert).
- Gespeichert werden nur bekannte Menüpunkte mit den Werten `an`, `link`, `aus`. `status.php` kann nur lesen.
- Jede Änderung steht mit Zeit in `menu-daten/aenderungen.log` (ohne IP-Adresse).
- Strenge Content-Security-Policy, kein JavaScript auf der Admin-Seite, `noindex`.

## Dateien im Datenordner

| Datei | Inhalt |
| --- | --- |
| `status.json` | aktuelle Abweichungen vom Standard |
| `katalog.json` | zuletzt geladene Liste der Menüpunkte (Ersatz, wenn GitHub Pages nicht erreichbar ist) |
| `aenderungen.log` | Änderungsprotokoll |
| `anmeldung.json` | Fehlversuche der letzten 15 Minuten |
