# Variante: alles in learning-tools

Statt eines eigenen Repos `community-workshops` landen Einreichungen als Issues mit dem Label `einreichung` in `learning-fair/learning-tools`.

| | Eigenes Repo (Standard in PR 7) | Gleiches Repo |
| --- | --- | --- |
| Galerie liest | raw.githubusercontent.com, Repo muss öffentlich sein | `community/gallery.json` auf derselben Pages-Seite, Repo darf privat bleiben |
| Ablage freigegebener Workshops | `main` von community-workshops | Branch `gh-pages`, Ordner `community/` (main bleibt geschützt) |
| Moderierende brauchen | Triage auf community-workshops | Triage auf learning-tools (sieht auch Code-Issues; Schreibrechte auf Code sind nicht nötig) |
| Issues | getrennt | Einreichungen neben Entwicklungs-Issues, per Label filterbar |

Umstellung (klein):
1. `builder-community.js`: `REPO = "learning-fair/learning-tools"`, `RAW = "community/"`.
2. `community-publish.yml` nach `.github/workflows/`, `scripts/publish.mjs` als `scripts/community-publish.mjs`.
3. `publish-site.yml`: bei `clean-exclude` zusätzlich `community/`, sonst löscht das nächste Deployment die Galerie.
4. Relay-Konfiguration: `'repo' => 'learning-fair/learning-tools'`, Token nur für dieses Repo mit Issues: Read and write.
5. Labels `einreichung` und `freigegeben` in learning-tools anlegen.
