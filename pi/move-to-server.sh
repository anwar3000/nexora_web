#!/usr/bin/env bash
# ============================================================================================
#  Move the LLCT websites from the Raspberry Pi to this server (e.g. the Pi Cloud server)
#  Run ON THE SERVER:
#    curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/move-to-server.sh | sudo bash
#    sudo bash /opt/llct-sites/pi/move-to-server.sh --check    ← only checks: SSH to the Pi, ports, sizes
#    sudo bash /opt/llct-sites/pi/move-to-server.sh --sync     ← copy the latest data again (just before switching)
#
#  Copies from the Pi (read-only there):  nexoracctv.com · llct.ae · o2iot.ae (incl. photos/PDFs) · llct.net WordPress
#  (files + database) · shared API + enquiries/visitor data · settings. Installs Apache/PHP/MariaDB, the same site ports
#  4041-4044 and the Dev console (port 4040), without touching port 80 or other apps on this server, then tests each site.
#  The Pi keeps running unchanged — switch in Cloudflare one site at a time, and switch back the same way.
#  Options: LLCT_PI=192.168.10.250  LLCT_PI_USER=pi
# ============================================================================================
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
MODE=${1:-}
PI=${LLCT_PI:-192.168.10.250}; PIU=${LLCT_PI_USER:-pi}
REPO=/opt/llct-sites; WEB=/var/www/html; VAR=/var/lib/llct
LOG=/var/log/llct-move.log
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; N=$'\e[0m'
step() { echo; echo "${B}== $*${N}"; }
ok()   { echo "   ${G}✔${N} $*"; }
warn() { echo "   ${Y}!${N} $*"; }
die()  { echo "   ${R}✘ $*${N}"; exit 1; }
[[ $EUID -eq 0 ]] || die "Please run with sudo."
exec > >(tee -a "$LOG") 2>&1
port_user() { ss -ltnpH "sport = :$1" 2>/dev/null | sed -nE 's/.*users:\(\("([^"]+)".*/\1/p' | head -1; }
IP=$( (hostname -I 2>/dev/null || true) | awk '{print $1}')
echo "${B}Move LLCT websites:  Pi $PI  →  this server ($(hostname), $IP)${N}   $(date '+%F %T')   ${MODE:-full}"

# ------------------------------------------------------------------------------------------
step "1. SSH access to the Pi (key login, asked once)"
command -v ssh >/dev/null || apt-get install -y -qq openssh-client >/dev/null
[[ -f /root/.ssh/id_ed25519 ]] || { mkdir -p /root/.ssh; ssh-keygen -q -t ed25519 -N '' -f /root/.ssh/id_ed25519 -C "llct-move@$(hostname)"; }
SSHO=(-n -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=10)
if ! ssh "${SSHO[@]}" "$PIU@$PI" true 2>/dev/null </dev/null; then
  echo "   Enter the Pi's password for $PIU@$PI once — this server's key is added so it logs in without a password from now on:"
  ssh-copy-id -o StrictHostKeyChecking=accept-new -i /root/.ssh/id_ed25519.pub "$PIU@$PI" </dev/tty || die "could not log in to $PIU@$PI"
fi
P() { ssh "${SSHO[@]}" "$PIU@$PI" "$@"; }
P 'sudo -n true' 2>/dev/null || die "user $PIU on the Pi needs passwordless sudo (default on Raspberry Pi OS)"
ok "logged in to $PIU@$PI ($(P hostname)) with sudo"
P 'command -v rsync >/dev/null' || die "rsync is missing on the Pi (sudo apt-get install rsync)"

# ------------------------------------------------------------------------------------------
step "2. What will be copied"
SIZES=$(P "sudo du -sm $WEB/nexora $WEB/ae $WEB/o2iot $WEB/net $WEB/shared $VAR 2>/dev/null; true")
echo "$SIZES" | awk '{printf "   %-28s %6s MB\n", $2, $1}'
TOTAL=$(echo "$SIZES" | awk '{s+=$1} END{print s+0}')
FREE=$(df -Pm /var/www 2>/dev/null | awk 'NR==2{print $4}'); [[ -n $FREE ]] || FREE=$(df -Pm / | awk 'NR==2{print $4}')
ok "total ${TOTAL} MB · free here ${FREE} MB"
(( FREE > TOTAL * 2 + 1000 )) || die "not enough free space on this server"
WPDB=$(P "sudo sed -n \"s/.*'DB_NAME', *'\\([^']*\\)'.*/\\1/p\" $WEB/net/wp-config.php 2>/dev/null" || true)
[[ -n $WPDB ]] && ok "WordPress database on the Pi: $WPDB" || warn "no WordPress found on the Pi ($WEB/net) — llct.net will be skipped"
for p in 4040 4041 4042 4043 4044; do
  u=$(port_user $p); [[ -z $u || $u == apache2 ]] && continue
  die "port $p is used by '$u' on this server — free it first (the sites need 4040-4044)"
done
ok "ports 4040-4044 are free (or already ours)"
P80=$(port_user 80); [[ -n $P80 && $P80 != apache2 ]] && ok "port 80 belongs to '$P80' — it stays untouched"
[[ $MODE == --check ]] && { step "Check finished — nothing changed."; exit 0; }

# ------------------------------------------------------------------------------------------
if [[ $MODE != --sync ]]; then
  step "3. Install Apache + PHP + MariaDB and the Dev console (port 4040)"
  apt-get update -qq </dev/null || true; apt-get install -y -qq git curl rsync >/dev/null </dev/null
  if [[ -d $REPO/.git ]]; then git -C "$REPO" fetch -q origin main && git -C "$REPO" reset -q --hard origin/main
  else git clone -q --depth 20 https://github.com/anwar3000/nexora_web "$REPO"; fi
  LLCT_YES=1 LLCT_LAN=${LLCT_LAN:-192.168.10.0/24} bash "$REPO/pi/install-dev.sh" </dev/null | sed 's/^/   /' | grep -E "✔|!|✘" || true
  apt-get install -y -qq mariadb-server php-mysql php-curl php-gd php-intl >/dev/null </dev/null || die "package install failed"
  a2enmod -q rewrite headers remoteip deflate expires setenvif alias macro env >/dev/null
  # shared /api include — trust the Pi and this server as tunnel sources, so visitors' real IPs are logged
  sed -E "s#^RemoteIPInternalProxy .*#RemoteIPInternalProxy 127.0.0.1 ::1 $PI $IP#" "$REPO/pi/apache/llct-shared.conf" > /etc/apache2/llct-shared.conf
  install -m 644 "$REPO/pi/apache/llct-preview.conf" /etc/apache2/sites-available/llct-preview.conf
  a2ensite -q llct-preview >/dev/null
  for d in /etc/php/*/apache2/conf.d; do printf 'upload_max_filesize = 512M\npost_max_size = 520M\nmax_execution_time = 600\nmemory_limit = 256M\n' > "$d/99-llct.ini"; done
  systemctl enable -q mariadb; systemctl start mariadb
  ok "installed (PHP $(php -r 'echo PHP_VERSION;'))"
fi

# ------------------------------------------------------------------------------------------
step "4. Copy the websites from the Pi"
RS=(rsync -a --delete --info=stats0 -e "ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=10" --rsync-path="sudo rsync")
for s in nexora ae o2iot net shared; do
  P "test -d $WEB/$s" || { warn "$s not on the Pi — skipped"; continue; }
  mkdir -p "$WEB/$s"
  "${RS[@]}" --exclude '.well-known/' "$PIU@$PI:$WEB/$s/" "$WEB/$s/" </dev/null && ok "$s ($(du -sh "$WEB/$s" | cut -f1))"
done
mkdir -p $VAR /etc/llct
"${RS[@]}" --exclude 'staging/' --exclude 'backups/' --exclude 'wp-migrate/' "$PIU@$PI:$VAR/" "$VAR/" </dev/null && ok "enquiries + visitor data ($VAR)"
if [[ ! -f /etc/llct/.from-pi ]]; then
  P "sudo cat /etc/llct/config.php" > /etc/llct/config.php.pi 2>/dev/null && {
    LAN=${LLCT_LAN:-192.168.10.0/24} php -r '$p = @include $argv[1]; $c = @include $argv[2]; if (!is_array($p)) exit(1); if (!is_array($c)) $c = [];
      foreach ($p as $k => $v) if ($k !== "dev_allow_ips" && ($k !== "dev_password_hash" || empty($c[$k]))) $c[$k] = $v;
      $c["dev_allow_ips"] = [getenv("LAN")];
      file_put_contents($argv[2], "<?php\n/* LLCT settings — copied from the Pi by move-to-server.sh " . date("Y-m-d H:i") . " */\nreturn " . var_export($c, true) . ";\n");' \
      /etc/llct/config.php.pi /etc/llct/config.php && touch /etc/llct/.from-pi && ok "settings (SMTP, inbox password) copied"; }
  rm -f /etc/llct/config.php.pi
fi
chown root:www-data /etc/llct/config.php 2>/dev/null || true; chmod 640 /etc/llct/config.php 2>/dev/null || true
chown -R www-data:www-data "$WEB"/{nexora,ae,o2iot,net,shared} $VAR 2>/dev/null || true

# ------------------------------------------------------------------------------------------
if [[ -n $WPDB ]]; then
  step "5. WordPress database ($WPDB)"
  WPU=$(sed -n "s/.*'DB_USER', *'\([^']*\)'.*/\1/p" $WEB/net/wp-config.php); WPP=$(sed -n "s/.*'DB_PASSWORD', *'\([^']*\)'.*/\1/p" $WEB/net/wp-config.php)
  P "sudo mysqldump --single-transaction --default-character-set=utf8mb4 '$WPDB' | gzip -c" > $VAR/wp-from-pi.sql.gz || die "database export on the Pi failed"
  mysql -e "CREATE DATABASE IF NOT EXISTS \`$WPDB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER IF NOT EXISTS '$WPU'@'localhost' IDENTIFIED BY '$WPP'; ALTER USER '$WPU'@'localhost' IDENTIFIED BY '$WPP';
            GRANT ALL PRIVILEGES ON \`$WPDB\`.* TO '$WPU'@'localhost'; FLUSH PRIVILEGES;"
  gunzip -c $VAR/wp-from-pi.sql.gz | mysql "$WPDB" && ok "imported ($(du -h $VAR/wp-from-pi.sql.gz | cut -f1) compressed) — same login as on the Pi"
  # before go-live WordPress uses the Pi's office address — use this server's address here
  if grep -q "$PI:4044" $WEB/net/wp-config.php; then
    sed -i "s#http://$PI:4044#http://$IP:4044#g" $WEB/net/wp-config.php
    if [[ -x /usr/local/bin/wp ]] || curl -fsSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; then
      chmod +x /usr/local/bin/wp
      sudo -u www-data HOME=/tmp wp --path=$WEB/net --skip-plugins --skip-themes search-replace "http://$PI:4044" "http://$IP:4044" --all-tables-with-prefix --precise --skip-columns=guid --quiet || true
    fi
    ok "WordPress address set to http://$IP:4044 for testing"
  fi
fi

# ------------------------------------------------------------------------------------------
step "6. Restart and test"
apache2ctl configtest >/dev/null 2>&1 || { apache2ctl configtest; die "Apache configuration error"; }
systemctl restart apache2
sleep 1
for x in "4041 nexoracctv.com nexora" "4042 llct.ae ae" "4043 o2iot.ae o2iot" "4044 llct.net net"; do
  set -- $x; [[ -d $WEB/$3 ]] || continue
  code=$(curl -s -o /tmp/llct-t.html -w '%{http_code}' -H "CF-Connecting-IP: 203.0.113.9" "http://127.0.0.1:$1/" || echo 000)
  v=$(grep -o 'v1\.[0-9]*\.[0-9]*' /tmp/llct-t.html | head -1)
  [[ $code == 200 ]] && ok "$2  →  port $1  (HTTP 200${v:+, $v})" || warn "$2  →  port $1  answered HTTP $code"
done
H=$(curl -s -H "Host: llct.ae" http://127.0.0.1:4042/api/health || true); [[ $H == *'"ok":true'* ]] && ok "shared API + database OK" || warn "shared API: ${H:-no answer}"
O2=$(ls $WEB/o2iot/assets/images 2>/dev/null | wc -l); ok "o2iot photos: $O2"

cat <<MSG

   ${B}Copied. Test on the office network first:${N}
     http://$IP:4041 nexoracctv.com · :4042 llct.ae · :4043 o2iot.ae · :4044 llct.net · Dev console http://$IP:4040

   ${B}Switch one site at a time${N} — Cloudflare › Zero Trust › Tunnels › (the Pi's tunnel) › Routes › edit › Service URL:
     nexoracctv.com (+ www)   http://localhost:4041   →   http://$IP:4041
     llct.ae (+ www)          http://localhost:4042   →   http://$IP:4042
     o2iot.ae (+ www)         http://localhost:4043   →   http://$IP:4043
     llct.net (+ www)         http://localhost:4044   →   http://$IP:4044

   ${B}Something wrong? Switch back${N}: put the Service URL back to http://localhost:404x — the Pi serves it again in seconds.

   Just before switching, copy the newest data again:   sudo bash $REPO/pi/move-to-server.sh --sync
   After switching, keep the Pi up to date for fall-back: sudo bash $REPO/pi/sync-to-pi.sh --enable
   Log: $LOG

MSG
