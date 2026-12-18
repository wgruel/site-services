# Community relay (PHP)

Receives a workshop from the workshop builder (button “Mit der Community teilen”) and creates an issue in the community repository, by default `learning-fair/community-workshops`. Built exactly like the [feedback relay](../feedback-relay/README.md): nobody needs a GitHub account, and the token never leaves the server.

## Flow

```
Builder (learning-tools)  ──POST──►  /teaching-tools/shared/community/share.php  ──►  Issue with label "einreichung"
                                                                                        │ moderators check it,
                                                                                        │ set label "freigegeben"
                                                                                        ▼
                                            GitHub Action in community-workshops: workshops/<nr>-<slug>.json,
                                            gallery.json updated, issue commented and closed
                                                                                        │
Builder, view “Community” ◄── reads gallery.json and the workshop file (raw.githubusercontent.com) ┘
```

## What the relay may do and what not

- **Only create:** the script only calls “create issue”. It cannot read, change, label, close or delete issues. Publishing is a separate step by a moderator.
- **Fixed form:** title (`Workshop: …`), layout and label `einreichung` are set by the script. Senders cannot choose a label or another repository.
- **Clean data:** text is defused like feedback (no HTML comments, no @-mentions). The workshop JSON is cleaned (only simple keys, strings at most 2000 characters, at most 8 levels) and re-encoded with `<`, `>`, `&`, `'`, `` ` `` and `@` escaped, so it can neither close its code block nor carry HTML. At most about 45,000 characters, which fits the issue limit of 65,536.
- **Licence:** the sender must confirm CC BY 4.0; without it the relay refuses.
- **Name:** optional and public (shown in the gallery). **E-mail:** optional, only in `follow-ups.csv` on the server.
- **Spam protection:** honeypot, at most 3 submissions per hour per sender and 30 per day in total (configurable).

## Setup

1. In GitHub create the repository `learning-fair/community-workshops` (starting files in [`repo-template/`](repo-template/): workflow, publish script, README with moderation checklist; copy them into the new repository. Variant “everything in learning-tools”: [`repo-template/variant-same-repo/`](repo-template/variant-same-repo/README.md)) with the labels `einreichung` and `freigegeben`.
2. Create a fine-grained token: resource owner `learning-fair`, only the repository `community-workshops`, Issues: Read and write. Nothing else.
3. On the server:

```
<Web>/teaching-tools/shared/community/share.php         ← this script
<Web>/teaching-tools/config/community-config.php        ← from config.example.php, chmod 600
<Web>/teaching-tools/config/community-data/             ← created by the script
```

4. Test: `curl https://www.hdmy.de/teaching-tools/shared/community/share.php` must answer `{"error":"Nur POST."}`.
5. The builder uses the address in `apps/learning-fair/builder-community.js` (`SHARE_URL`).

## Interface

```
POST /share.php
Content-Type: application/json
{"target":"learning-fair","title":"…","description":"…","author":"…","email":"…","license":true,
 "workshop":{"title":"…","budget":90,"lanes":[{"name":"…","items":[{"id":"O5","min":15}]}], …},
 "url":"…","website":""}
```

Response: `200 {"number": 12, "url": "https://github.com/learning-fair/community-workshops/issues/12"}`. Errors: `4xx/5xx {"error": "…"}` (403 wrong origin, 413 too large, 429 too many, 502 GitHub refused).
