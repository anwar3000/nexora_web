#!/usr/bin/env bash
# ============================================================================================
#  LLCT websites — ONE-COMMAND INSTALLER for a Raspberry Pi (new or existing)
#
#    curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/install.sh | sudo bash
#
#  Installs everything: Apache + PHP, the 4 websites (nexoracctv.com, llct.ae, o2iot.ae, llct.net),
#  the shared API + enquiry inbox, the Dev console (health + zip deploys), site ports 4041-4044,
#  Cloudflare Tunnel, passwords and e-mail settings — then tests it all and prints a summary.
#  Safe to run again (it keeps your settings and only adds what is missing).
#
#  Unattended (no questions): set any of these before running —
#    LLCT_YES=1  LLCT_INBOX_PASS=…  LLCT_DEV_PASS=…  LLCT_TUNNEL_TOKEN=…
#    LLCT_SMTP_HOST=…  LLCT_SMTP_PORT=587  LLCT_SMTP_USER=…  LLCT_SMTP_PASS=…  LLCT_MAIL_FROM=…
#    LLCT_LAN=192.168.10.0/24   (office network allowed to open the Dev console and site ports)
# ============================================================================================
set -euo pipefail
REPO_URL=${LLCT_REPO_URL:-https://github.com/anwar3000/nexora_web}
REPO=/opt/llct-sites
export DEBIAN_FRONTEND=noninteractive
CONF=/etc/llct/config.php
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; N=$'\e[0m'
step() { echo; echo "${B}== $*${N}"; }
ok()   { echo "   ${G}✔${N} $*"; }
warn() { echo "   ${Y}!${N} $*"; }
bad()  { echo "   ${R}✘${N} $*"; }
TTY=/dev/tty; [[ -r $TTY ]] || TTY=/dev/null
ask()  { local q=$1 def=${2:-} a; [[ "${LLCT_YES:-0}" == 1 || $TTY == /dev/null ]] && { echo "$def"; return; }
         read -r -p "   $q${def:+ [$def]}: " a <"$TTY" || true; echo "${a:-$def}"; }
asks() { local q=$1 a; [[ "${LLCT_YES:-0}" == 1 || $TTY == /dev/null ]] && { echo ""; return; }
         read -r -s -p "   $q: " a <"$TTY" || true; echo >&2; echo "$a"; }

[[ $EUID -eq 0 ]] || { echo "Please run with sudo:  curl -fsSL …/install.sh | sudo bash"; exit 1; }

echo "${B}LLCT websites — Raspberry Pi installer${N}"
. /etc/os-release 2>/dev/null || true
MODEL=$( (tr -d '\0' < /proc/device-tree/model) 2>/dev/null || uname -m)
echo "   Device: $MODEL"
echo "   System: ${PRETTY_NAME:-unknown} ($(uname -m))"
case "${VERSION_CODENAME:-}" in
  buster|stretch) warn "This is an old system (${VERSION_CODENAME}, no more security updates). It works, but for public websites"
                  warn "a fresh 64-bit Raspberry Pi OS Bookworm is recommended. Continuing." ;;
esac

# ------------------------------------------------------------------------------------------
step "1/7  Download / update the website code"
apt-get update -qq || warn "apt-get update reported problems — continuing"
apt-get install -y -qq git curl ca-certificates >/dev/null
if [[ -d $REPO/.git ]]; then
  git -C "$REPO" fetch -q origin main && git -C "$REPO" reset -q --hard origin/main
  ok "updated $REPO to $(git -C "$REPO" rev-parse --short HEAD)"
else
  rm -rf "$REPO"; git clone -q --depth 50 "$REPO_URL" "$REPO"
  ok "downloaded to $REPO ($(git -C "$REPO" rev-parse --short HEAD))"
fi
VERSION=$(tr -d '\n' < "$REPO/core/VERSION")

# ------------------------------------------------------------------------------------------
step "2/7  Install Apache, PHP, websites, Dev console, Cloudflare Tunnel (takes a few minutes)"
bash "$REPO/pi/setup.sh" > /var/log/llct-install.log 2>&1 && ok "setup finished (details: /var/log/llct-install.log)" \
  || { bad "setup failed — last lines of /var/log/llct-install.log:"; tail -n 20 /var/log/llct-install.log; exit 1; }
PHPV=$(php -r 'echo PHP_VERSION;' 2>/dev/null || echo "?"); ok "PHP $PHPV · $( (apache2 -v 2>/dev/null || true) | head -1 | sed 's/Server version: //')"

# ------------------------------------------------------------------------------------------
step "3/7  Office network (who may open the Dev console and the site ports)"
IP=$( (hostname -I 2>/dev/null || true) | awk '{print $1}')
DETECTED=$( (ip -o -4 route show scope link 2>/dev/null || true) | awk '$1 ~ /\// && $1 !~ /^169\.254/ {print $1; exit}')
LAN=${LLCT_LAN:-$(ask "Office network (CIDR)" "${DETECTED:-192.168.10.0/24}")}
for f in /etc/apache2/sites-available/000-default.conf /etc/apache2/sites-available/llct-preview.conf; do
  [[ -f $f ]] && sed -i -E "s#Require ip [0-9.]+/[0-9]+#Require ip $LAN#" "$f"
done
ok "allowed: $LAN  (this Pi: $IP)"
[[ "$IP" == 192.168.10.250 ]] || warn "Tip: reserve a fixed address for this Pi on the router (e.g. 192.168.10.250)."

# ------------------------------------------------------------------------------------------
step "4/7  Passwords and e-mail  (stored in $CONF — Enter keeps the current value)"
mkdir -p /etc/llct
[[ -f $CONF ]] || install -m 640 -o root -g www-data "$REPO/pi/config.sample.php" "$CONF"
cur() { php -r '$c = @include $argv[1]; echo is_array($c) && isset($c[$argv[2]]) ? $c[$argv[2]] : "";' "$CONF" "$1" 2>/dev/null || true; }

INBOX_PASS=${LLCT_INBOX_PASS:-}
if [[ -z $INBOX_PASS && -z "$(cur admin_password_hash)" ]]; then
  INBOX_PASS=$(asks "Password for the enquiry inbox (/api/admin/) — required")
  [[ -n $INBOX_PASS ]] || warn "no inbox password set — you can run this installer again later"
elif [[ -z $INBOX_PASS ]]; then ok "inbox password already set"; fi
DEV_PASS=${LLCT_DEV_PASS:-}
if [[ -z $DEV_PASS && -z "$(cur dev_password_hash)" ]]; then
  DEV_PASS=$(asks "Password for the Dev console (optional — Enter for none, office network only)")
fi
SMTP_HOST=${LLCT_SMTP_HOST:-}; SMTP_PORT=${LLCT_SMTP_PORT:-}; SMTP_USER=${LLCT_SMTP_USER:-}; SMTP_PASS=${LLCT_SMTP_PASS:-}; MAIL_FROM=${LLCT_MAIL_FROM:-}
if [[ -z $SMTP_HOST && ( -z "$(cur smtp_pass)" || "$(cur smtp_pass)" == CHANGE-ME ) ]]; then
  echo "   E-mail for contact forms (enquiries are always saved in the inbox even without e-mail)."
  SMTP_HOST=$(ask "SMTP server (Enter to skip)" "")
  if [[ -n $SMTP_HOST ]]; then
    SMTP_PORT=$(ask "SMTP port (587 = TLS, 465 = SSL)" "587")
    SMTP_USER=$(ask "SMTP user (e-mail address)" "website@llct.net")
    SMTP_PASS=$(asks "SMTP password")
    MAIL_FROM=$(ask "Send from" "$SMTP_USER")
  fi
fi
LLCT_LAN_V=$LAN INBOX_PASS=$INBOX_PASS DEV_PASS=$DEV_PASS SMTP_HOST=$SMTP_HOST SMTP_PORT=$SMTP_PORT SMTP_USER=$SMTP_USER SMTP_PASS=$SMTP_PASS MAIL_FROM=$MAIL_FROM \
php -r '
  $f = $argv[1]; $c = @include $f; if (!is_array($c)) $c = [];
  $e = function ($k) { $v = getenv($k); return $v === false ? "" : $v; };
  if ($e("INBOX_PASS") !== "") $c["admin_password_hash"] = password_hash($e("INBOX_PASS"), PASSWORD_DEFAULT);
  if ($e("DEV_PASS")   !== "") $c["dev_password_hash"]   = password_hash($e("DEV_PASS"), PASSWORD_DEFAULT);
  if ($e("SMTP_HOST")  !== "") {
      $p = (int)($e("SMTP_PORT") ?: 587);
      $c["smtp_host"] = $e("SMTP_HOST"); $c["smtp_port"] = $p; $c["smtp_secure"] = $p === 465 ? "ssl" : "tls";
      $c["smtp_user"] = $e("SMTP_USER"); $c["smtp_pass"] = $e("SMTP_PASS"); $c["mail_from"] = $e("MAIL_FROM") ?: $e("SMTP_USER");
  }
  if (($c["smtp_pass"] ?? "") === "CHANGE-ME") { $c["smtp_host"] = ""; $c["smtp_pass"] = ""; }
  $c["dev_allow_ips"] = [$e("LLCT_LAN_V")];
  $c += ["admin_password_hash" => "", "dev_password_hash" => "", "mail_from_name" => "LLCT Websites"];
  file_put_contents($f, "<?php\n/* LLCT settings — written by pi/install.sh on " . date("Y-m-d H:i") . ". Re-run the installer to change passwords. */\nreturn " . var_export($c, true) . ";\n");
' "$CONF"
chown root:www-data "$CONF"; chmod 640 "$CONF"
php -l "$CONF" >/dev/null && ok "settings saved (passwords stored as hashes only)" || bad "settings file has an error — check $CONF"

# ------------------------------------------------------------------------------------------
step "5/7  Cloudflare Tunnel"
if systemctl is-active --quiet cloudflared 2>/dev/null; then
  ok "cloudflared is already running"
else
  echo "   Cloudflare › Zero Trust › Networks › Tunnels › Create tunnel (Cloudflared) › copy the long token"
  echo "   from the 'cloudflared service install <TOKEN>' line."
  TOKEN=${LLCT_TUNNEL_TOKEN:-$(asks "Tunnel token (Enter to skip for now)")}
  if [[ -n $TOKEN ]]; then
    cloudflared service install "$TOKEN" >/dev/null 2>&1 || true
    sleep 3; systemctl is-active --quiet cloudflared && ok "tunnel connected" || bad "tunnel did not start — check: sudo journalctl -u cloudflared -n 30"
  else warn "skipped — run the installer again with the token, or: sudo cloudflared service install <TOKEN>"; fi
fi

# ------------------------------------------------------------------------------------------
step "6/7  Restart and test"
apache2ctl configtest >/dev/null 2>&1 && ok "Apache configuration OK" || { bad "Apache configuration error:"; apache2ctl configtest || true; }
systemctl restart apache2 && ok "Apache restarted"
sleep 1
for p in "4041 nexoracctv.com" "4042 llct.ae" "4043 o2iot.ae" "4044 llct.net"; do
  set -- $p; code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$1/" || echo 000)
  case $code in
    200|301|302) ok "$2  → port $1  (HTTP $code)" ;;
    403|404) [[ $2 == llct.net ]] && warn "$2  → port $1  (HTTP $code — copy the WordPress site into /var/www/html/net)" || bad "$2 → port $1 (HTTP $code)" ;;
    *) bad "$2  → port $1  (HTTP $code)" ;;
  esac
done
H=$(curl -s "http://127.0.0.1:4042/api/health" || true)
[[ $H == *'"ok":true'* ]] && ok "shared API + database OK" || bad "shared API: ${H:-no answer}"
D=$(curl -s -o /dev/null -w '%{http_code}' "http://$IP/dev/" || echo 000)
[[ $D == 200 ]] && ok "Dev console OK" || warn "Dev console answered HTTP $D from $IP (it only opens from $LAN)"
for s in apache2 cloudflared mariadb cron; do systemctl is-active --quiet $s && ok "service $s running" || warn "service $s not running"; done

# ------------------------------------------------------------------------------------------
step "7/7  Done — version $VERSION"
cat <<MSG

   ${B}Office network${N}
     Dev console (health + deploys):  http://$IP/dev
     Previews:  nexoracctv.com http://$IP:4041 · llct.ae http://$IP:4042 · o2iot.ae http://$IP:4043 · llct.net http://$IP:4044

   ${B}Cloudflare › Zero Trust › Tunnels › your tunnel › Public hostnames${N}  (type HTTP)
     nexoracctv.com + www.nexoracctv.com  →  localhost:4041
     llct.ae        + www.llct.ae         →  localhost:4042
     o2iot.ae       + www.o2iot.ae        →  localhost:4043
     llct.net       + www.llct.net        →  localhost:4044

   ${B}Still to do (if not done yet)${N}
     • llct.net: copy the WordPress files to /var/www/html/net and import its database (pi/README.md › WordPress)
     • Updates from now on: Dev console › Deploy (upload the zips)
     • Run this installer again any time — it keeps your settings.

MSG
