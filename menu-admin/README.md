# Menu admin (PHP)

A small admin tool on your own server that switches the menu items of the Knowledge Map on and off without changing the repository. It covers the top menu level plus the sub items of "Visualizations" and "Explore". The admin page is available in English and German (link at the top right, or `?lang=de` / `?lang=en`).

Each menu item has three states:

| State | Effect |
| --- | --- |
| **In menu** (`on`) | visible as usual |
| **Link only** (`link`) | not in the menu, but reachable via direct links and references on the site (e.g. for a test with one group) |
| **Off** (`off`) | the site shows the notice "currently not available" instead of the section; for sub items the overview of the parent item appears |

A parent item that is off also switches off its sub items. "Courses" (start page) is always on.

## How it fits together

```
docs/menu.json              list of menu items and defaults (in the repository)
        │  read by admin.php (catalog_url)
        ▼
/teaching-tools/shared/menu/admin.php   password-protected page; saves only deviations from the default
        │  writes
        ▼
/teaching-tools/config/menu-daten/status.json
        │  served by status.php (public, read only, CORS only for the site)
        ▼
docs/menu.js                loads menu.json and status.php when the page opens (waits at most 1.5 s)
```

- **If the server is down**, the defaults from `docs/menu.json` apply. The site always stays usable.
- **Without a server** a menu item can also be switched off directly in the repository: set `status` in `docs/menu.json` to `on`, `link` or `off`.
- **New menu items** are added to `docs/menu.json`; after the merge they appear in the admin tool automatically.
- The site stores nothing in the browser. Fetching `status.php` is an ordinary request to your own server, without cookies.

## Setup (Plesk, once)

Requirements: PHP 7.4 or later with `curl` and `mbstring`, HTTPS.

Everything lives under `/teaching-tools/` on hdmy.de, like the feedback relay and the rating store.

1. **Upload the files** to the folder `/teaching-tools/shared/menu/`: `admin.php`, `status.php`, `_common.php`.
2. **Configuration:** save `config.example.php` as `/teaching-tools/config/menu-config.php` (the folder locked by `.htaccess`, see `server/config/.htaccess`). Enter a random `salt` and leave `password_hash` empty for now. If the file lives elsewhere, adjust `MENU_CONFIG_PATH` at the top of `_common.php`.
3. **Password:** open `https://www.hdmy.de/teaching-tools/shared/menu/admin.php`. As long as no hash is set, the page shows a form that creates one. Enter it at `password_hash` and reload the page. The password itself is not stored anywhere.
4. **Test:** `https://www.hdmy.de/teaching-tools/shared/menu/status.php` returns `{"version":2,"changed":"","status":{}}`.

The address of `status.php` is set in `docs/menu.js` (`MENU_URL`). Adjust it there if the folder differs.

Optional second layer: in Plesk under **Websites & Domains → Password-Protected Directories**, protect only `admin.php` or the folder. In that case put `status.php` in a separate, unprotected folder, otherwise the site cannot read the status.

## Updating from the German version

Upload the three PHP files again; nothing else is needed. The new version still reads the old configuration keys (`passwort_hash`, `katalog_url`, `seite_url`, `datenordner`, `sitzung_minuten`, `salz`), the old `status.json` (values `an`/`aus`, old menu keys such as `finden`) and the old `menu.json` format. On the next save it writes the new names. The old change log `aenderungen.log` stays in the data folder; new changes go to `changes.log`.

## Security

- Password only as a hash (`password_hash`) in the configuration outside the web root; the script refuses to work if the configuration or the data folder lies inside the web root.
- Session with `HttpOnly`, `Secure` and `SameSite=Strict` cookie, logout after 60 minutes without activity, CSRF token in every form.
- At most 5 failed attempts per 15 minutes and sender (IP stored only as a hash).
- Only known menu items with the values `on`, `link`, `off` are saved. `status.php` can only read.
- Every change is recorded with its time in `menu-daten/changes.log` (without IP address).
- Strict Content Security Policy, no JavaScript on the admin page, `noindex`.

## Files in the data folder

| File | Content |
| --- | --- |
| `status.json` | current deviations from the default |
| `catalog.json` | last loaded list of menu items (fallback when GitHub Pages is unreachable) |
| `changes.log` | change log |
| `login-attempts.json` | failed attempts of the last 15 minutes |
