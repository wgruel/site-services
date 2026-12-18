# Community relay (PHP)

Receives a **workshop** from the workshop builder (“Mit der Community teilen”) or a **new competency** from the course site and creates an issue with the label `einreichung` in `learning-fair/knowledge-map`. Built like the [feedback relay](../feedback-relay/README.md): nobody needs a GitHub account, and the token never leaves the server.

## Flow

```
Course site (learning-tools) ──POST──► /teaching-tools/shared/community/share.php ──► issue, label "einreichung"
                                                                                         │ owner checks it,
                                                                                         │ sets label "freigegeben"
                                                                                         ▼
     knowledge-map, workflow "Back up issues and build graph", data/generator/submissions.py:
     workshop → course issue C<number> (label "Community-Workshop"), competency → label "Neuer Knoten" → node ID
                                                                                         │
Course site, menu “Community” ◄──────────── data.js with the courses (art "community") ──┘
```

## What the relay may do and what not

- **Only create:** the script only calls “create issue”. Approving is a separate step by the owner.
- **No marker:** submissions carry no story, node or course marker, so they appear neither in the graph nor on the site before approval.
- **Fixed form:** title (`Workshop: …` or `Knoten: …`), layout and label `einreichung` are set by the script.
- **Clean data:** text is defused like feedback (no HTML comments, no @-mentions, no code fences, no headings or separators that would change the sections). The workshop JSON is cleaned (simple keys, strings at most 2000 characters, at most 8 levels) and re-encoded with `<`, `>`, `&`, `'`, `` ` `` and `@` escaped; at most about 45,000 characters.
- **Competency:** area from the fixed list of the template “Neuer Knoten” (e.g. `SA`), question or description, optional links to stories or areas.
- **Licence:** the sender must confirm CC BY 4.0. **Name:** optional and public. **E-mail:** optional, only in `follow-ups.csv` on the server.
- **Spam protection:** honeypot, at most 3 submissions per hour per sender and 30 per day in total (configurable).

## Setup

1. Token: the fine-grained token of the feedback relay for `learning-fair/knowledge-map` (Issues: Read and write) works; a separate one with the same rights is cleaner.
2. On the server:

```
<Web>/teaching-tools/shared/community/share.php         ← this script
<Web>/teaching-tools/config/community-config.php        ← from config.example.php, chmod 600
<Web>/teaching-tools/config/community-data/             ← created by the script
```

3. Test: `curl https://www.hdmy.de/teaching-tools/shared/community/share.php` must answer `{"error":"Nur POST."}`.

## Interface

```
POST /share.php
Content-Type: application/json
{"target":"learning-fair","kind":"workshop","title":"…","description":"…","author":"…","email":"…","license":true,
 "workshop":{"title":"…","budget":90,"lanes":[{"name":"…","items":[{"id":"O5","min":15}]}], …},"url":"…","website":""}
{"target":"learning-fair","kind":"competence","title":"…","area":"SA","description":"…","links":"G3, J1",
 "author":"…","email":"…","license":true,"url":"…","website":""}
```

Response: `200 {"number": 12, "url": "https://github.com/learning-fair/knowledge-map/issues/12"}`. Errors: `4xx/5xx {"error": "…"}` (403 wrong origin, 413 too large, 429 too many, 502 GitHub refused).
