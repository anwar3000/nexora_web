# llct.net — WordPress

llct.net stays a WordPress site. Its files are **not** in this repo: copy the existing WordPress into
`/var/www/html/net` on the Raspberry Pi and import its database (see `pi/README.md › WordPress`).

It is connected to the other sites through the **LLCT Shared Data** must-use plugin
(`core/wordpress/llct-shared.php`). `pi/deploy.sh` installs it automatically into
`/var/www/html/net/wp-content/mu-plugins/`. It reads the same `company.json` as every other site, so
phone numbers, e-mails, people and products are always identical.

Shortcodes for any page, post or widget:

| Shortcode | Shows |
|---|---|
| `[llct field="contact.mobile"]` | +971 50 803 1282 (any path in company.json) |
| `[llct field="contact.landline" link="tel"]` | clickable phone |
| `[llct field="contact.email" link="mail"]` | clickable e-mail |
| `[llct field="contact.whatsapp" link="wa"]` | WhatsApp link |
| `[llct_people]` | Sales & Technical Director cards |
| `[llct_approvals]` | SIRA / ADMCC approvals |
| `[llct_products]` · `[llct_products category="CCTV"]` · `[llct_products site="o2iot"]` | product cards |
| `[llct_contact_form interest="General"]` | contact form → shared inbox (`/api/admin/`) + e-mail |
