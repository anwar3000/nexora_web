# Raspberry Pi web server — all LLCT websites

```
Visitor ──https──▶ Cloudflare (DNS, SSL, www→apex, cache) ──Cloudflare Tunnel──▶ Raspberry Pi
                                                                     cloudflared → Apache :80
   nexoracctv.com  → /var/www/html/nexora     (static, from sites/nexora)
   llct.ae         → /var/www/html/ae         (static, from sites/ae)
   o2iot.ae        → /var/www/html/o2iot      (static, from sites/o2iot)
   llct.net        → /var/www/html/net        (WordPress, copied by you)
   every site /api → /var/www/html/shared/api (shared PHP: contact form, company data, enquiries inbox)
   enquiries DB    → /var/lib/llct/llct.db    (SQLite, outside the web root)
   secrets         → /etc/llct/config.php     (never in git)
```

No port forwarding and no public IP are needed — the tunnel connects out from the Pi.

## 1. One-time setup on the Pi

```bash
sudo apt-get install -y git
sudo git clone https://github.com/anwar3000/nexora_web /opt/llct-sites
sudo bash /opt/llct-sites/pi/setup.sh
```

If the repo is **private**, clone with a read-only deploy key instead
(`ssh-keygen -t ed25519 -f /root/.ssh/llct_deploy` → GitHub › repo › Settings › Deploy keys) and use
`git@github.com:anwar3000/nexora_web.git`.

`setup.sh` installs Apache + PHP + SQLite (+ MariaDB for WordPress), the four virtual hosts, the
shared `/api`, the first deploy, a cron job that deploys new commits every 5 minutes, and `cloudflared`.

### o2iot.ae photos and PDFs
They are not in git (≈24 MB). `setup.sh` downloads them from the **current** o2iot.ae server
(list: `pi/o2iot-media.txt`), so run setup **before** switching o2iot.ae to the Pi in Cloudflare.
Missed it? `sudo O2_MEDIA_SRC=http://OLD-SERVER-IP O2_MEDIA_HOST=o2iot.ae /opt/llct-sites/pi/fetch-o2-media.sh`,
or copy the old `assets/images` and `assets/files` folders to `/var/www/html/o2iot/assets/`. Deploys never delete them.

## 2. Secrets — `/etc/llct/config.php`

```bash
php -r 'echo password_hash("choose-a-password", PASSWORD_DEFAULT), "\n";'   # once for the inbox, once (different password) for Deploy
sudo nano /etc/llct/config.php      # SMTP account + paste hashes into admin_password_hash and deploy_password_hash (single quotes!)
```

Enquiries are **always saved** in the database even if e-mail isn't set up yet — nothing is lost.

## 3. Cloudflare

1. Add the four domains to Cloudflare (nexoracctv.com, llct.ae, llct.net, o2iot.ae) and point each
   registrar's nameservers to Cloudflare. *(llct.ae / llct.net are at OnlyDomains today — change the NS there.)*
2. **Zero Trust › Networks › Tunnels › Create a tunnel** › Cloudflared › name `llct-pi`.
   Copy the `sudo cloudflared service install <TOKEN>` command and run it on the Pi.
3. In the tunnel, **Public hostnames** › add 8 entries, all with service **HTTP → `localhost:80`**:
   `nexoracctv.com`, `www.nexoracctv.com`, `llct.ae`, `www.llct.ae`, `llct.net`, `www.llct.net`, `o2iot.ae`, `www.o2iot.ae`.
   Cloudflare creates the DNS records itself.
   *(Prefer a config file? See `pi/cloudflared/config.yml`.)*
4. Per domain: **SSL/TLS › Edge Certificates › Always Use HTTPS = On**.
5. Optional: protect the inbox with **Zero Trust › Access › Applications** on `*/api/admin/*`
   (only your e-mails can open it).
6. Remove the old Cloudflare **Pages** project for nexora_web (Workers & Pages) so it doesn't fight the tunnel
   for nexoracctv.com.

## 4. WordPress (llct.net)

```bash
# copy the site files (from the old server or a backup)
sudo rsync -a old-site/ /var/www/html/net/  &&  sudo chown -R www-data:www-data /var/www/html/net
# database
sudo mysql -e "CREATE DATABASE llctnet; CREATE USER 'llctnet'@'localhost' IDENTIFIED BY 'STRONG-PASS'; GRANT ALL ON llctnet.* TO 'llctnet'@'localhost';"
sudo mysql llctnet < llctnet.sql
```

In `/var/www/html/net/wp-config.php` set the DB name/user/password and add (above "That's all, stop editing"):

```php
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') { $_SERVER['HTTPS'] = 'on'; }
define('WP_HOME', 'https://llct.net'); define('WP_SITEURL', 'https://llct.net');
```

Then run `sudo /opt/llct-sites/pi/deploy.sh --force` once — it installs the **LLCT Shared Data** plugin
(see `sites/net/README.md` for its shortcodes).

## 5. Deploying updates — the Deploy panel (zip upload)

**https://llct.ae/api/deploy/** (works on every LLCT domain) · on the office network also **http://&lt;pi-ip&gt;/deploy/**

1. On your computer: `python3 build.py --zip` → `dist/nexora-v1.2.3.zip`, `ae-v…`, `o2iot-v…`, `shared-v…`
   (or zip any site folder yourself — a single top folder and Mac `__MACOSX` junk are removed automatically).
2. Sign in (deploy password), choose the website, choose the zip and the mode:
   - **Update** — adds and overwrites files, removes nothing (safe default)
   - **Replace** — the site becomes an exact copy of the zip; protected paths are always kept
     (o2iot `assets/images` + `assets/files`; WordPress `wp-config.php`, `wp-content/uploads`, `.htaccess`)
3. **Review**: version now → new, every new / changed / removed file. Nothing has changed yet.
4. **Deploy** (asks for confirmation) → a backup zip of the current site is made first, then the files are copied in.
5. Check the version number at the bottom of the site.

Each site card shows the live version and its last 10 backups — **Download**, **Restore** (one click roll-back, asks first)
or **Delete** (asks first). **History** lists every deploy, restore and failed attempt with time and IP.

Safety: password + CSRF protection, no `..` / absolute paths / symlinks in zips, no PHP or other scripts on the static
sites, size limits, one deploy at a time. Recommended: put Cloudflare **Access** on `*/api/deploy/*` and `*/api/admin/*`
so only your e-mail can even open the login page.

Upload limit: 512 MB on the Pi, but **100 MB through Cloudflare** (free plan) — for a big WordPress zip use the LAN address.

GitHub is optional now: `sudo /opt/llct-sites/pi/deploy.sh` still deploys the git version by hand, and
`sudo LLCT_GIT_AUTODEPLOY=1 bash /opt/llct-sites/pi/setup.sh` turns automatic 5-minute git deploys back on.
Don't mix both for the same site without care: a git deploy replaces what was uploaded.

## 6. Everyday use

| Task | How |
|---|---|
| Update a site | `python3 build.py --zip` → upload in the Deploy panel |
| Deploy from git instead | `sudo /opt/llct-sites/pi/deploy.sh` |
| Deploy log | `tail -f /var/log/llct-deploy.log` |
| Read enquiries (all sites) | `https://llct.ae/api/admin/` (works on every domain) |
| Health check | `https://llct.ae/api/health` |
| Which version is live | bottom of any page, or `https://<site>/version.json` |
| Shared data (JSON) | `https://llct.ae/api/company` · `?section=products&site=o2iot` |
| Back up enquiries | `sudo sqlite3 /var/lib/llct/llct.db ".backup /home/pi/llct-$(date +%F).db"` |

## Test locally on the Pi

```bash
for h in nexoracctv.com llct.ae o2iot.ae llct.net; do curl -s -o /dev/null -w "$h %{http_code}\n" -H "Host: $h" http://localhost/; done
curl -s -H 'Host: llct.ae' http://localhost/api/health
```
