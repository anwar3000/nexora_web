#!/usr/bin/env bash
# ============================================================================================
#  Copy a WordPress site from another server (e.g. AWS) to this Raspberry Pi  →  llct.net
#
#  Run ON THE PI:
#    sudo bash /opt/llct-sites/pi/migrate-wordpress.sh --check     ← look only, changes nothing
#    sudo bash /opt/llct-sites/pi/migrate-wordpress.sh             ← copy
#
#  It asks for: the server address, SSH user, the AWS key file (.pem) and where WordPress lives there
#  (it searches the usual places itself). Then it:
#    1. reads the database login from the server's wp-config.php
#    2. exports the database and packs the files on the server, streams both to the Pi (nothing is changed there)
#    3. keeps a backup of anything already in /var/www/html/net (renamed, never deleted)
#    4. creates a local MariaDB database + user, imports, writes wp-config.php for the Pi
#    5. switches the site address to https://llct.net (old address replaced everywhere, with WP-CLI)
#    6. installs the LLCT shared-data plugin, fixes permissions, tests http://localhost:4044
#  The old server is only READ — it keeps running untouched until you switch llct.net in Cloudflare.
# ============================================================================================
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
CHECK=0; [[ "${1:-}" == "--check" ]] && CHECK=1
WEB=/var/www/html/net
NEW_URL=${LLCT_WP_URL:-https://llct.net}
DB=${LLCT_WP_DB:-llctnet}; DBUSER=${LLCT_WP_DBUSER:-llctnet}
WORK=/var/lib/llct/wp-migrate; mkdir -p "$WORK"; chmod 700 "$WORK"
LOG=/var/log/llct-wp-migrate.log
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; N=$'\e[0m'
step() { echo; echo "${B}== $*${N}"; }
ok()   { echo "   ${G}✔${N} $*"; }
warn() { echo "   ${Y}!${N} $*"; }
die()  { echo "   ${R}✘ $*${N}"; exit 1; }
TTY=/dev/tty; [[ -r $TTY ]] || TTY=/dev/null
ask()  { local q=$1 def=${2:-} a; read -r -p "   $q${def:+ [$def]}: " a <"$TTY" || true; echo "${a:-$def}"; }
confirm() { local a; read -r -p "   $1 [y/N]: " a <"$TTY" || true; [[ $a =~ ^[Yy] ]]; }
[[ $EUID -eq 0 ]] || die "Please run with sudo."

echo "${B}WordPress → Raspberry Pi (llct.net)${N}  $([[ $CHECK == 1 ]] && echo '— CHECK ONLY, nothing will be changed')"

# ------------------------------------------------------------------------------------------
step "1. Connect to the old server"
HOST=${LLCT_WP_HOST:-$(ask "Old server address (IP or name)" "54.255.225.220")}
SUSER=${LLCT_WP_SSHUSER:-$(ask "SSH user (AWS: ubuntu · admin · bitnami · ec2-user)" "ubuntu")}
KEY=${LLCT_WP_KEY:-$(ask "SSH key file on this Pi (the AWS .pem; Enter if you log in with a password)" "")}
SSHO=(-o StrictHostKeyChecking=accept-new -o ServerAliveInterval=30 -o ConnectTimeout=15)
[[ -n $KEY ]] && { [[ -f $KEY ]] || die "key file not found: $KEY"; chmod 600 "$KEY"; SSHO+=(-i "$KEY"); }
CTL="$WORK/ssh-%r@%h"; SSHO+=(-o ControlMaster=auto -o ControlPath="$CTL" -o ControlPersist=600)   # log in once
R() { ssh "${SSHO[@]}" "$SUSER@$HOST" "$@"; }
R true || die "could not log in to $SUSER@$HOST (check the address, user and key; AWS security group must allow SSH from this office)"
ok "logged in to $SUSER@$HOST ($(R 'hostname; ' 2>/dev/null | head -1))"
SUDO=""; R 'sudo -n true' 2>/dev/null && SUDO="sudo -n" && ok "sudo available on the server (can read all files)"

# ------------------------------------------------------------------------------------------
step "2. Find WordPress on the old server"
FOUND=$(R "$SUDO sh -c 'for d in /var/www/html /var/www/html/* /var/www/* /opt/bitnami/wordpress /opt/bitnami/apps/wordpress/htdocs /home/*/public_html /srv/www/*; do [ -f \"\$d/wp-config.php\" ] && echo \"\$d\"; done' 2>/dev/null | sort -u" || true)
if [[ -n $FOUND ]]; then echo "   WordPress found in:"; echo "$FOUND" | sed 's/^/     • /'; fi
SRC=${LLCT_WP_PATH:-$(ask "WordPress folder to copy" "$(echo "$FOUND" | head -1)")}
[[ -n $SRC ]] || die "no WordPress folder given"
R "$SUDO test -f '$SRC/wp-config.php'" || die "no wp-config.php in $SRC"
CFG=$(R "$SUDO cat '$SRC/wp-config.php'")
getdef() { printf '%s' "$CFG" | sed -n -E "s/^[[:space:]]*define\([[:space:]]*['\"]$1['\"][[:space:]]*,[[:space:]]*['\"](.*)['\"][[:space:]]*\);.*/\1/p" | head -1; }
SDB=$(getdef DB_NAME); SDBU=$(getdef DB_USER); SDBP=$(getdef DB_PASSWORD); SDBH=$(getdef DB_HOST)
PREFIX=$(printf '%s' "$CFG" | sed -n -E "s/^[[:space:]]*\\\$table_prefix[[:space:]]*=[[:space:]]*['\"]([^'\"]*)['\"].*/\1/p" | head -1); PREFIX=${PREFIX:-wp_}
[[ -n $SDB && -n $SDBU ]] || die "could not read the database settings from wp-config.php"
HP=${SDBH:-localhost}; DPORT=""; [[ $HP == *:* ]] && { DPORT="-P ${HP##*:}"; HP=${HP%%:*}; }
printf -v QPW '%q' "$SDBP"; printf -v QUS '%q' "$SDBU"; printf -v QDB '%q' "$SDB"; printf -v QHP '%q' "$HP"
DBLOGIN="-u $QUS -h $QHP $DPORT"
ok "database '$SDB' (user $SDBU @ ${SDBH:-localhost}), table prefix '$PREFIX'"
SIZE=$(R "$SUDO du -sm '$SRC' 2>/dev/null | cut -f1" || echo 0); [[ $SIZE =~ ^[0-9]+$ ]] || SIZE=0
SPHP=$(R "if command -v php >/dev/null; then php -r 'echo PHP_VERSION;'; elif [ -x /opt/bitnami/php/bin/php ]; then /opt/bitnami/php/bin/php -r 'echo PHP_VERSION;'; else echo '?'; fi" 2>/dev/null || echo "?")
WPV=$(R "$SUDO grep -oE \"wp_version = '[^']+'\" '$SRC/wp-includes/version.php'" 2>/dev/null | cut -d\' -f2 || echo "?")
DUMPBIN=$(R "command -v mysqldump || command -v mariadb-dump || ls /opt/bitnami/mysql/bin/mysqldump /opt/bitnami/mariadb/bin/mysqldump 2>/dev/null | head -1" | head -1)
[[ -n $DUMPBIN ]] || die "mysqldump not found on the server"
FREE=$(df -Pm /var/www | awk 'NR==2{print $4}')
PIPHP=$(php -r 'echo PHP_VERSION;')
ok "WordPress $WPV · files ${SIZE} MB · server PHP $SPHP · Pi PHP $PIPHP · free space on Pi ${FREE} MB"
(( FREE > SIZE * 3 + 500 )) || die "not enough free space on the Pi (needs about $((SIZE * 3 + 500)) MB)"
if [[ $SPHP != "?" ]] && php -r "exit(version_compare('$SPHP', PHP_VERSION, '>') ? 0 : 1);"; then
  warn "The old server has a NEWER PHP ($SPHP) than the Pi ($PIPHP). Some plugins/themes may not run on the Pi."
  warn "If the site shows errors after the copy, update the Pi to Raspberry Pi OS Bookworm (PHP 8.2)."
fi
MYSQLBIN=$(dirname "$DUMPBIN")/mysql
OLDURL=$(R "MYSQL_PWD=$QPW $MYSQLBIN $DBLOGIN -N -e \"SELECT option_value FROM ${PREFIX}options WHERE option_name='siteurl'\" $QDB" 2>/dev/null | tail -1 || true)
ok "current site address: ${OLDURL:-unknown}  →  new: $NEW_URL"

if [[ $CHECK == 1 ]]; then
  step "Check finished — nothing was changed."
  echo "   Run again without --check to copy."
  exit 0
fi

# ------------------------------------------------------------------------------------------
step "3. Copy database and files from the server (read-only there)"
confirm "Copy $SRC from $HOST to this Pi now?" || die "cancelled"
STAMP=$(date +%Y%m%d-%H%M%S)
echo "   exporting database…"
R "MYSQL_PWD=$QPW $DUMPBIN $DBLOGIN --single-transaction --quick --default-character-set=utf8mb4 --no-tablespaces $QDB | gzip -c" > "$WORK/db-$STAMP.sql.gz" \
  || die "database export failed"
ok "database: $(du -h "$WORK/db-$STAMP.sql.gz" | cut -f1) (compressed)"
echo "   copying files (${SIZE} MB — may take a while)…"
rm -rf "$WORK/files"; mkdir -p "$WORK/files"
R "$SUDO tar -C '$SRC' --exclude='./wp-content/cache' --exclude='./wp-content/*/cache' --exclude='./wp-content/updraft' --exclude='./wp-content/ai1wm-backups' --exclude='./wp-content/backups*' -czf - ." | tar -xzf - -C "$WORK/files" \
  || die "file copy failed"
ok "files: $(du -sh "$WORK/files" | cut -f1)"

# ------------------------------------------------------------------------------------------
step "4. Install on the Pi"
if [[ -d $WEB ]] && [[ -n "$(ls -A "$WEB" 2>/dev/null)" ]]; then
  mv "$WEB" "$WEB.before-$STAMP"; ok "existing $WEB kept as $WEB.before-$STAMP (nothing deleted)"
fi
mkdir -p "$WEB"; cp -a "$WORK/files/." "$WEB/"
DBPASS=$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 24)
if mysql -N -e "SHOW DATABASES LIKE '$DB'" | grep -q .; then
  mysqldump --single-transaction "$DB" | gzip -c > "$WORK/pi-$DB-before-$STAMP.sql.gz"
  ok "existing Pi database '$DB' backed up to $WORK/pi-$DB-before-$STAMP.sql.gz"
  confirm "Replace the existing Pi database '$DB' with the copied one?" || die "cancelled (files are in place, database unchanged)"
  mysql -e "DROP DATABASE \`$DB\`"
fi
mysql -e "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
          CREATE USER IF NOT EXISTS '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
          ALTER USER '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
          GRANT ALL PRIVILEGES ON \`$DB\`.* TO '$DBUSER'@'localhost'; FLUSH PRIVILEGES;"
# MySQL 8 dumps → MariaDB: replace the 0900 collations, drop MySQL-8-only /*!80xxx … */ statements
gunzip -c "$WORK/db-$STAMP.sql.gz" | sed -E 's/utf8mb4_0900_[a-z_]+/utf8mb4_unicode_ci/g; s#/\*!80[0-9]{3}[^*]*\*/##g' | mysql "$DB" || die "database import failed"
ok "database imported into '$DB'"

# wp-config.php for the Pi: local DB login, fixed address, HTTPS behind Cloudflare
DB=$DB DBUSER=$DBUSER DBPASS=$DBPASS NEW_URL=$NEW_URL php -r '
  $f = $argv[1]; $s = file_get_contents($f);
  $set = function ($k, $v) use (&$s) {
      $line = "define( \x27$k\x27, \x27" . addcslashes($v, "\x27\\\\") . "\x27 );";
      $n = 0; $s = preg_replace("/^\s*define\(\s*[\x27\"]" . $k . "[\x27\"]\s*,.*?\);\s*$/m", $line, $s, 1, $n);
      return $n;
  };
  $set("DB_NAME", getenv("DB")); $set("DB_USER", getenv("DBUSER")); $set("DB_PASSWORD", getenv("DBPASS")); $set("DB_HOST", "localhost");
  // remove old address / HTTPS lines (Bitnami adds dynamic ones), then add ours just before wp-settings is loaded
  $s = preg_replace("/^\s*define\(\s*[\x27\"](WP_HOME|WP_SITEURL)[\x27\"].*\);\s*$/m", "", $s);
  $add = "\n/* LLCT Raspberry Pi — behind Cloudflare Tunnel */\n"
       . "if ((\$_SERVER[\x27HTTP_X_FORWARDED_PROTO\x27] ?? \x27\x27) === \x27https\x27 || strpos(\$_SERVER[\x27HTTP_CF_VISITOR\x27] ?? \x27\x27, \x27https\x27) !== false) { \$_SERVER[\x27HTTPS\x27] = \x27on\x27; }\n"
       . "define( \x27WP_HOME\x27, \x27" . getenv("NEW_URL") . "\x27 );\ndefine( \x27WP_SITEURL\x27, \x27" . getenv("NEW_URL") . "\x27 );\n"
       . "if ( ! defined( \x27FS_METHOD\x27 ) ) define( \x27FS_METHOD\x27, \x27direct\x27 );\n";
  if (strpos($s, "LLCT Raspberry Pi") === false) {
      $pos = strpos($s, "/* That");
      if ($pos === false) $pos = strpos($s, "require_once ABSPATH");
      if ($pos === false) $pos = strpos($s, "require_once(ABSPATH");
      $s = $pos === false ? $s . $add : substr($s, 0, $pos) . $add . "\n" . substr($s, $pos);
  }
  file_put_contents($f, $s);
' "$WEB/wp-config.php"
php -l "$WEB/wp-config.php" >/dev/null && ok "wp-config.php set up for the Pi" || die "wp-config.php has an error after editing — check $WEB/wp-config.php"

# standard WordPress .htaccess if the old server used Apache config instead (Bitnami)
if [[ ! -f $WEB/.htaccess ]] || ! grep -q "RewriteRule . /index.php" "$WEB/.htaccess"; then
  cat >> "$WEB/.htaccess" <<'HT'

# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
  ok "WordPress .htaccess added"
fi

# ------------------------------------------------------------------------------------------
step "5. Switch the site address to $NEW_URL"
WPCLI=/usr/local/bin/wp
if [[ ! -x $WPCLI ]]; then
  curl -fsSL -o $WPCLI https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar && chmod +x $WPCLI || warn "could not download WP-CLI"
fi
if [[ -n ${OLDURL:-} && $OLDURL != "$NEW_URL" ]]; then
  if [[ -x $WPCLI ]]; then
    for old in "$OLDURL" "${OLDURL/https:/http:}" "${OLDURL/http:/https:}"; do
      [[ $old == "$NEW_URL" ]] && continue
      sudo -u www-data HOME=/tmp $WPCLI --path="$WEB" --skip-plugins --skip-themes search-replace "$old" "$NEW_URL" --all-tables-with-prefix --precise --skip-columns=guid --quiet >>"$LOG" 2>&1 || true
    done
    ok "replaced $OLDURL → $NEW_URL in the database (posts, settings, widgets, page builders)"
  else
    mysql "$DB" -e "UPDATE ${PREFIX}options SET option_value='$NEW_URL' WHERE option_name IN ('siteurl','home')"
    warn "only the main address was changed (WP-CLI missing) — some links may still point to $OLDURL"
  fi
else ok "address already $NEW_URL"; fi

# ------------------------------------------------------------------------------------------
step "6. Finish"
mkdir -p "$WEB/wp-content/mu-plugins"
[[ -f /opt/llct-sites/core/wordpress/llct-shared.php ]] && install -m 644 /opt/llct-sites/core/wordpress/llct-shared.php "$WEB/wp-content/mu-plugins/llct-shared.php" && ok "LLCT shared-data plugin installed (version at the bottom, shortcodes)"
chown -R www-data:www-data "$WEB"
find "$WEB" -type d -exec chmod 755 {} +; find "$WEB" -type f -exec chmod 644 {} +; chmod 640 "$WEB/wp-config.php"
[[ -x $WPCLI ]] && sudo -u www-data HOME=/tmp $WPCLI --path="$WEB" --skip-plugins --skip-themes cache flush >>"$LOG" 2>&1 || true
systemctl reload apache2
CODE=$(curl -s -o "$WORK/home.html" -w '%{http_code}' -H "Host: llct.net" -H "X-Forwarded-Proto: https" http://127.0.0.1:4044/ || echo 000)
if [[ $CODE == 200 ]] && grep -qi "wp-content\|wordpress" "$WORK/home.html"; then ok "llct.net answers on port 4044 (HTTP 200) — WordPress is running"
else warn "port 4044 answered HTTP $CODE — check: sudo tail -n 30 /var/log/apache2/net-error.log"; fi
rm -rf "$WORK/files"
ssh "${SSHO[@]}" -O exit "$SUSER@$HOST" 2>/dev/null || true

cat <<MSG

   ${B}Done.${N}  WordPress from $HOST is now in $WEB (database '$DB').
     Preview on the office network:  http://$(hostname -I | awk '{print $1}'):4044
       (links on the preview may jump to $NEW_URL — that is normal; it goes live when Cloudflare points llct.net here)
     Go live:  Cloudflare › Tunnels › Public hostnames  llct.net + www.llct.net → HTTP localhost:4044
     Log in:   $NEW_URL/wp-admin  (same users and passwords as before)
     Kept:     database export $WORK/db-$STAMP.sql.gz$( [[ -d $WEB.before-$STAMP ]] && echo " · old folder $WEB.before-$STAMP")
     The old server was not changed — keep it running until you are happy with the Pi.

MSG
