# Raspberry Pi web server — all LLCT websites

```
Visitor ──https──▶ Cloudflare (DNS, SSL, www→apex, cache) ──Cloudflare Tunnel──▶ Raspberry Pi
                                                                     cloudflared → Apache :8081-8084 (one port per site)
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
php -r 'echo password_hash("choose-a-password", PASSWORD_DEFAULT), "\n";'   # for the inbox (and optionally the Dev console)
sudo nano /etc/llct/config.php      # SMTP account + paste the hash into admin_password_hash (single quotes!)
```

Enquiries are **always saved** in the database even if e-mail isn't set up yet — nothing is lost.

## 3. Cloudflare

1. Add the four domains to Cloudflare (nexoracctv.com, llct.ae, llct.net, o2iot.ae) and point each
   registrar's nameservers to Cloudflare. *(llct.ae / llct.net are at OnlyDomains today — change the NS there.)*
2. **Zero Trust › Networks › Tunnels › Create a tunnel** › Cloudflared › name `llct-pi`.
   Copy the `sudo cloudflared service install <TOKEN>` command and run it on the Pi.
3. In the tunnel, **Public hostnames** › add 8 entries — type **HTTP**, each site to its own port on the Pi:

   | Public hostname | Service |
   |---|---|
   | `nexoracctv.com`, `www.nexoracctv.com` | `HTTP` · `localhost:8081` |
   | `llct.ae`, `www.llct.ae` | `HTTP` · `localhost:8082` |
   | `o2iot.ae`, `www.o2iot.ae` | `HTTP` · `localhost:8083` |
   | `llct.net`, `www.llct.net` | `HTTP` · `localhost:8084` |

   Cloudflare creates the DNS records itself. Visitors never see the ports — they open `https://llct.ae` as usual.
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

## 5. Dev console — health + deploys (office network only)

**http://192.168.10.250/dev** — opens only from `192.168.10.x` (Apache *and* the PHP code check this;
anything arriving through Cloudflare is refused). Optional extra password: `dev_password_hash` in `/etc/llct/config.php`.
If the Pi gets a different LAN address or subnet, change `Require ip` in `/etc/apache2/sites-available/000-default.conf`
and `dev_allow_ips` in the config. Give the Pi a fixed address (DHCP reservation for 192.168.10.250 on the router).

**Health** (live, every 3 s): CPU total + per core and clock, temperature, RAM and swap, load average, disks,
network speed per interface, Apache / Cloudflare Tunnel / MariaDB / cron status, power & throttling warnings
(under-voltage, overheating), top processes, and every website's live version, deploy time and size. Warnings appear at the top.

**Deploy**:
1. On your computer: `python3 build.py --zip` → `dist/nexora-v1.2.3.zip`, `ae-…`, `o2iot-…`, `shared-…`, `dev-…`
   (or zip any site folder yourself — a single top folder and Mac `__MACOSX` junk are removed automatically).
2. Choose the website, the zip and the mode:
   - **Update** — adds and overwrites files, removes nothing (safe default)
   - **Replace** — the site becomes an exact copy of the zip; protected paths are always kept
     (o2iot `assets/images` + `assets/files`; WordPress `wp-config.php`, `wp-content/uploads`, `.htaccess`)
3. **Review**: version now → new, every new / changed / removed file. Nothing has changed yet.
4. **Deploy** (asks for confirmation) → a backup zip of the current site is made first, then the files are copied in.
5. Check the version number at the bottom of the site (or on the Health page).

Each site has its last 10 backups — **Download**, **Restore** (one-click roll-back) and **Delete**, all with confirmation.
**History** lists every deploy, restore and failed attempt. Safety: no `..` / absolute paths / symlinks, no PHP or
other scripts on the static sites, size limits (512 MB upload), one deploy at a time. "This Dev console" can update
itself (Update mode only).

GitHub is optional: `sudo /opt/llct-sites/pi/deploy.sh` still deploys the git version by hand, and
`sudo LLCT_GIT_AUTODEPLOY=1 bash /opt/llct-sites/pi/setup.sh` turns automatic 5-minute git deploys on.
Don't mix both for the same site without care: a git deploy replaces what was uploaded.

### Site ports (Cloudflare + office preview)
Each website has its own port: `8081` nexoracctv.com · `8082` llct.ae · `8083` o2iot.ae · `8084` llct.net.
Cloudflare Tunnel uses them (`localhost:808x`), and on the office network the same ports are live previews:
`http://192.168.10.250:8082` = exactly what visitors of llct.ae see. Only localhost and 192.168.10.x can open them.
Links are on the Dev console Health page. (`http://192.168.10.250/ae` does not exist: by IP address only `/dev` is served.)

## 6. Everyday use

| Task | How |
|---|---|
| Update a site | `python3 build.py --zip` → http://192.168.10.250/dev › Deploy |
| Pi health | http://192.168.10.250/dev (office network) |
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
