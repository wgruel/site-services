# Feedback-Relay (PHP)

Ein kleines PHP-Skript auf Ihrem eigenen Server. Es nimmt Feedback vom Feedback-Button entgegen und legt daraus direkt ein GitHub-Issue an. Wer Feedback gibt, braucht kein GitHub-Konto und verlässt die Seite nicht. Ein Skript bedient beide Seiten: die Knowledge Map (`learning-fair/knowledge-map`) und it2 (`wgruel/it2`).

## Was das Relay darf und was nicht

- **Nur anlegen:** Das Skript ruft ausschließlich „Issue anlegen“ auf (`POST /repos/{repo}/issues`). Es gibt keinen Weg, über das Relay Issues zu lesen, zu ändern, zu kommentieren, zu schließen oder zu löschen.
- **Keine Bearbeitung durch Absendende:** Die Issues werden im Namen des Token-Besitzers angelegt. Wer Feedback schickt, ist auf GitHub nicht der Autor und kann das Issue danach nicht bearbeiten. Ohne Schreibrechte im Repository ändert ohnehin niemand fremde Issues.
- **Feste Form:** Titel, Aufbau und Label (`feedback`) legt das Skript fest. Absendende können weder ein Label noch ein anderes Repository wählen. Welche Seite in welches Repository schreibt, steht nur in der Konfiguration, und die Herkunft (Origin) muss zum Ziel passen.
- **Kein Auftauchen in Lern- und Lehrplattformen:** Das Skript entschärft HTML-Kommentare (`<` wird zu `&lt;`). Damit kann Feedback nie die Markierung einer Story, eines Knotens oder eines Kurses tragen (`<!-- urban-robotics-… -->`, `<!-- it2-backlog:… -->`). Erwähnungen (`@name`) werden ebenfalls entschärft und benachrichtigen niemanden.
  - Knowledge Map: Die Issue-Sicherung und der Wissensgraph übernehmen nur Issues mit Markierung, Feedback-Issues also nie.
  - it2: Die Seite blendet Issues mit dem Label `feedback` in allen Ansichten aus.
  - Andere Plattformen, die Issues dieser Repositories lesen, sollten Issues mit dem Label `feedback` ebenfalls ausfiltern.
- **E-Mail-Adresse:** Sie kommt nicht ins Issue. Das Skript speichert sie nur in `follow-ups.csv` im Datenordner auf dem Server (Datum, Ziel, Issue-Nummer, Adresse).
- **Spam-Schutz:** verstecktes Feld (Honigtopf), Längenbegrenzung, höchstens 5 Rückmeldungen pro Stunde je Absender und 100 pro Tag insgesamt (einstellbar). IP-Adressen werden nur als Hash gespeichert und nach 24 Stunden verworfen.
- **Token:** Der Token liegt nur in der Konfigurationsdatei außerhalb des Web-Verzeichnisses. Das Skript verweigert den Dienst, wenn die Konfiguration oder der Datenordner im Web-Verzeichnis liegt.

## Einrichten (macht der Lehrende selbst)

Voraussetzung: PHP ab 7.4 mit der Erweiterung `curl` und HTTPS auf dem Server.

### 1. Zwei Tokens anlegen

Ein fein begrenzter Token (Fine-grained personal access token) gilt nur für Repositories *eines* Besitzers. Deshalb brauchen Sie zwei: einen für die Organisation `learning-fair` und einen für Ihr Konto `wgruel`.

Auf GitHub unter **Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token**:

| Feld | Token 1 (Knowledge Map) | Token 2 (it2) |
| --- | --- | --- |
| Resource owner | `learning-fair` | `wgruel` |
| Repository access | Only select repositories → `knowledge-map` | Only select repositories → `it2` |
| Repository permissions | Issues: **Read and write** | Issues: **Read and write** |
| Alles andere | keine Rechte | keine Rechte |
| Ablauf | z. B. 1 Jahr, im Kalender notieren | ebenso |

GitHub setzt dazu automatisch „Metadata: Read-only“. Mehr Rechte braucht das Relay nicht. Ein Token mit „Issues: Read and write“ könnte zwar technisch auch Issues ändern, das Skript nutzt aber nur „anlegen“, und der Token verlässt den Server nie.

Falls die Organisation `learning-fair` fein begrenzte Tokens noch nicht erlaubt oder eine Freigabe verlangt: **Organisation → Settings → Personal access tokens** öffnen, Tokens erlauben und den Antrag dann unter „Pending requests“ freigeben.

Optional: Wenn die Issues nicht unter Ihrem Namen erscheinen sollen, legen Sie die Tokens mit einem eigenen GitHub-Konto für Feedback an, das Schreibrechte in beiden Repositories hat.

### 2. Dateien auf den Server legen

Standard (wie auf hdmy.de unter `/teaching-tools/`):

```
<Web>/teaching-tools/shared/feedback/feedback.php                  ← das Skript
<Web>/teaching-tools/config/.htaccess              ← aus server/config/.htaccess, sperrt den Ordner
<Web>/teaching-tools/config/feedback-config.php    ← Konfiguration mit Tokens
<Web>/teaching-tools/config/feedback-data/        ← legt das Skript selbst an (Begrenzung, E-Mail-Adressen)
```

1. Ordner `/teaching-tools/config/` anlegen und `server/config/.htaccess` hineinlegen. Prüfen, dass eine Testdatei darin mit „403 Forbidden“ abgewiesen wird.
2. `config.example.php` als `config/feedback-config.php` speichern und ausfüllen: beide Tokens, ein zufälliges `salt` und bei Bedarf `mail_to` für eine kurze Benachrichtigung je Feedback. Rechte: `chmod 600`.
3. `feedback.php` hochladen. Ein anderer Ort für die Konfiguration geht über `CONFIG_PATH` oben im Skript oder die Umgebungsvariable `FEEDBACK_CONFIG`; ein Ordner außerhalb des Web-Verzeichnisses ist ebenfalls erlaubt. Liegt die Konfiguration im Web-Verzeichnis ohne sperrende `.htaccess`, verweigert das Skript den Dienst.

Kurzer Test im Terminal (sollte `{"error":"Nur POST.","fehler":"Nur POST."}` liefern):

```
curl https://IHR-SERVER/feedback.php
```

### 3. Adresse in beiden Seiten eintragen

- Knowledge Map: in `docs/feedback.js` die Konstante `FEEDBACK_URL` auf `https://IHR-SERVER/feedback.php` setzen.
- it2: in `docs/it2/index.html` im Feedback-Widget dieselbe Adresse bei `FEEDBACK_URL` eintragen.

Danach einmal auf jeder Seite Feedback senden. Unter den Issues mit dem Label `feedback` erscheint das neue Issue, und die Seite zeigt „Danke! Ihr Feedback ist angekommen (Nr. …)“. Fällt das Relay aus, bietet der Button automatisch den Weg über GitHub an.

## Schnittstelle

```
POST /feedback.php
Content-Type: application/json
{"target":"knowledge-map" | "it2", "context":"…", "url":"…", "email":"…", "improvement":"…", "suggestion":"…", "website":""}
```

Antwort: `200 {"number": 123}`. Bei Fehlern kommt `4xx/5xx {"error": "…"}` zurück (403 bei falscher Herkunft, 429 bei zu vielen Rückmeldungen, 502 wenn GitHub ablehnt). Fehlt `target`, leitet das Skript es aus der Herkunft ab.

Ältere Clients schicken die deutschen Feldnamen (`ziel`, `kontext`, `verbesserung`, `vorschlag`) und lesen `nummer` bzw. `fehler`. Beides funktioniert weiter: Das Skript nimmt beide Feldnamen an und liefert die alten Schlüssel zusätzlich mit. Auch eine ältere `feedback-config.php` mit deutschen Schlüsseln (`ziele`, `datenordner`, `salz`, `mail_an`, `limit_pro_stunde`, `limit_pro_tag`) wird weiter gelesen.
