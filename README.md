# Server components

Shared PHP services (feedback relay, community relay, rating, menu admin) for several teaching tools. Moved with full history from `learning-fair/knowledge-map/server/` on 18.12.2026; the tools call them by URL, so nothing on the server changes.

All PHP parts run on hdmy.de under `/teaching-tools/`. Shared services that several tools use live in `shared/`; each tool gets its own area for tool-specific parts. Configs and data sit in the locked folder `config/`.

```
/teaching-tools/
├── config/                 locked by .htaccess (config/.htaccess from this repo): configs and data, never reachable by a browser
│   ├── .htaccess
│   ├── feedback-config.php     from feedback-relay/config.example.php
│   ├── community-config.php    from community-share/config.example.php
│   ├── rating-config.php       from rating/config.example.php
│   ├── menu-config.php         from menu-admin/config.example.php
│   └── feedback-data/, community-data/, rating-data/, menu-daten/   created by the scripts
├── shared/                 services used by several tools
│   ├── feedback/feedback.php                      feedback-relay/
│   ├── community/share.php                        community-share/ (workshops and competencies from the community)
│   ├── rating/rating.php, admin.php, _common.php  rating/
│   └── menu/status.php, admin.php, _common.php    menu-admin/
├── learning-fair/          tool-specific parts of the Knowledge Map (empty for now)
├── itx/                    tool-specific parts of it2/itx (empty for now)
└── research/               tool-specific parts for research (empty for now)
```

Repository folder → server folder:

| Repository | Server |
| --- | --- |
| `config/.htaccess` | `/teaching-tools/config/.htaccess` |
| `feedback-relay/feedback.php` | `/teaching-tools/shared/feedback/` |
| `community-share/share.php` | `/teaching-tools/shared/community/` |
| `rating/*.php` | `/teaching-tools/shared/rating/` |
| `menu-admin/*.php` | `/teaching-tools/shared/menu/` |
| `*/config.example.php` | not uploaded; filled in as `/teaching-tools/config/<name>-config.php` |
| `README.md`, `LICENSE`, `.gitignore` | not uploaded |

Each script finds its config at `../../config/<name>-config.php` relative to its own folder. A different place is possible via the constant at the top of each script or an environment variable (`FEEDBACK_CONFIG`, `RATING_CONFIG`, `MENU_CONFIG`). Every script refuses to run if its config or data folder could be fetched by a browser.

Addresses used by the course site (repository `learning-fair/knowledge-map`, later `course-builder`): `docs/feedback.js` (`FEEDBACK_URL`), `docs/explorer/experiments.js` (`RATING_URL`), `docs/menu.js` (`MENU_URL`).

Requirements: PHP 7.4 or later with `curl` and `mbstring`, HTTPS.
