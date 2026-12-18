# Bewertungen und Kommentare (PHP)

Speichert die Sterne und Kommentare der Seite **Visualisierungs-Experimente** (`docs/explorer/experimente.js`) auf Ihrem eigenen Server. Aufgebaut wie das Menü-Admin: ein öffentliches Skript, ein Admin-Tool mit Passwort, Konfiguration und Daten außerhalb des Web-Verzeichnisses.

## Warum ein eigener Speicher und nicht GitHub-Issues?

- Bewertungen müssen **gezählt und gemittelt** und auf der Seite **angezeigt** werden. Issues lassen sich aus dem Browser nur mit Token oder über die öffentliche API mit 60 Abrufen pro Stunde lesen.
- Jede Sternvergabe als Issue würde das Repository mit Hunderten kleiner Issues füllen.
- Eine erneute Bewertung soll die alte **ersetzen**. Das geht nur mit einem eigenen Speicher.

Ausführliches Feedback zu einer Seite geht weiterhin über den Feedback-Button (Feedback-Relay → Issue).

## So greift alles ineinander

```
docs/explorer/experimente.js   lädt beim Öffnen GET bewertung.php (Mittelwerte und sichtbare Kommentare)
        │  sendet Sterne / Kommentar per POST
        ▼
…/teaching-tools/bewertung/bewertung.php   öffentlich, CORS nur für die Seite, Begrenzung je Absender
        │  schreibt (mit Dateisperre)
        ▼
<außerhalb des Web-Verzeichnisses>/bewertung-daten/bewertungen.json
        ▲  liest, moderiert
…/teaching-tools/bewertung/admin.php       mit Passwort: Kommentare freigeben, ausblenden, löschen; CSV
```

- **Fällt der Server aus**, zeigt die Seite einen Hinweis. Sterne und Kommentare merkt sich der Browser und sendet sie beim nächsten Besuch.
- **Eine Bewertung je Browser und Visualisierung:** Der Browser schickt eine zufällige Kennung mit. Gespeichert wird nur ihr Hash; eine neue Bewertung ersetzt die alte.
- **Kommentare** erscheinen sofort und lassen sich im Admin ausblenden. Mit `'freigabe_noetig' => true` erscheinen sie erst nach Freigabe.

Ohne Anpassung sucht das Skript die Konfiguration im geschützten Unterordner `config/` neben dem Skriptordner (`<Web>/teaching-tools/config/bewertung-config.php`). Liegt sie im Web-Verzeichnis, muss dieser Ordner eine `.htaccess` mit `Require all denied` haben (Vorlage: `server/config/.htaccess`), sonst verweigert das Skript den Dienst.

## Einrichten auf hdmy.de (vorläufig, wie das Feedback-Relay)

Voraussetzung: PHP ab 8.1, HTTPS. Später zieht der Speicher auf den VServer um; dann nur die Schritte wiederholen und `BEWERTUNG_URL` ändern. Die Daten aus `bewertungen.json` lassen sich einfach mitnehmen.

**Hochladen:**

```
<Web>/teaching-tools/config/.htaccess                ← aus server/config/.htaccess, sperrt den Ordner
<Web>/teaching-tools/config/bewertung-config.php     ← aus config.example.php
<Web>/teaching-tools/config/bewertung-daten/         ← legt das Skript selbst an
<Web>/teaching-tools/bewertung/bewertung.php         ← öffentlich, nimmt Sterne und Feedback an
<Web>/teaching-tools/bewertung/admin.php             ← Moderation mit Passwort
<Web>/teaching-tools/bewertung/_gemeinsam.php        ← wird nur eingebunden
```

1. **Geschützter Ordner:** `teaching-tools/config/` anlegen und `server/config/.htaccess` hineinlegen. Prüfen: eine Testdatei `config/test.txt` hochladen und `https://www.hdmy.de/teaching-tools/config/test.txt` aufrufen. Es muss „403 Forbidden“ kommen; danach die Testdatei löschen. Kommt der Text, liefert der Webserver statische Dateien an der `.htaccess` vorbei aus (bei Plesk mit nginx möglich); dann bitte melden.
2. **Konfiguration:** `config.example.php` als `config/bewertung-config.php` speichern, ein zufälliges `salz` eintragen, `passwort_hash` vorerst leer lassen, `origins` bleibt `https://learning-fair.github.io`. Ein anderer Ort geht über `BEWERTUNG_CONFIG_PFAD` oben in `_gemeinsam.php`.
3. **Passwort:** `https://www.hdmy.de/teaching-tools/bewertung/admin.php` aufrufen und den angezeigten Hash bei `passwort_hash` eintragen. Sie können auch den Hash aus `menu-config.php` übernehmen, dann gilt dasselbe Passwort.
4. **Test:** `https://www.hdmy.de/teaching-tools/bewertung/bewertung.php` liefert `{"version":1,"freigabe":false,"eintraege":{}}`. Danach auf der Seite „Visualisierungs-Experimente“ einen Stern vergeben; die Zahl unter den Sternen sollte sich ändern.

Die Adresse steht in `docs/explorer/experimente.js` (`BEWERTUNG_URL`). Liegt der Ordner woanders, dort anpassen.

## Schnittstelle

```
GET  bewertung.php
  ← {"version":1,"freigabe":false,"eintraege":{"visual/netz":{"n":3,"mittel":4.33,"verteilung":{"1":0,…},"kommentare":[{"id":"…","text":"…","name":"…","rolle":"Lehrende","zeit":"…"}]}}}

POST bewertung.php   Content-Type: application/json
  {"key":"visual/netz","kennung":"<16–64 Zeichen>","sterne":1-5,"kommentar":"…","name":"…","rolle":"Lehrende|Lernende|Andere","website":""}
  ← 200 {"ok":true,"eintrag":{…}}   oder 4xx {"fehler":"…"} (403 falsche Herkunft, 429 zu viele Rückmeldungen)
```

Schlüssel: `visual/<sicht>`, `erkunden/<variante>`, `graph`, `proto/<prototyp>`, `konzept/<k5…>`.

## Sicherheit und Datenschutz

- Konfiguration und Datenordner außerhalb des Web-Verzeichnisses; das Skript verweigert sonst den Dienst.
- Nur die eigene Seite darf senden (Herkunftsprüfung), höchstens 30 Rückmeldungen je Stunde und Absender, 1000 je Tag (einstellbar), Honigtopf-Feld gegen Bots.
- Keine E-Mail-Adressen. IP-Adressen nur gehasht für die Begrenzung, nach 24 Stunden verworfen. Browser-Kennungen nur gehasht.
- Kommentare werden als reiner Text gespeichert und auf der Seite als Text angezeigt (kein HTML).
- Admin: Passwort nur als Hash, Sitzung mit `HttpOnly`, `Secure`, `SameSite=Strict`, CSRF-Token, Sperre nach 5 Fehlversuchen, Protokoll in `moderation.log`.

## Dateien im Datenordner

| Datei | Inhalt |
| --- | --- |
| `bewertungen.json` | Sterne (je Browser-Hash) und Kommentare je Visualisierung |
| `begrenzung.json` | gehashte Absender mit Zeit, nur die letzten 24 Stunden |
| `anmeldung.json` | Fehlversuche beim Admin-Login |
| `moderation.log` | Zeit und Art jeder Moderation |
