#!/usr/bin/env bash
# Deploy all LLCT websites from the GitHub repo to the Raspberry Pi.
#   sudo /opt/llct-sites/pi/deploy.sh          → pull + deploy now
#   sudo /opt/llct-sites/pi/deploy.sh --auto   → only if GitHub has new commits (run by cron every 5 min)
#   sudo /opt/llct-sites/pi/deploy.sh --force  → deploy even if nothing changed
#
#   sites/nexora/public  → /var/www/html/nexora   (nexoracctv.com)
#   sites/ae/public      → /var/www/html/ae       (llct.ae)
#   sites/o2iot/public   → /var/www/html/o2iot    (o2iot.ae)
#   core/api, core/data  → /var/www/html/shared/  (/api and /shared/data on every site)
#   core/wordpress/*.php → /var/www/html/net/wp-content/mu-plugins/   (llct.net — WordPress itself is NOT touched)
set -euo pipefail

REPO=${LLCT_REPO:-/opt/llct-sites}
WEB=${LLCT_WEB:-/var/www/html}
BRANCH=${LLCT_BRANCH:-main}
LOG=/var/log/llct-deploy.log
MODE=${1:-}

log() { echo "$(date '+%F %T') $*" | tee -a "$LOG"; }
cd "$REPO"

old=$(git rev-parse HEAD)
git fetch -q origin "$BRANCH"
new=$(git rev-parse "origin/$BRANCH")
if [[ "$MODE" == "--auto" && "$old" == "$new" ]]; then exit 0; fi
git reset -q --hard "origin/$BRANCH"
log "deploying ${new:0:7} (was ${old:0:7})"

# Optional: rebuild HTML from sources (the built files are committed, so this is only a safety net)
if [[ "${LLCT_BUILD:-0}" == "1" ]] && command -v python3 >/dev/null; then python3 build.py >>"$LOG" 2>&1 || log "build failed — deploying committed files"; fi

RSYNC="rsync -a --delete --chmod=D755,F644"
for site in nexora ae o2iot; do
  mkdir -p "$WEB/$site"
  $RSYNC --exclude '.well-known/' "sites/$site/public/" "$WEB/$site/"
  log "  $site → $WEB/$site"
done

mkdir -p "$WEB/shared"
$RSYNC core/api/  "$WEB/shared/api/"
$RSYNC core/data/ "$WEB/shared/data/"
log "  shared api + data → $WEB/shared"

# llct.net (WordPress): only install/refresh the LLCT must-use plugin
if [[ -d "$WEB/net/wp-content" ]]; then
  mkdir -p "$WEB/net/wp-content/mu-plugins"
  install -m 644 core/wordpress/llct-shared.php "$WEB/net/wp-content/mu-plugins/llct-shared.php"
  chown -R www-data:www-data "$WEB/net/wp-content/mu-plugins"
  log "  WordPress mu-plugin → $WEB/net/wp-content/mu-plugins"
fi

chown -R root:www-data "$WEB/nexora" "$WEB/ae" "$WEB/o2iot" "$WEB/shared"
log "done"
