#!/usr/bin/env bash
# ONE-TIME setup of the Raspberry Pi web server for all LLCT websites.
# Run on the Pi (Raspberry Pi OS / Debian, 64-bit recommended):
#   sudo apt-get install -y git
#   sudo git clone https://github.com/anwar3000/nexora_web /opt/llct-sites
#   sudo bash /opt/llct-sites/pi/setup.sh
# Safe to run again — it only adds what's missing.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Run with sudo"; exit 1; }
REPO=/opt/llct-sites
WEB=/var/www/html

echo "== 1. Packages (Apache, PHP + SQLite, rsync; MariaDB for the llct.net WordPress)"
apt-get update -q
apt-get install -y -q apache2 php libapache2-mod-php php-sqlite3 php-mbstring php-xml php-curl php-gd php-zip php-intl php-mysql \
                     mariadb-server rsync git curl
a2enmod -q rewrite headers remoteip deflate expires setenvif alias macro env >/dev/null

echo "== 2. Time zone"
timedatectl set-timezone Asia/Dubai || true

echo "== 3. Folders"
mkdir -p $WEB/nexora $WEB/ae $WEB/net $WEB/o2iot $WEB/shared $WEB/dev /var/www/empty /etc/llct
usermod -aG video www-data || true      # lets the Dev console read vcgencmd (power / throttling)
install -d -m 770 -o www-data -g www-data /var/lib/llct          # shared enquiries database (outside the web root)
if [[ ! -f /etc/llct/config.php ]]; then
  install -m 640 -o root -g www-data $REPO/pi/config.sample.php /etc/llct/config.php
  echo "   → edit /etc/llct/config.php (SMTP + admin password) afterwards"
fi

echo "== 4. PHP limits for the Deploy panel (zip uploads)"
for d in /etc/php/*/apache2/conf.d; do
  cat > "$d/99-llct.ini" <<'INI'
upload_max_filesize = 512M
post_max_size = 520M
max_execution_time = 600
max_input_time = 600
memory_limit = 256M
INI
done

echo "== 4b. Apache virtual hosts"
install -m 644 $REPO/pi/apache/llct-shared.conf /etc/apache2/llct-shared.conf
for f in nexoracctv.com llct.ae llct.net o2iot.ae; do
  install -m 644 $REPO/pi/apache/$f.conf /etc/apache2/sites-available/$f.conf
  a2ensite -q $f >/dev/null
done
install -m 644 $REPO/pi/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
a2ensite -q 000-default >/dev/null
install -m 644 $REPO/pi/apache/llct-preview.conf /etc/apache2/sites-available/llct-preview.conf
a2ensite -q llct-preview >/dev/null   # LAN previews on ports 8081-8084
# lighter Apache for a Pi
if [[ -f /etc/apache2/mods-available/mpm_prefork.conf ]]; then
  sed -i 's/MaxRequestWorkers\s\+[0-9]\+/MaxRequestWorkers 40/' /etc/apache2/mods-available/mpm_prefork.conf || true
fi
apache2ctl configtest
systemctl reload apache2 || systemctl restart apache2

echo "== 5. First deploy (from the git copy) — later updates: Dev console › Deploy (zip upload)"
chmod +x $REPO/pi/deploy.sh $REPO/pi/fetch-o2-media.sh
$REPO/pi/deploy.sh --force
echo "   o2iot.ae photos/PDFs (from the current o2iot.ae server — do this BEFORE moving o2iot.ae to the Pi):"
LLCT_REPO=$REPO bash $REPO/pi/fetch-o2-media.sh
# Automatic deploy from GitHub is OFF by default (you deploy with zips in the Deploy panel).
# To switch it on:  sudo LLCT_GIT_AUTODEPLOY=1 bash /opt/llct-sites/pi/setup.sh
if [[ "${LLCT_GIT_AUTODEPLOY:-0}" == "1" ]]; then
  echo "*/5 * * * * root $REPO/pi/deploy.sh --auto >/dev/null 2>&1" > /etc/cron.d/llct-deploy
else
  rm -f /etc/cron.d/llct-deploy
fi
# web folders writable by the web server, so the Deploy panel can update them
install -d -m 770 -o www-data -g www-data /var/lib/llct/staging /var/lib/llct/backups
chown -R www-data:www-data $WEB/nexora $WEB/ae $WEB/o2iot $WEB/shared $WEB/net $WEB/dev
cat > /etc/logrotate.d/llct-deploy <<'EOF'
/var/log/llct-deploy.log { monthly rotate 6 compress missingok notifempty }
EOF

echo "== 6. Cloudflare Tunnel (cloudflared)"
if ! command -v cloudflared >/dev/null; then
  mkdir -p --mode=0755 /usr/share/keyrings
  curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg -o /usr/share/keyrings/cloudflare-main.gpg
  echo "deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main" > /etc/apt/sources.list.d/cloudflared.list
  apt-get update -q && apt-get install -y -q cloudflared
fi

cat <<'MSG'

=====================================================================
 Setup done. Remaining steps (see pi/README.md for details):
  1. sudo nano /etc/llct/config.php      → SMTP account + inbox password hash (+ optional Dev console password)
  2. Connect the tunnel — easiest from the Cloudflare dashboard:
       Zero Trust › Networks › Tunnels › Create tunnel (cloudflared) › name "llct-pi"
       copy the "sudo cloudflared service install <TOKEN>" line and run it here,
       then add the 8 public hostnames (each → HTTP  localhost:80).
  3. Copy the llct.net WordPress into /var/www/html/net (+ import its database).
  4. Test:  curl -H 'Host: llct.ae' http://localhost/api/health
  5. Dev console (health + deploy), office network only:  http://192.168.10.250/dev
=====================================================================
MSG
