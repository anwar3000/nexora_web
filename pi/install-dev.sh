#!/usr/bin/env bash
# ============================================================================================
#  Install ONLY the LLCT Dev console (health + zip deploys) on any Debian/Ubuntu machine,
#  on its own port — it does not touch port 80, other web servers or apps already running.
#
#    curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/install-dev.sh | sudo bash
#
#  Or from a zip copied over (no GitHub needed):   sudo bash install-dev.sh ~/dev-v1.1.11.zip
#  Then open  http://<this machine>:4040   (office network only)
#  Options:  LLCT_DEV_PORT=4040  LLCT_LAN=192.168.10.0/24  LLCT_DEV_PASS=…  LLCT_YES=1
#  Safe to run again: updates the console, keeps your settings.
# ============================================================================================
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
REPO_URL=https://github.com/anwar3000/nexora_web
REPO=/opt/llct-sites
WEB=/var/www/html
CONF=/etc/llct/config.php
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; N=$'\e[0m'
step() { echo; echo "${B}== $*${N}"; }
ok()   { echo "   ${G}✔${N} $*"; }
warn() { echo "   ${Y}!${N} $*"; }
die()  { echo "   ${R}✘ $*${N}"; exit 1; }
TTY=/dev/tty; [[ -r $TTY ]] || TTY=/dev/null
ask()  { local q=$1 def=${2:-} a; [[ "${LLCT_YES:-0}" == 1 || $TTY == /dev/null ]] && { echo "$def"; return; }
         read -r -p "   $q${def:+ [$def]}: " a <"$TTY" || true; echo "${a:-$def}"; }
asks() { local q=$1 a; [[ "${LLCT_YES:-0}" == 1 || $TTY == /dev/null ]] && { echo ""; return; }
         read -r -s -p "   $q: " a <"$TTY" || true; echo >&2; echo "$a"; }
[[ $EUID -eq 0 ]] || die "Please run with sudo."
ZIP=${1:-}; [[ -z $ZIP || -f $ZIP ]] || die "zip not found: $ZIP"
port_user() { ss -ltnpH "sport = :$1" 2>/dev/null | sed -nE 's/.*users:\(\("([^"]+)".*/\1/p' | head -1; }

echo "${B}LLCT Dev console — installer${N}  ($(hostname), $(. /etc/os-release; echo "$PRETTY_NAME"))"
IP=$( (hostname -I 2>/dev/null || true) | awk '{print $1}')

# ------------------------------------------------------------------------------------------
step "1. Port"
PORT=${LLCT_DEV_PORT:-4040}
U=$(port_user "$PORT")
if [[ -n $U && $U != apache2 ]]; then die "port $PORT is already used by '$U' — run again with LLCT_DEV_PORT=<free port>"; fi
ok "Dev console will use port $PORT"
APACHE_NEW=0; command -v apache2 >/dev/null || APACHE_NEW=1
P80=$(port_user 80)
if [[ -n $P80 && $P80 != apache2 ]]; then warn "port 80 is used by '$P80' — Apache will NOT listen on 80 (nothing changes for '$P80')"; fi

# ------------------------------------------------------------------------------------------
step "2. Apache + PHP"
if [[ $APACHE_NEW == 1 ]]; then
  # don't let the package start Apache on port 80 before we configure it
  printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d; chmod +x /usr/sbin/policy-rc.d
  trap 'rm -f /usr/sbin/policy-rc.d' EXIT
fi
apt-get update -qq || warn "apt-get update reported problems — continuing"
apt-get install -y -qq apache2 libapache2-mod-php php-cli php-sqlite3 php-zip php-mbstring php-xml git curl ca-certificates unzip >/dev/null \
  || die "package install failed"
rm -f /usr/sbin/policy-rc.d; trap - EXIT
a2enmod -q rewrite headers setenvif alias >/dev/null
for d in /etc/php/*/apache2/conf.d; do   # zip uploads up to 512 MB (PHP's default is 2 MB)
  printf 'upload_max_filesize = 512M\npost_max_size = 520M\nmax_execution_time = 600\nmax_input_time = 600\nmemory_limit = 256M\n' > "$d/99-llct.ini"
done
ok "PHP $(php -r 'echo PHP_VERSION;') · $(apache2 -v | head -1 | sed 's/Server version: //')"

# Apache must not grab port 80 if something else owns it (or if Apache was only installed for this)
if [[ -n $P80 && $P80 != apache2 ]] || { [[ $APACHE_NEW == 1 ]] && [[ -z $P80 ]] && [[ "${LLCT_KEEP_80:-0}" != 1 ]]; }; then
  sed -i -E 's/^(\s*Listen\s+80)\s*$/# \1   # disabled by LLCT install-dev.sh/' /etc/apache2/ports.conf
  a2dissite -q 000-default >/dev/null 2>&1 || true
  ok "Apache not listening on port 80"
fi
grep -qE "^\s*Listen\s+$PORT\s*$" /etc/apache2/ports.conf || echo "Listen $PORT" >> /etc/apache2/ports.conf

# ------------------------------------------------------------------------------------------
step "3. Dev console files"
mkdir -p "$WEB/dev"
if [[ -n $ZIP ]]; then
  TMPD=$(mktemp -d); unzip -q -o "$ZIP" -d "$TMPD"
  SRC=$TMPD; [[ -f $SRC/index.php ]] || SRC=$(dirname "$(find "$TMPD" -name index.php -path '*dev*' | head -1)" 2>/dev/null || echo "$TMPD")
  [[ -f $SRC/index.php && -f $SRC/lib.php ]] || die "this zip does not look like the Dev console (no index.php / lib.php)"
  cp -a "$SRC/." "$WEB/dev/"; rm -rf "$TMPD"; FROM="zip $(basename "$ZIP")"
else
  if [[ -d $REPO/.git ]]; then git -C "$REPO" fetch -q origin main && git -C "$REPO" reset -q --hard origin/main
  else rm -rf "$REPO"; git clone -q --depth 20 "$REPO_URL" "$REPO"; fi
  cp -a "$REPO/dev/." "$WEB/dev/"; FROM="git $(git -C "$REPO" rev-parse --short HEAD)"
fi
install -d -m 770 -o www-data -g www-data /var/lib/llct /var/lib/llct/staging /var/lib/llct/backups
for d in nexora ae o2iot net shared; do mkdir -p "$WEB/$d"; chown -R www-data:www-data "$WEB/$d"; done   # deploy targets writable
chown -R www-data:www-data "$WEB/dev"
usermod -aG video www-data 2>/dev/null || true
ok "installed in $WEB/dev  (version $(cat "$WEB/dev/VERSION" 2>/dev/null || echo ?), from $FROM)"

# ------------------------------------------------------------------------------------------
step "4. Office network + settings"
DETECTED=$( (ip -o -4 route show scope link 2>/dev/null || true) | awk '$1 ~ /\// && $1 !~ /^(169\.254|172\.1[6-9]|172\.2|172\.3|10\.)/ {print $1; exit}')
LAN=${LLCT_LAN:-$(ask "Office network allowed to open it (CIDR)" "${DETECTED:-192.168.10.0/24}")}
mkdir -p /etc/llct
if [[ ! -f $CONF ]]; then
  if [[ -f $REPO/pi/config.sample.php ]]; then install -m 640 -o root -g www-data "$REPO/pi/config.sample.php" "$CONF"
  else printf '<?php\nreturn [];\n' > "$CONF"; fi
fi
DEV_PASS=${LLCT_DEV_PASS:-}
if [[ -z $DEV_PASS ]] && ! grep -qE "'dev_password_hash'\s*=>\s*'\\\$" "$CONF"; then
  DEV_PASS=$(asks "Dev console password (optional — Enter for none, office network only)")
fi
LAN=$LAN DEV_PASS=$DEV_PASS php -r '
  $f = $argv[1]; $c = @include $f; if (!is_array($c)) $c = [];
  $c["dev_allow_ips"] = [getenv("LAN")];
  if (getenv("DEV_PASS") !== "" && getenv("DEV_PASS") !== false) $c["dev_password_hash"] = password_hash(getenv("DEV_PASS"), PASSWORD_DEFAULT);
  if (($c["smtp_pass"] ?? "") === "CHANGE-ME") { $c["smtp_host"] = ""; $c["smtp_pass"] = ""; }
  $c += ["dev_password_hash" => "", "admin_password_hash" => ""];
  file_put_contents($f, "<?php\n/* LLCT settings — updated by install-dev.sh " . date("Y-m-d H:i") . " */\nreturn " . var_export($c, true) . ";\n");
' "$CONF"
chown root:www-data "$CONF"; chmod 640 "$CONF"
ok "allowed: $LAN"

cat > /etc/apache2/sites-available/llct-dev.conf <<CONF
# LLCT Dev console — office network only:  http://$IP:$PORT
<VirtualHost *:$PORT>
    ServerName llct-dev
    DocumentRoot $WEB/dev
    <Directory $WEB/dev>
        Options -Indexes
        AllowOverride All
        Require ip $LAN
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/llct-dev-error.log
    CustomLog \${APACHE_LOG_DIR}/llct-dev-access.log combined
</VirtualHost>
CONF
a2ensite -q llct-dev >/dev/null

# ------------------------------------------------------------------------------------------
step "5. Start and test"
apache2ctl configtest >/dev/null 2>&1 || { apache2ctl configtest; die "Apache configuration error"; }
systemctl enable -q apache2 && systemctl restart apache2 && ok "Apache running"
sleep 1
CODE=$(curl -s -o /dev/null -w '%{http_code}' "http://$IP:$PORT/" || echo 000)
[[ $CODE == 200 ]] && ok "Dev console answers on http://$IP:$PORT (HTTP 200)" || warn "test answered HTTP $CODE — see: sudo tail -n 20 /var/log/apache2/llct-dev-error.log"
if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q "Status: active"; then
  ufw allow from "$LAN" to any port "$PORT" proto tcp >/dev/null && ok "firewall (ufw): port $PORT opened for $LAN"
fi
[[ -n ${P80:-} ]] && ok "port 80 still belongs to '${P80}' — untouched"

cat <<MSG

   ${B}Done.${N}  Open on the office network:  ${B}http://$IP:$PORT${N}
     Health: this machine's CPU, temperature, RAM, load, disks, network, services, processes
     Deploy: upload site zips (targets: $WEB/nexora, ae, o2iot, net, shared, dev)
   Watch other services on the Health page: add to $CONF, e.g.
     'dev_services' => ['apache2' => 'Apache', 'cloudflared' => 'Cloudflare Tunnel', 'picloud' => 'Pi Cloud', 'docker' => 'Docker (Immich)'],
   Update the console later: run this installer again.

MSG
