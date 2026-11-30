# LLCT websites — one repo, four sites, one Raspberry Pi

| Site | Folder in repo | On the Pi | Type |
|---|---|---|---|
| **nexoracctv.com** — NEXORA | `sites/nexora` | `/var/www/html/nexora` | static HTML (dark) |
| **llct.ae** — Leaders Line corporate | `sites/ae` | `/var/www/html/ae` | static HTML (white) |
| **o2iot.ae** — Oxygen O2 | `sites/o2iot` | `/var/www/html/o2iot` | static HTML — your O2 design (dark teal + gold), pages edited by hand in `sites/o2iot/src/site/` |
| **llct.net** | `sites/net` (notes only) | `/var/www/html/net` | WordPress (copied by hand) |

Cloudflare handles the domains, DNS and HTTPS and reaches the Pi through a **Cloudflare Tunnel**.
Updates are deployed by **uploading zips** in the **Dev console** — `http://192.168.10.250/dev`, office network only
(`python3 build.py --zip` → upload → review → deploy, automatic backup, one-click roll-back). It also shows the Pi's
health live: CPU, temperature, RAM, load, disks, network, services, top processes, site versions. GitHub is the source archive.
**Install on a Raspberry Pi (one command):**
```bash
curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/install.sh | sudo bash
```
Details: **[pi/README.md](pi/README.md)**.

## How the sites share information

```
core/data/company.json   ← ONE place for company facts, phones, e-mails, people, approvals, products, site URLs
   │
   ├─ build time:  python3 build.py   → fills every static page (footer, contact page, JSON-LD SEO, product cards)
   ├─ WordPress:   core/wordpress/llct-shared.php  → shortcodes like [llct field="contact.mobile"], [llct_products]
   └─ live:        /api/company on every domain   → JSON for apps / other sites (CORS open for the 4 domains)

core/api/                ← shared PHP on the Pi, mapped to /api on every domain
   contact.php           POST /api/contact  — every site's contact form → SQLite + e-mail to that site's recipients
   company.php           GET  /api/company  — shared data as JSON
   health.php            GET  /api/health
   admin/                /api/admin/        — ONE inbox for enquiries from all four sites (password, CSV export,
                                              status/notes, every delete asks for confirmation)
core/lib/llct.py         shared build library (icons, SEO, product cards, contact form, sitemap, .htaccess)
core/js/llct.js          shared front-end script for llct.ae
                         (o2iot.ae keeps its own assets/o2/main.js; its forms also save to the shared inbox)
dev/                     Dev console (LAN only, /var/www/html/dev): Health + Deploy + History
core/assets/             shared images (LLCT logo) → copied to /img/shared/ on every site
```

Change a phone number once in `company.json` → `python3 build.py` → push, and all four sites update.

## Version number
Every page shows **v1.x.y · date time** at the bottom (next to ©), and each site has `/version.json`
(the Pi adds the deployed git commit). `python3 build.py` bumps the version each run (`--no-bump` to keep it).
After a push, open any site and check the number — or `https://<site>/version.json`, `/api/health`.
llct.net (WordPress) shows the same version at the bottom of every page.

## Editing

```
sites/<site>/src/pages/<page>.body.html   page content for nexora + llct.ae (edit these, not public/*.html)
sites/o2iot/src/site/*.html               o2iot.ae pages — edit directly (design: src/site/assets/o2/style.css)
sites/<site>/build.py                     page list, titles, descriptions, header/footer
sites/<site>/public/css/style.css         the site's own design
python3 build.py                          rebuild all static sites  (or: python3 build.py ae)
```

Placeholders usable in any nexora / llct.ae page body: `{{i:icon}}`, `{{WA}}`, `{{MOBILE}}`, `{{LANDLINE}}`, `{{EMAIL}}`,
`{{HOURS}}`, `{{ADDRESS}}`, `{{SINCE}}`, `{{URL_NEXORA}}` / `{{URL_AE}}` / `{{URL_O2IOT}}` / `{{URL_NET}}`,
`{{SHAFI_PHONE}}`, `{{ANWAR_EMAIL}}` …, and on llct.ae / o2iot.ae also `{{products:category=CCTV}}`,
`{{products:site=o2iot}}`, `{{products:id=o2,nexora}}`, `{{form}}`, `{{people}}`.

Commit the built `public/` files too, so GitHub always holds what is live.

## NEXORA brochure

`sites/nexora/src/brochure/brochure.html` (light, print) and `brochure-dark.html` (screen) → Chrome › Print ›
Save as PDF (A4, no margins, background graphics) → `sites/nexora/public/downloads/`.

## Rules
- Never mention MQTT / IBM publicly — the protocol is **NEXLINK™**.
- Screenshots must have client serials / MACs blurred; no real customer data.
- Secrets (SMTP password, admin hash) live only in `/etc/llct/config.php` on the Pi.
