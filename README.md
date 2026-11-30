# NEXORA website — nexoracctv.com

Static website for NEXORA (Leaders Line Trading LLC), hosted on **Cloudflare Pages** from this repo.

```
public/            ← the website (Cloudflare Pages output directory)
  _headers, _redirects   Cloudflare Pages config
  .htaccess, contact.php only used if the site is ever hosted on Apache instead
  downloads/       NEXORA-Brochure.pdf (light, print) · NEXORA-Brochure-Dark.pdf (screen)
functions/api/contact.js   contact form → e-mail (Cloudflare Pages Function, POST /api/contact)
_src/              sources — not published
  pages/           *.body.html + build.py   →  python3 _src/pages/build.py  (rewrites public/*.html)
  brochure/        brochure.html / brochure-dark.html → Chrome › Print › Save as PDF (A4, no margins, background graphics)
```

## Cloudflare Pages settings
Workers & Pages › nexora_web › Settings › Build:
- **Framework preset:** None
- **Build command:** *(leave empty)*
- **Build output directory:** `public`
- **Root directory:** `/` (the repo root — so `functions/` is picked up)

Custom domains: add `nexoracctv.com` and `www.nexoracctv.com`.
Redirect www → apex: Rules › Redirect Rules (or Bulk Redirects) `www.nexoracctv.com/*` → `https://nexoracctv.com/${1}` (301).
Every push to `main` deploys automatically.

## Contact form e-mail
The form posts to `/api/contact`, which sends the enquiry with **Cloudflare Email Service** to
info@llct.net, anwar@llct.net and shafi@llct.net.

1. Email › Email Sending: onboard the domain **nexoracctv.com** (Cloudflare adds the DNS records).
2. Create an API token with **Email Sending: Edit** permission.
3. Pages project › Settings › Variables and Secrets (Production):
   - `CF_ACCOUNT_ID` = your account ID
   - `CF_EMAIL_TOKEN` = the token (type **Secret**)
   - `MAIL_FROM` = `website@nexoracctv.com`
   - `MAIL_TO` *(optional)* = comma-separated recipients
4. Redeploy (Deployments › Retry) so the variables apply.

Until this is set up, the form tells visitors to send the message on WhatsApp instead (nothing is lost).

## Contact details
WhatsApp / mobile +971 50 803 1282 · Landline 04 880 5577 · info@llct.net
Sales Director Muhammed Shafi +971 55 238 2293 · Technical Director Anwar Hussain +971 50 803 1282
To change: `_src/pages/*.body.html` + `build.py`, `public/js/site.js` (top), then run the build.
