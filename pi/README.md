# Raspberry Pi web server — all LLCT websites

```
Visitor ──https──▶ Cloudflare (DNS, SSL, www→apex, cache) ──Cloudflare Tunnel──▶ Raspberry Pi
                                                                     cloudflared → Apache :4041-4044 (one port per site)
   nexoracctv.com  → /var/www/html/nexora     (static, from sites/nexora)
   llct.ae         → /var/www/html/ae         (static, from sites/ae)
   o2iot.ae        → /var/www/html/o2iot      (static, from sites/o2iot)
   llct.net        → /var/www/html/net        (WordPress, copied by you)
   every site /api → /var/www/html/shared/api (shared PHP: contact form, company data, enquiries inbox)
   enquiries DB    → /var/lib/llct/llct.db    (SQLite, outside the web root)
   secrets         → /etc/llct/config.php     (never in git)
```

No port forwarding and no public IP are needed — the tunnel connects out from the Pi.

## 1. Install on a Pi — one command

On the Pi (new or existing; SSH in, e.g. `ssh pi@192.168.10.250`):

```bash
curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/install.sh | sudo bash
```

It downloads the code to `/opt/llct-sites`, installs Apache + PHP + MariaDB + Cloudflare Tunnel, sets up the
4 sites on ports 4041–4044, the shared API + inbox and the Dev console, then asks for:
- the office network (detected automatically, e.g. `192.168.10.0/24`)
- the inbox password, an optional Dev console password, the SMTP e-mail account (optional)
- the Cloudflare Tunnel token (optional — Zero Trust › Networks › Tunnels › Create tunnel › copy the token)

and finishes with a test of every site, the API, the Dev console and the services, plus the Cloudflare table to fill in.
**Run it again any time** — it updates the code and keeps your settings (Enter = keep). Log: `/var/log/llct-install.log`.

Unattended install: `sudo LLCT_YES=1 LLCT_INBOX_PASS='…' LLCT_TUNNEL_TOKEN='…' bash /opt/llct-sites/pi/install.sh`
(more variables at the top of `pi/install.sh`). `pi/setup.sh` is the lower-level part it calls.

### o2iot.ae photos and PDFs
They are not in git (≈24 MB). `setup.sh` downloads them from the **current** o2iot.ae server
(list: `pi/o2iot-media.txt`), so run setup **before** switching o2iot.ae to the Pi in Cloudflare.
Missed it? `sudo O2_MEDIA_SRC=http://OLD-SERVER-IP O2_MEDIA_HOST=o2iot.ae /opt/llct-sites/pi/fetch-o2-media.sh`,
or copy the old `assets/images` and `assets/files` folders to `/var/www/html/o2iot/assets/`. Deploys never delete them.

## 2. Settings — `/etc/llct/config.php`

Written by the installer (re-run it to change a password). By hand, if you prefer:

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
   | `nexoracctv.com`, `www.nexoracctv.com` | `HTTP` · `localhost:4041` |
   | `llct.ae`, `www.llct.ae` | `HTTP` · `localhost:4042` |
   | `o2iot.ae`, `www.o2iot.ae` | `HTTP` · `localhost:4043` |
   | `llct.net`, `www.llct.net` | `HTTP` · `localhost:4044` |

   Cloudflare creates the DNS records itself. Visitors never see the ports — they open `https://llct.ae` as usual.
   *(Prefer a config file? See `pi/cloudflared/config.yml`.)*
4. Per domain: **SSL/TLS › Edge Certificates › Always Use HTTPS = On**.
5. Optional: protect the inbox with **Zero Trust › Access › Applications** on `*/api/admin/*`
   (only your e-mails can open it).
6. Remove the old Cloudflare **Pages** project for nexora_web (Workers & Pages) so it doesn't fight the tunnel
   for nexoracctv.com.

## 4. WordPress (llct.net)

**Start with a fresh sample site** (then import a backup into it):
```bash
sudo bash /opt/llct-sites/pi/wordpress-fresh.sh                              # installs WordPress, prints the admin login
sudo cat /root/llct-wordpress.txt                                            # show the login again
sudo bash /opt/llct-sites/pi/wordpress-fresh.sh --set-url https://llct.net   # go live after the import
```
Admin user `llctadmin`, random strong password (shown once, kept in `/root/llct-wordpress.txt`, root-only).
The address is `http://<pi>:4044` until you go live, so you can log in from the office. It comes with
**All-in-One WP Migration** — wp-admin › All-in-One WP Migration › Import › your `.wpress` backup (Pi upload limit 512 MB).

### Or copy it directly from the old server

`pi/migrate-wordpress.sh` copies a WordPress site from another server (e.g. AWS) to this Pi over SSH —
files + database — and sets it up as llct.net on port 4044. The old server is only read, never changed.

```bash
# on your Mac: copy the AWS key to the Pi (once)
scp ~/Downloads/your-aws-key.pem pi@192.168.10.250:/home/pi/aws.pem

# on the Pi
sudo bash /opt/llct-sites/pi/migrate-wordpress.sh --check   # looks only: finds WordPress, database, size, PHP versions
sudo bash /opt/llct-sites/pi/migrate-wordpress.sh           # copies (asks to confirm)
```

It asks for the server address, SSH user (`ubuntu`, `admin`, `bitnami` …) and key file, finds WordPress by itself
(`/var/www/html`, `/opt/bitnami/wordpress`, …), then: exports the database, streams the files, keeps anything already
in `/var/www/html/net` as a renamed backup, creates the local MariaDB database, writes a Pi `wp-config.php`
(HTTPS behind Cloudflare, address `https://llct.net`), replaces the old address everywhere (WP-CLI), installs the
LLCT plugin and tests port 4044. Same WordPress users and passwords as before.

Notes: the AWS security group must allow SSH from the office. If the old server runs a newer PHP than the Pi,
some plugins may need the Pi on Raspberry Pi OS Bookworm (PHP 8.2). Go live by pointing `llct.net` + `www.llct.net`
to `localhost:4044` in the Cloudflare tunnel — keep the old server running until you are happy.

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
Each website has its own port: `4041` nexoracctv.com · `4042` llct.ae · `4043` o2iot.ae · `4044` llct.net.
Cloudflare Tunnel uses them (`localhost:404x`), and on the office network the same ports are live previews:
`http://192.168.10.250:4042` = exactly what visitors of llct.ae see. The ports are not forwarded on the router, so from
outside they are only reachable through the tunnel (i.e. as the real domains).
Links are on the Dev console Health page. (`http://192.168.10.250/ae` does not exist: by IP address only `/dev` is served.)

## Moving to another server (e.g. the Pi Cloud server) — with fall-back to the Pi

All three run **on the new server** (192.168.10.251). The Pi keeps running unchanged.

| Step | Command |
|---|---|
| Dev console only (health + deploys, port 4040, port 80 untouched) | `curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/install-dev.sh \| sudo bash` |
| Check (SSH to Pi, ports, sizes — changes nothing) | `sudo bash /opt/llct-sites/pi/move-to-server.sh --check` |
| Copy everything + install + test | `sudo bash /opt/llct-sites/pi/move-to-server.sh` |
| Copy the newest data again (just before switching) | `sudo bash /opt/llct-sites/pi/move-to-server.sh --sync` |
| Keep the Pi current every night (after switching) | `sudo bash /opt/llct-sites/pi/sync-to-pi.sh --enable` |

**Switch** a site: Cloudflare › Tunnels › Routes › Service URL `http://localhost:4041` → `http://192.168.10.251:4041`
(the tunnel stays on the Pi). **Switch back**: put `http://localhost:4041` again — the Pi serves it within seconds.
If you switch back for good, run `sync-to-pi.sh --disable` first so the server doesn't copy older data over the Pi.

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
