# Consent Suite

GDPR/CCPA cookie-consent plugin for WordPress: consent banner, script/iframe
blocking, Google Consent Mode v2, Global Privacy Control, cookie scanner, and a
consent log. Ships with a headless (browser-based) cookie scanner for accurate
third-party cookie detection.

## Install

Install manually on each site:

1. Download the latest `consent-suite.zip` from
   [Releases](https://github.com/sorinciupitu/cookieswp/releases).
2. In WordPress admin, go to Plugins → Add New → Upload Plugin and upload the zip.
3. Activate "Consent Suite".

The plugin registers as `consent-suite/consent-suite.php`. On activation it
schedules a daily on-site cookie scan and a daily cleanup of old consent logs
(WP-Cron), and stores its settings in the site's database — nothing
client-specific lives in this repo.

## Updates

Each installed site checks this repo for a newer release and shows
"Update available" in the Plugins screen; an admin installs it manually.

Full auto-update is opt-in per site. To enable it on a site, add to that site's
theme or a mu-plugin:

```php
add_filter( 'ccm_auto_update_plugin', '__return_true' );
```

## Releasing

1. Bump the `Version:` header in `consent-suite.php` **and** the `CCM_VERSION`
   constant to the same value.
2. Commit.
3. Tag and push: `git tag vX.Y.Z && git push --tags`.
4. The GitHub Actions workflow builds `consent-suite.zip` (plugin files only, at
   the zip root under `consent-suite/`) and attaches it to a new GitHub Release.

The build script enforces that the header version, `CCM_VERSION`, and the tag all
match. Build locally with `bin/build-release.sh X.Y.Z`.

## Consent banner, legal pages and retention

- The banner always includes an equally sized **Respinge toate** (reject all)
action, both on the first layer and in the preferences dialog. Rejecting stores
the choice with all optional categories disabled.
- **Consent Suite → Pagini legale** generates Romanian drafts for Terms and
Conditions, Privacy Policy and Cookie Policy. The cookie policy uses the active
cookies detected on the site; regenerate the pages after a new scan. Pages are
created as drafts by default, and existing published pages are not unpublished
by an update. Review the generated text before publishing — it is a starting
point, not legal advice.
- **Settings → Valabilitate consimțământ** controls how long the visitor's choice
is kept (default 365 days). **Păstrare jurnal** controls automatic deletion of
consent-log rows (default 180 days, minimum 7). A daily WP-Cron event applies the
retention.
- **Jurnal de consimțământ → Șterge jurnalul** deletes all consent-log rows on
demand, after confirmation. The same retention period is shown on that page.

## Cookie scanner

Two scanners share one classification dictionary:

- **On-site (automatic)** — `CCM_Scanner` runs via WP-Cron daily, with no external
  dependency. It finds first-party/HTTP cookies and inline `document.cookie`
  assignments.
- **Headless (on demand)** — `scanner.js` opens a real browser (Puppeteer) to
  capture third-party and JS-set cookies, then pushes results to the site via the
  authenticated REST endpoint.

### Dashboard local (recomandat)

Dashboardul gestionează lista de site-uri și pornește scanarea headless pentru
toate deodată, apoi trimite rezultatele înapoi în WordPress.

1. `npm install` — o singură dată, descarcă Puppeteer.
2. `npm run dashboard` → deschide http://127.0.0.1:4173.
3. Adaugă un site: adresa + **Token de scanare** (WordPress → Consent Suite → Setări).
4. Apasă **Scanează toate**.

Site-urile, tokenurile și rezultatele rămân local în `dashboard/data/` (git-ignorat).
Dacă portul e ocupat: `PORT=4174 npm run dashboard`.

Dacă scanarea se oprește cu „Could not find Chrome”, instalează browserul o dată:

```bash
npm run browser
```

#### Acces din rețeaua locală

Implicit dashboardul ascultă doar pe calculatorul pe care îl pornești. Pentru a-l
deschide de pe alt computer din aceeași rețea:

```bash
npm run dashboard:lan
```

În terminal apar adresele, de exemplu `http://192.168.1.23:4173`; deschide acea
adresă pe celălalt computer. Dacă sistemul întreabă dacă permiți conexiuni
intrătoare pentru Node, acceptă. Dashboardul nu are autentificare — folosește
`--lan` doar într-o rețea de încredere. Portul se schimbă la fel ca mai sus.

### CLI (opțional)

1. In the site's admin (Consent Suite → settings), copy the **Scan token**.
2. Create a local `config.json` (git-ignored):

```json
{
  "maxPages": 25,
  "sites": [
    {
      "url": "https://client-a.com",
      "endpoint": "https://client-a.com/wp-json/ccm/v1/scan",
      "token": "PASTE_SCAN_TOKEN",
      "acceptSelector": "#ccm-accept"
    }
  ]
}
```

3. Run `npm install && npm run scan -- --site client-a.com`.

## License

GPL-2.0-or-later.
