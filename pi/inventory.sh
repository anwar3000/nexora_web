#!/usr/bin/env bash
# Read-only inventory of what a machine is hosting — run on the Raspberry Pi AND on the Pi Cloud server, send both.
#   curl -fsSL https://raw.githubusercontent.com/anwar3000/nexora_web/main/pi/inventory.sh | sudo bash > ~/inventory-$(hostname).txt
# Changes nothing. Prints no passwords, tokens or file contents with secrets.
set -uo pipefail
sec() { echo; echo "==================== $* ===================="; }
have() { command -v "$1" >/dev/null 2>&1; }

sec "machine"
echo "host: $(hostname)   date: $(date '+%F %T %Z')"
. /etc/os-release 2>/dev/null; echo "os: ${PRETTY_NAME:-?} · kernel $(uname -r) · $(uname -m)"
echo "model: $( (tr -d "\0" < /proc/device-tree/model) 2>/dev/null || cat /sys/class/dmi/id/product_name 2>/dev/null || echo ?)"
echo "cpu: $(nproc) cores · ram: $(free -h | awk '/Mem:/{print $2" total, "$7" available"}') · uptime: $(uptime -p 2>/dev/null)"
echo "ips: $(hostname -I 2>/dev/null)"
have php && echo "php: $(php -r 'echo PHP_VERSION;')"
have apache2 && echo "apache: $(apache2 -v 2>/dev/null | head -1)"
have nginx && echo "nginx: $(nginx -v 2>&1)"
have mysql && echo "mariadb/mysql: $(mysql --version 2>/dev/null)"
have docker && echo "docker: $(docker --version 2>/dev/null)"
have node && echo "node: $(node -v)"
have cloudflared && echo "cloudflared: $(cloudflared --version 2>/dev/null | head -1)"

sec "disks"
df -hT -x tmpfs -x devtmpfs -x squashfs -x overlay 2>/dev/null

sec "listening ports (port · program)"
ss -ltnpH 2>/dev/null | awk '{print $4, $6}' | sed -E 's/users:\(\("([^"]+)".*/\1/' | sort -t: -k2 -n -u | awk '{printf "  %-28s %s\n", $1, $2}'

sec "running services (non-system)"
systemctl list-units --type=service --state=running --no-legend --no-pager 2>/dev/null | awk '{print $1}' \
 | grep -vE '^(systemd-|dbus|getty|serial-getty|user@|polkit|udisks|upower|accounts-daemon|avahi|bluetooth|cron|rsyslog|ssh|ModemManager|NetworkManager|wpa_supplicant|dhcpcd|triggerhappy|rtkit|colord|cups|packagekit|snapd|unattended|thermald|irqbalance|fwupd|switcheroo|power-profiles|multipathd|networkd-dispatcher|kerneloops|whoopsie|gdm|lightdm|hciuart|rng-tools|alsa|getty|plymouth|e2scrub|keyboard|console|kmod|setvbuf|raspi-config|rpi-)' | sed 's/^/  /'

sec "cloudflare tunnel"
if systemctl list-unit-files 2>/dev/null | grep -q '^cloudflared'; then
  systemctl is-active cloudflared 2>/dev/null | sed 's/^/  state: /'
  systemctl cat cloudflared 2>/dev/null | grep ExecStart | sed -E 's/(--token[ =])[^ ]+/\1<hidden>/; s/^/  /'
  t=$( (cat /etc/cloudflared/token 2>/dev/null || true) | base64 -d 2>/dev/null | grep -o '"t":"[^"]*"' ); [[ -n $t ]] && echo "  tunnel id: ${t#*:}"
  journalctl -u cloudflared --no-pager 2>/dev/null | grep "Updated to new configuration" | tail -1 \
    | grep -oE 'hostname\\?":\\?"[^"\\]+\\?"(, \\?"path\\?":\\?"[^"\\]+\\?")?, \\?"service\\?":\\?"[^"\\]+' | sed -E 's/\\//g; s/"hostname":"//; s/", "path":"/  path /; s/", "service":"/  →  /; s/^/  route: /'
  [[ -f /etc/cloudflared/config.yml ]] && { echo "  config.yml ingress:"; grep -E 'hostname|service' /etc/cloudflared/config.yml | sed 's/^/    /'; }
else echo "  cloudflared not installed as a service"; fi

sec "apache sites"
have apache2ctl && apache2ctl -S 2>&1 | grep -vE '^(ServerRoot|Main DocumentRoot|Main ErrorLog|Mutex|PidFile|Define|User|Group)' | sed 's/^/  /' | head -40
have apache2ctl && { echo "  enabled: $(ls /etc/apache2/sites-enabled 2>/dev/null | tr '\n' ' ')"; }

sec "nginx sites"
have nginx && ls /etc/nginx/sites-enabled 2>/dev/null | sed 's/^/  /' || echo "  (none)"

sec "web folders (/var/www/html)"
for d in /var/www/html/*/ /var/www/*/; do [[ -d $d ]] && printf "  %-34s %s\n" "$d" "$(du -sh "$d" 2>/dev/null | cut -f1)"; done | sort -u
for s in nexora ae o2iot net shared dev; do f=/var/www/html/$s/version.json; [[ -f $f ]] && echo "  $s version: $(cat $f | tr -d '\n' | cut -c1-120)"; done
[[ -f /var/www/html/shared/api/VERSION ]] && echo "  shared api version: $(cat /var/www/html/shared/api/VERSION)"
[[ -f /var/www/html/net/wp-includes/version.php ]] && echo "  wordpress: $(grep -oE "wp_version = '[^']+'" /var/www/html/net/wp-includes/version.php)"

sec "LLCT data"
ls -la /var/lib/llct 2>/dev/null | sed 's/^/  /'
[[ -f /etc/llct/config.php ]] && echo "  /etc/llct/config.php present (contents not shown)"
[[ -d /opt/llct-sites/.git ]] && echo "  /opt/llct-sites at $(git -C /opt/llct-sites rev-parse --short HEAD 2>/dev/null)"

sec "databases"
if have mysql; then mysql -N -e "SELECT table_schema, ROUND(SUM(data_length+index_length)/1048576,1) FROM information_schema.tables GROUP BY table_schema" 2>/dev/null \
  | grep -vE '^(information_schema|performance_schema|mysql|sys)\b' | awk '{printf "  %-24s %s MB\n", $1, $2}'; fi

sec "docker containers"
have docker && docker ps --format '  {{.Names}}  ·  {{.Image}}  ·  {{.Ports}}' 2>/dev/null || echo "  (none)"

sec "pm2 / node apps"
for u in $(ls /home); do have pm2 && sudo -u "$u" pm2 jlist 2>/dev/null | grep -oE '"name":"[^"]+"' | sed "s/^/  $u: /"; done
pgrep -a node 2>/dev/null | sed -E 's/^/  /' | cut -c1-140

sec "scheduled jobs (cron)"
ls /etc/cron.d 2>/dev/null | sed 's/^/  cron.d: /'
for u in root $(ls /home); do crontab -l -u "$u" 2>/dev/null | grep -vE '^\s*(#|$)' | sed -E "s/(pass(word)?|token|key)=[^ ]+/\1=<hidden>/Ig; s/^/  $u: /"; done

echo; echo "==================== end ===================="
