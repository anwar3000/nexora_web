#!/usr/bin/env bash
# ============================================================================================
#  Keep the Raspberry Pi a ready fall-back: copy the live sites + data from THIS server back to the Pi.
#  Run ON THE SERVER (after move-to-server.sh and after switching the sites in Cloudflare):
#    sudo bash /opt/llct-sites/pi/sync-to-pi.sh            ← copy now
#    sudo bash /opt/llct-sites/pi/sync-to-pi.sh --enable   ← every night at 02:30 (Dubai time of this server)
#    sudo bash /opt/llct-sites/pi/sync-to-pi.sh --disable  ← stop the nightly copy
#
#  IMPORTANT: if you switch the sites back to the Pi, run --disable first — otherwise the next night this server
#  would copy its (older) data over the Pi's newer enquiries / WordPress changes.
#  Copies: site folders (wp-config.php excluded), enquiries + visitor data, the WordPress database.
#  Options: LLCT_PI=192.168.10.250  LLCT_PI_USER=pi
# ============================================================================================
set -euo pipefail
PI=${LLCT_PI:-192.168.10.250}; PIU=${LLCT_PI_USER:-pi}
REPO=/opt/llct-sites; WEB=/var/www/html; VAR=/var/lib/llct
LOG=/var/log/llct-sync-to-pi.log; CRON=/etc/cron.d/llct-sync-to-pi
[[ $EUID -eq 0 ]] || { echo "Please run with sudo."; exit 1; }
case "${1:-}" in
  --enable)  echo "30 2 * * * root bash $REPO/pi/sync-to-pi.sh >> $LOG 2>&1" > "$CRON"; echo "nightly copy to the Pi enabled (02:30) — log: $LOG"; exit 0 ;;
  --disable) rm -f "$CRON"; echo "nightly copy to the Pi disabled"; exit 0 ;;
esac
log() { echo "$(date '+%F %T') $*"; }
SSHO=(-n -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15)
P() { ssh "${SSHO[@]}" "$PIU@$PI" "$@"; }
IP=$( (hostname -I 2>/dev/null || true) | awk '{print $1}')

log "sync to the Pi $PI started"
P 'sudo -n true' || { log "ERROR: cannot log in to $PIU@$PI with the key (run move-to-server.sh once first)"; exit 1; }
RS=(rsync -a --delete --info=stats0 -e "ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15" --rsync-path="sudo rsync")

for s in nexora ae o2iot net shared; do
  [[ -d $WEB/$s ]] || continue
  "${RS[@]}" --exclude '.well-known/' --exclude 'wp-config.php' "$WEB/$s/" "$PIU@$PI:$WEB/$s/" </dev/null && log "  $s copied"
done
"${RS[@]}" --exclude 'staging/' --exclude 'backups/' --exclude 'wp-migrate/' --exclude 'wp-backups/' --exclude 'wp-from-pi.sql.gz' "$VAR/" "$PIU@$PI:$VAR/" </dev/null && log "  enquiries + visitor data copied"

if [[ -f $WEB/net/wp-config.php ]]; then
  DB=$(sed -n "s/.*'DB_NAME', *'\([^']*\)'.*/\1/p" $WEB/net/wp-config.php)
  if [[ -n $DB ]] && P "sudo mysql -N -e \"SHOW DATABASES LIKE '$DB'\" | grep -q ."; then
    mysqldump --single-transaction --default-character-set=utf8mb4 "$DB" | gzip -c | ssh -o BatchMode=yes "$PIU@$PI" "gunzip -c | sudo mysql '$DB'" && log "  WordPress database '$DB' copied"
    # the copy may carry this server's office address — give the Pi its own
    P "[ -x /usr/local/bin/wp ] && sudo -u www-data HOME=/tmp /usr/local/bin/wp --path=$WEB/net --skip-plugins --skip-themes search-replace 'http://$IP:4044' 'http://$PI:4044' --all-tables-with-prefix --precise --skip-columns=guid --quiet; true"
  else log "  WordPress database not on the Pi yet — skipped (run wordpress-fresh.sh or migrate there once)"; fi
fi
P "sudo chown -R www-data:www-data $WEB/nexora $WEB/ae $WEB/o2iot $WEB/net $WEB/shared $VAR 2>/dev/null; true"
log "sync to the Pi finished"
