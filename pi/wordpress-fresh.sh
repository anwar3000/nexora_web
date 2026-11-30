#!/usr/bin/env bash
# ============================================================================================
#  Fresh WordPress for llct.net on this Raspberry Pi  (/var/www/html/net, port 4044)
#
#    sudo bash /opt/llct-sites/pi/wordpress-fresh.sh                              ← install a clean sample site
#    sudo bash /opt/llct-sites/pi/wordpress-fresh.sh --set-url https://llct.net   ← go live (after the import)
#    sudo cat /root/llct-wordpress.txt                                            ← show the login again
#    sudo LLCT_WP_DBPASS='YourDbPass' bash /opt/llct-sites/pi/wordpress-fresh.sh   ← choose the database password
#
#  Creates: database + user, WordPress (latest that runs on this Pi's PHP), admin user "llctadmin" with a
#  strong random password (shown once, saved to /root/llct-wordpress.txt — only root can read it),
#  pretty permalinks, the "All-in-One WP Migration" plugin (to import your backup) and the LLCT plugin.
#  Admin e-mail: LLCT_WP_EMAIL if set, otherwise the company e-mail from core/data/company.json.
#  Address at first: http://<this Pi>:4044 so you can log in on the office network before llct.net moves here.
#  Anything already in /var/www/html/net or the database is kept as a backup (renamed / exported), never deleted.
# ============================================================================================
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
WEB=/var/www/html/net
REPO=/opt/llct-sites
DB=${LLCT_WP_DB:-llctnet}; DBUSER=${LLCT_WP_DBUSER:-llctnet}
ADMIN=${LLCT_WP_ADMIN:-llctadmin}
TITLE=${LLCT_WP_TITLE:-Leaders Line Trading LLC}
CRED=/root/llct-wordpress.txt
BK=/var/lib/llct/wp-backups; mkdir -p "$BK"; chmod 700 "$BK"
WP=/usr/local/bin/wp
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; N=$'\e[0m'
step() { echo; echo "${B}== $*${N}"; }
ok()   { echo "   ${G}✔${N} $*"; }
warn() { echo "   ${Y}!${N} $*"; }
die()  { echo "   ${R}✘ $*${N}"; exit 1; }
TTY=/dev/tty; [[ -r $TTY ]] || TTY=/dev/null
confirm() { [[ "${LLCT_YES:-0}" == 1 ]] && return 0; local a; read -r -p "   $1 [y/N]: " a <"$TTY" || true; [[ $a =~ ^[Yy] ]]; }
[[ $EUID -eq 0 ]] || die "Please run with sudo."
wpc() { sudo -u www-data HOME=/tmp "$WP" --path="$WEB" "$@"; }
IP=$( (hostname -I 2>/dev/null || true) | awk '{print $1}')

need_wpcli() {
  if [[ ! -x $WP ]]; then
    curl -fsSL -o "$WP" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar || die "could not download WP-CLI (internet?)"
    chmod +x "$WP"
  fi
  ok "WP-CLI $(HOME=/tmp "$WP" --allow-root --version 2>/dev/null | awk '{print $2}')"
}

# ---------------------------------------------------------------- go live: change the address
if [[ "${1:-}" == "--set-url" ]]; then
  NEW=${2:-}; [[ $NEW =~ ^https?:// ]] || die "usage: --set-url https://llct.net"
  need_wpcli
  OLD=$(wpc option get siteurl --skip-plugins --skip-themes)
  [[ $OLD == "$NEW" ]] && { ok "address is already $NEW"; exit 0; }
  confirm "Change the site address from $OLD to $NEW?" || die "cancelled"
  wpc db export - --skip-plugins --skip-themes | gzip -c > "$BK/before-url-change-$(date +%Y%m%d-%H%M%S).sql.gz"
  wpc search-replace "$OLD" "$NEW" --all-tables-with-prefix --precise --skip-columns=guid --skip-plugins --skip-themes --quiet
  wpc config set WP_HOME "$NEW" --skip-plugins --skip-themes --quiet
  wpc config set WP_SITEURL "$NEW" --skip-plugins --skip-themes --quiet
  wpc cache flush --skip-plugins --skip-themes >/dev/null 2>&1 || true
  ok "site address is now $NEW  (database backup in $BK)"
  [[ -f $CRED ]] && sed -i "s#^Site address:.*#Site address:   $NEW#; s#^Login:.*#Login:          $NEW/wp-admin#" "$CRED"
  echo "   Point llct.net + www.llct.net to localhost:4044 in the Cloudflare tunnel if not done yet."
  exit 0
fi

LOG=/var/log/llct-wp-fresh.log
exec > >(tee -a "$LOG") 2>&1
echo "${B}Fresh WordPress for llct.net on this Pi${N}   (log: $LOG)"
cd /root
PHPV=$(php -r 'echo PHP_VERSION;')
command -v mysql >/dev/null || die "MariaDB is not installed — run pi/install.sh (or pi/setup.sh) first"
EMAIL=${LLCT_WP_EMAIL:-$(php -r '$d = json_decode(@file_get_contents($argv[1]), true); echo $d["contact"]["email"] ?? "";' "$REPO/core/data/company.json" 2>/dev/null || true)}
[[ -n $EMAIL ]] || { read -r -p "   Admin e-mail for WordPress: " EMAIL <"$TTY" || true; }
[[ $EMAIL == *@* ]] || die "an admin e-mail is needed (set LLCT_WP_EMAIL=…)"

# ---------------------------------------------------------------- 1. keep what is there
step "1. Existing site"
STAMP=$(date +%Y%m%d-%H%M%S)
if [[ -d $WEB && -n "$(ls -A "$WEB" 2>/dev/null)" ]]; then
  confirm "$WEB is not empty. Keep it as $WEB.before-$STAMP and install a fresh WordPress?" || die "cancelled — nothing changed"
  mv "$WEB" "$WEB.before-$STAMP"; ok "kept as $WEB.before-$STAMP"
else ok "$WEB is empty"; fi
mkdir -p "$WEB"; chown www-data:www-data "$WEB"
if mysql -N -e "SHOW DATABASES LIKE '$DB'" | grep -q .; then
  confirm "Database '$DB' exists. Back it up and replace it?" || die "cancelled"
  mysqldump --single-transaction "$DB" | gzip -c > "$BK/$DB-before-$STAMP.sql.gz"; mysql -e "DROP DATABASE \`$DB\`"
  ok "old database saved to $BK/$DB-before-$STAMP.sql.gz"
fi

# ---------------------------------------------------------------- 2. WordPress
step "2. Download WordPress (PHP $PHPV)"
need_wpcli
dl_tar() {   # fallback without WP-CLI: straight from wordpress.org
  local v=$1 url=https://wordpress.org/latest.tar.gz; [[ -n $v ]] && url=https://wordpress.org/wordpress-$v.tar.gz
  curl -fsSL "$url" | tar -xz -C "$WEB" --strip-components=1 && chown -R www-data:www-data "$WEB"
}
wpc core download --locale=en_US || { warn "WP-CLI download failed — downloading from wordpress.org directly"; dl_tar "" || die "download failed (internet?)"; }
REQ=$(sed -n "s/^\$required_php_version = '\([^']*\)'.*/\1/p" "$WEB/wp-includes/version.php")
if [[ -n $REQ ]] && php -r "exit(version_compare(PHP_VERSION, '$REQ', '<') ? 0 : 1);"; then
  warn "latest WordPress needs PHP $REQ — this Pi has $PHPV; installing WordPress 6.6 instead (update the Pi OS later)"
  rm -rf "${WEB:?}/"*; wpc core download --version=6.6 --locale=en_US || dl_tar 6.6 || die "download of 6.6 failed"
fi
[[ -f $WEB/index.php && -f $WEB/wp-config-sample.php ]] || die "WordPress files are missing in $WEB after the download"
ok "WordPress $(sed -n "s/^\$wp_version = '\([^']*\)'.*/\1/p" "$WEB/wp-includes/version.php")"

# ---------------------------------------------------------------- 3. database + config
step "3. Database and settings"
DBPASS=${LLCT_WP_DBPASS:-$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 24)}   # your own: sudo LLCT_WP_DBPASS='…' bash wordpress-fresh.sh
mysql -e "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
          CREATE USER IF NOT EXISTS '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
          ALTER USER '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
          GRANT ALL PRIVILEGES ON \`$DB\`.* TO '$DBUSER'@'localhost'; FLUSH PRIVILEGES;"
URL="http://${IP:-localhost}:4044"
DB=$DB DBUSER=$DBUSER DBPASS=$DBPASS URL=$URL php -r '
  $d = $argv[1]; $s = file_get_contents("$d/wp-config-sample.php");
  if ($s === false) { fwrite(STDERR, "no wp-config-sample.php\n"); exit(1); }
  $s = strtr($s, ["database_name_here" => getenv("DB"), "username_here" => getenv("DBUSER"), "password_here" => getenv("DBPASS")]);
  $s = preg_replace_callback("/put your unique phrase here/", function () { return bin2hex(random_bytes(32)); }, $s);
  $u = getenv("URL");
  $extra = "/* LLCT Raspberry Pi — behind Cloudflare Tunnel */\n"
         . "if ((\$_SERVER[\x27HTTP_X_FORWARDED_PROTO\x27] ?? \x27\x27) === \x27https\x27 || strpos(\$_SERVER[\x27HTTP_CF_VISITOR\x27] ?? \x27\x27, \x27https\x27) !== false) { \$_SERVER[\x27HTTPS\x27] = \x27on\x27; }\n"
         . "define( \x27WP_HOME\x27, \x27$u\x27 );\ndefine( \x27WP_SITEURL\x27, \x27$u\x27 );\n"
         . "define( \x27FS_METHOD\x27, \x27direct\x27 );\ndefine( \x27WP_MEMORY_LIMIT\x27, \x27256M\x27 );\n\n";
  $pos = strpos($s, "/* That");
  $s = $pos === false ? $s . "\n" . $extra : substr($s, 0, $pos) . $extra . substr($s, $pos);
  file_put_contents("$d/wp-config.php", $s) !== false or exit(1);
' "$WEB" || die "could not write wp-config.php"
chown www-data:www-data "$WEB/wp-config.php"; chmod 640 "$WEB/wp-config.php"
php -l "$WEB/wp-config.php" >/dev/null || die "wp-config.php has a syntax error"
mysql -u "$DBUSER" -p"$DBPASS" -e "SELECT 1" "$DB" >/dev/null 2>&1 || die "WordPress cannot log in to the database with the new password"
ok "database '$DB' + wp-config.php"

# ---------------------------------------------------------------- 4. install
step "4. Install"
APASS=$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 14)$(tr -dc '!@#%*' </dev/urandom | head -c 2)
wpc core install --url="$URL" --title="$TITLE" --admin_user="$ADMIN" --admin_password="$APASS" --admin_email="$EMAIL" --skip-email || die "install failed (see the lines above)"
wpc option update blogdescription "CCTV, IoT & automation — Dubai since 2008" --quiet
wpc option update timezone_string "Asia/Dubai" --quiet
wpc rewrite structure '/%postname%/' --hard --quiet
cat > "$WEB/.htaccess" <<'HT'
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
wpc plugin delete hello akismet --quiet >/dev/null 2>&1 || true
if wpc plugin install all-in-one-wp-migration --activate --quiet >/dev/null 2>&1; then ok "plugin: All-in-One WP Migration (to import your backup)"
else warn "could not install All-in-One WP Migration — install your backup plugin from wp-admin › Plugins"; fi
mkdir -p "$WEB/wp-content/mu-plugins"
[[ -f $REPO/core/wordpress/llct-shared.php ]] && install -m 644 "$REPO/core/wordpress/llct-shared.php" "$WEB/wp-content/mu-plugins/" && ok "LLCT plugin (version at the bottom, shared contact shortcodes)"
wpc post create --post_type=page --post_status=publish --post_title="Contact" \
  --post_content='<p>[llct field="contact.mobile" link="tel"] · [llct field="contact.email" link="mail"]</p>[llct_people][llct_contact_form]' --quiet >/dev/null 2>&1 || true
chown -R www-data:www-data "$WEB"; chmod 640 "$WEB/wp-config.php"
systemctl reload apache2

# ---------------------------------------------------------------- 5. test + login
step "5. Test"
CODE=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:4044/" || echo 000)
[[ $CODE == 200 ]] && ok "WordPress answers on port 4044" || warn "port 4044 answered HTTP $CODE — check: sudo tail -n 30 /var/log/apache2/net-error.log"

umask 077
cat > "$CRED" <<TXT
LLCT WordPress (llct.net) on the Raspberry Pi — created $(date '+%Y-%m-%d %H:%M')
Site address:   $URL
Login:          $URL/wp-admin
Username:       $ADMIN
Password:       $APASS
Admin e-mail:   $EMAIL
Database:       $DB  (user $DBUSER, password $DBPASS)
Folder:         $WEB
TXT
chmod 600 "$CRED"

cat <<MSG

   ${B}WordPress is ready${N}   (office network)

     Login:     ${B}$URL/wp-admin${N}
     Username:  ${B}$ADMIN${N}
     Password:  ${B}$APASS${N}

   Saved in $CRED (show again:  sudo cat $CRED).  Change the password in wp-admin › Users if you like.

   ${B}Import your backup${N}:  wp-admin › All-in-One WP Migration › Import › choose the .wpress file
     (upload limit on the Pi: 512 MB · after an import, log in with the OLD site's username/password).
     Other backup types (UpdraftPlus, Duplicator, a .sql + files): install that plugin, or use pi/migrate-wordpress.sh.

   ${B}Go live${N} (after the import):
     sudo bash /opt/llct-sites/pi/wordpress-fresh.sh --set-url https://llct.net
     then Cloudflare tunnel:  llct.net + www.llct.net → HTTP localhost:4044

MSG
