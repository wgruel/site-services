# Bewertungen und Kommentare (PHP)

Speichert die Sterne und Kommentare der Seite **Visualisierungs-Experimente** (`docs/explorer/experiments.js`) auf Ihrem eigenen Server. Aufgebaut wie das Menü-Admin: ein öffentliches Skript, ein Admin-Tool mit Passwort, Konfiguration und Daten außerhalb des Web-Verzeichnisses.

## Warum ein eigener Speicher und nicht GitHub-Issues?

- Bewertungen müssen **gezählt und gemittelt** und auf der Seite **angezeigt** werden. Issues lassen sich aus dem Browser nur mit Token oder über die öffentliche API mit 60 Abrufen pro Stunde lesen.
- Jede Sternvergabe als Issue würde das Repository mit Hunderten kleiner Issues füllen.
- Eine erneute Bewertung soll die alte **ersetzen**. Das geht nur mit einem eigenen Speicher.

Ausführliches Feedback zu einer Seite geht weiterhin über den Feedback-Button (Feedback-Relay → Issue).

## So greift alles ineinander

```
docs/explorer/experiments.js   lädt beim Öffnen GET rating.php (Mittelwerte und sichtbare Kommentare)
        │  sendet Sterne / Kommentar per POST
        ▼
…/teaching-tools/shared/rating/rating.php   öffentlich, CORS nur für die Seite, Begrenzung je Absender
        │  schreibt (mit Dateisperre)
        ▼
<außerhalb des Web-Verzeichnisses>/rating-data/ratings.json
        ▲  liest, moderiert
…/teaching-tools/shared/rating/admin.php       mit Passwort: Kommentare freigeben, ausblenden, löschen; CSV
```

- **Fällt der Server aus**, zeigt die Seite einen Hinweis. Sterne und Kommentare merkt sich der Browser und sendet sie beim nächsten Besuch.
- **Eine Bewertung je Browser und Visualisierung:** Der Browser schickt eine zufällige Kennung mit. Gespeichert wird nur ihr Hash; eine neue Bewertung ersetzt die alte.
- **Kommentare** erscheinen sofort und lassen sich im Admin ausblenden. Mit `'approval_required' => true` erscheinen sie erst nach Freigabe.

Ohne Anpassung sucht das Skript die Konfiguration im geschützten Ordner `config/` zwei Ebenen über dem Skript (`<Web>/teaching-tools/config/rating-config.php`). Liegt sie im Web-Verzeichnis, muss dieser Ordner eine `.htaccess` mit `Require all denied` haben (Vorlage: `server/config/.htaccess`), sonst verweigert das Skript den Dienst.

## Einrichten auf hdmy.de (vorläufig, wie das Feedback-Relay)

Voraussetzung: PHP ab 7.4, HTTPS. Später zieht der Speicher auf den VServer um; dann nur die Schritte wiederholen und `RATING_URL` ändern. Die Daten aus `ratings.json` lassen sich einfach mitnehmen.

**Hochladen:**

```
<Web>/teaching-tools/config/.htaccess                ← aus server/config/.htaccess, sperrt den Ordner
<Web>/teaching-tools/config/rating-config.php     ← aus config.example.php
<Web>/teaching-tools/config/rating-data/         ← legt das Skript selbst an
<Web>/teaching-tools/shared/rating/rating.php         ← öffentlich, nimmt Sterne und Feedback an
<Web>/teaching-tools/shared/rating/admin.php             ← Moderation mit Passwort
<Web>/teaching-tools/shared/rating/_common.php        ← wird nur eingebunden
```

1. **Geschützter Ordner:** `teaching-tools/config/` anlegen und `server/config/.htaccess` hineinlegen. Prüfen: eine Testdatei `config/test.txt` hochladen und `https://www.hdmy.de/teaching-tools/config/test.txt` aufrufen. Es muss „403 Forbidden“ kommen; danach die Testdatei löschen. Kommt der Text, liefert der Webserver statische Dateien an der `.htaccess` vorbei aus (bei Plesk mit nginx möglich); dann bitte melden.
2. **Konfiguration:** `config.example.php` als `config/rating-config.php` speichern, ein zufälliges `salt` eintragen, `password_hash` vorerst leer lassen, `origins` bleibt `https://learning-fair.github.io`. Ein anderer Ort geht über `RATING_CONFIG_PATH` oben in `_common.php`.
3. **Passwort:** `https://www.hdmy.de/teaching-tools/shared/rating/admin.php` aufrufen und den angezeigten Hash bei `password_hash` eintragen. Sie können auch den Hash aus `menu-config.php` übernehmen, dann gilt dasselbe Passwort.
4. **Test:** `https://www.hdmy.de/teaching-tools/shared/rating/rating.php` liefert `{"version":1,"approval":false,"entries":{}}`. Danach auf der Seite „Visualisierungs-Experimente“ einen Stern vergeben; die Zahl unter den Sternen sollte sich ändern.

Die Adresse steht in `docs/explorer/experiments.js` (`RATING_URL`). Liegt der Ordner woanders, dort anpassen.

## Schnittstelle

```
GET  rating.php
  ← {"version":1,"approval":false,"entries":{"visual/netz":{"n":3,"mean":4.33,"distribution":{"1":0,…},"comments":[{"id":"…","text":"…","name":"…","role":"Lehrende","time":"…"}]}}}

POST rating.php   Content-Type: application/json
  {"key":"visual/netz","id":"<16–64 Zeichen>","stars":1-5,"comment":"…","name":"…","role":"Lehrende|Lernende|Andere","website":""}
  ← 200 {"ok":true,"approval":false,"entry":{…}}   oder 4xx {"error":"…"} (403 falsche Herkunft, 429 zu viele Rückmeldungen)
```

Schlüssel: `visual/<sicht>`, `erkunden/<variante>`, `graph`, `proto/<prototyp>`, `konzept/<k5…>`.

## Sicherheit und Datenschutz

- Konfiguration und Datenordner im per `.htaccess` gesperrten Ordner `config/` oder außerhalb des Web-Verzeichnisses; das Skript verweigert sonst den Dienst.
- Nur die eigene Seite darf senden (Herkunftsprüfung), höchstens 30 Rückmeldungen je Stunde und Absender, 1000 je Tag (einstellbar), Honigtopf-Feld gegen Bots.
- Keine E-Mail-Adressen. IP-Adressen nur gehasht für die Begrenzung, nach 24 Stunden verworfen. Browser-Kennungen nur gehasht.
- Kommentare werden als reiner Text gespeichert und auf der Seite als Text angezeigt (kein HTML).
- Admin: Passwort nur als Hash, Sitzung mit `HttpOnly`, `Secure`, `SameSite=Strict`, CSRF-Token, Sperre nach 5 Fehlversuchen, Protokoll in `moderation.log`.

## Dateien im Datenordner

| Datei | Inhalt |
| --- | --- |
| `ratings.json` | Sterne (je Browser-Hash) und Kommentare je Visualisierung |
| `rate-limit.json` | gehashte Absender mit Zeit, nur die letzten 24 Stunden |
| `login-attempts.json` | Fehlversuche beim Admin-Login |
| `moderation.log` | Zeit und Art jeder Moderation |
