# Community-Workshops

Workshops, die Lehrende im [Workshop-Builder](https://learning-fair.github.io/learning-tools/#/builder) gebaut und mit der Community geteilt haben. Freigegebene Workshops erscheinen im Builder unter **Community** und lassen sich dort als eigene Kopie übernehmen.

Alle Workshops stehen unter [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/deed.de). Wer einreicht, stimmt dem zu.

## So funktioniert es

1. **Einreichen:** Im Builder unter „Speichern und mehr“ oder in der Bibliothek auf **Mit der Community teilen** klicken. Ein GitHub-Konto ist nicht nötig. Das Relay auf hdmy.de ([wgruel/site-services](https://github.com/wgruel/site-services), `community-share/`) legt hier ein Issue mit dem Label `einreichung` an. Es enthält eine lesbare Kurzfassung und den Workshop als JSON.
2. **Moderieren:** Moderierende prüfen das Issue, stellen bei Bedarf Rückfragen in den Kommentaren und können Titel und Beschreibung im JSON-Block unter `community` korrigieren.
3. **Veröffentlichen:** Das Label `freigegeben` setzen. Die Action [Publish workshop](.github/workflows/publish.yml) legt den Workshop als `workshops/<Issue-Nr>-<titel>.json` ab, aktualisiert `gallery.json`, kommentiert das Issue und schließt es. Nach wenigen Minuten (Cache von GitHub) steht er in der Galerie.
4. **Ablehnen:** Issue ohne Label schließen, am besten mit einer kurzen Begründung.
5. **Zurückziehen:** Die Datei in `workshops/` löschen. Die Action baut `gallery.json` dann neu.

## Moderierende

Moderieren kann, wer im Repository mindestens die Rolle **Triage** hat (Labels setzen und Issues schließen). Neue Moderierende fügt eine Person mit Admin-Rechten unter *Settings → Collaborators and teams* hinzu.

### Checkliste für die Freigabe

- [ ] Der Workshop ist vollständig: Ziel, mehrere Bausteine, plausible Zeiten.
- [ ] Titel und Beschreibung sind verständlich und enthalten keine persönlichen Daten (Namen von Lernenden, Schule mit Klasse o. Ä.).
- [ ] Kein Werbe-, Spam- oder unangemessener Inhalt.
- [ ] Ein Name im Feld „Von“ ist in Ordnung oder wurde vor der Freigabe entfernt.

## Einrichtung (einmalig)

1. Labels anlegen: `einreichung` (neue Einreichung) und `freigegeben` (veröffentlichen).
2. *Settings → Actions → General → Workflow permissions:* „Read and write permissions“.
3. Fine-grained Token für das Relay: Resource owner `learning-fair`, nur dieses Repository, Issues: Read and write. Er kommt in `community-config.php` auf dem Server (siehe site-services).

## Dateien

```
gallery.json           Liste aller freigegebenen Workshops (liest der Builder)
workshops/*.json       ein Workshop je Datei, Format "teaching-unit" 1.x wie der JSON-Export des Builders
scripts/publish.mjs    legt freigegebene Workshops ab und baut gallery.json (ohne Abhängigkeiten)
```

Lokal prüfen: `node scripts/publish.mjs` baut `gallery.json` aus `workshops/` neu.
