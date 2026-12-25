#!/usr/bin/env bash
# SmartSchool one-command installer for Linux (Ubuntu/Debian/Linux Mint).
#
#   curl -fsSL https://raw.githubusercontent.com/Charles494-prog/SmartSchoolWebsite/main/install.sh | bash
#
# What it does:
#   1. Installs what SmartSchool needs (PHP, Composer, Node.js) – asks for your password once.
#   2. Downloads SmartSchool to ~/smartschool (or updates it if it's already there).
#   3. Asks how your school will use it: Offline on school Wi-Fi (LAN) or Online (web host).
#   4. Prepares the database and starts SmartSchool, then shows the address to open.
#
# Safe to run again: it updates the code and keeps your data.
set -euo pipefail

main() {

REPO="https://github.com/Charles494-prog/SmartSchoolWebsite.git"
DIR="${SMARTSCHOOL_DIR:-$HOME/smartschool}"
PORT="${SMARTSCHOOL_PORT:-8000}"

bold() { printf '\033[1m%s\033[0m\n' "$*"; }
ok()   { printf '  \033[32m✔\033[0m %s\n' "$*"; }
warn() { printf '  \033[33m!\033[0m %s\n' "$*"; }
fail() { printf '\n\033[31mSetup stopped:\033[0m %s\n' "$*" >&2; exit 1; }
SUDO=sudo; [ "$(id -u)" = 0 ] && SUDO=
# Root needs no sudo; otherwise ask for the password once (works with curl | bash: sudo reads /dev/tty).
can_sudo() { [ -z "$SUDO" ] || { command -v sudo >/dev/null && sudo -v </dev/tty; }; }
ask()  { local a; read -r -p "$1" a </dev/tty || true; echo "${a:-$2}"; }

bold "SmartSchool installer"
echo

# ---------------------------------------------------------------- 1. requirements
need_pkg=()
php_ok=false
if command -v php >/dev/null && php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then php_ok=true; fi
$php_ok || need_pkg+=(php-cli)
php_exts=$(php -m 2>/dev/null || true)
for ext in sqlite3 mbstring xml gd zip intl curl; do
  grep -qi "^${ext}$" <<<"$php_exts" || need_pkg+=("php-${ext}")
done
grep -qi "^pdo_mysql$" <<<"$php_exts" || need_pkg+=(php-mysql)
command -v composer >/dev/null || need_pkg+=(composer)
command -v node >/dev/null || need_pkg+=(nodejs npm)
command -v git >/dev/null || need_pkg+=(git)
command -v unzip >/dev/null || need_pkg+=(unzip)

PREBUILT=0
if [ ${#need_pkg[@]} -gt 0 ]; then
  if command -v apt-get >/dev/null && can_sudo; then
    bold "1/4  Installing what SmartSchool needs: ${need_pkg[*]}"
    $SUDO apt-get update -qq
    $SUDO apt-get install -y -qq "${need_pkg[@]}" >/dev/null
  elif command -v pacman >/dev/null && can_sudo; then
    # Arch Linux / Manjaro / EndeavourOS: different package names, and PHP extensions ship disabled.
    bold "1/4  Installing what SmartSchool needs (pacman)"
    $SUDO pacman -Sy --needed --noconfirm php php-sqlite php-gd php-intl composer nodejs npm git unzip >/dev/null
    for ext in pdo_mysql mysqli pdo_sqlite sqlite3 gd intl zip iconv bcmath exif; do
      $SUDO sed -i "s/^;extension=${ext}\$/extension=${ext}/" /etc/php/php.ini
    done
    ok "Turned on the PHP extensions SmartSchool uses in /etc/php/php.ini"
  elif command -v dnf >/dev/null && can_sudo; then
    # Fedora / RHEL / Rocky
    bold "1/4  Installing what SmartSchool needs (dnf)"
    $SUDO dnf install -y -q php-cli php-pdo php-mysqlnd php-mbstring php-xml php-gd php-zip php-intl composer nodejs npm git unzip >/dev/null
  elif $php_ok; then
    # Shared hosting (e.g. Hostinger): no sudo, but PHP is there – use the ready-made package.
    PREBUILT=1
    warn "Can't install system packages here (shared hosting?) – using the ready-made SmartSchool package instead."
  else
    fail "PHP 8.3 or newer is needed. On your own computer, install PHP 8.3+ first (Arch: $SUDO pacman -S php; Ubuntu/Debian: $SUDO apt install php-cli; Fedora: $SUDO dnf install php-cli) or run this as a user who can use sudo. On shared hosting, choose PHP 8.3+ in your hosting panel (Hostinger: hPanel > Advanced > PHP Configuration), then run this again."
  fi
fi
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || fail "PHP 8.3 or newer is needed (found $(php -r 'echo PHP_VERSION;')). On older Ubuntu, add the ondrej/php PPA first."
ok "PHP $(php -r 'echo PHP_VERSION;') ready"

# ---------------------------------------------------------------- 2. download / update
WORK="$DIR/.update"
STATE="$DIR/storage/app/private/backups/update-state.json"
GENERATED=(smartschool-start.sh smartschool-open.sh)
already_installed() {
  [ -f "$DIR/artisan" ] && [ -f "$DIR/.env" ] || return 1
  if [ -f "$WORK/old/entries" ] || [ -f "$DIR/bootstrap/cache/config.php" ]; then return 0; fi
  if grep -q '^DB_CONNECTION=sqlite' "$DIR/.env"; then [ -s "$DIR/database/database.sqlite" ]; else (cd "$DIR" && php artisan migrate:status >/dev/null 2>&1); fi
}
UPDATE=0
KEPT_NEW=0
if already_installed; then UPDATE=1; fi
if [ -f "$DIR/artisan" ] && [ ! -d "$DIR/.git" ]; then PREBUILT=1; fi
FROM_GIT=0
if [ "$PREBUILT" = 0 ]; then FROM_GIT=1; fi

app() { (cd "$DIR" && php artisan "$@"); }

is_lan() { grep -q '^SMARTSCHOOL_MODE=lan' "$DIR/.env"; }

clear_caches() { rm -f "$DIR"/bootstrap/cache/*.php "$DIR"/storage/framework/views/*.php; }

stop_unchanged() {
  clean_up
  fail "$* Nothing was changed: your school still uses the version it had."
}

build_in() {
  if ! (cd "$1" && composer install --no-dev --optimize-autoloader --no-interaction && npm ci && npm run build) >"$2" 2>&1 </dev/null; then
    tail -n 15 "$2" >&2
    return 1
  fi
}

check_ready() {
  [ -f "$1/vendor/autoload.php" ] && [ -f "$1/public/build/manifest.json" ] && (cd "$1" && php artisan --version >/dev/null 2>&1)
}

download_package() {
  rm -rf "$WORK/new" "$WORK/app.zip"
  mkdir -p "$WORK/new"
  curl -fsSL -o "$WORK/app.zip" "${SMARTSCHOOL_PACKAGE:-https://github.com/Charles494-prog/SmartSchoolWebsite/releases/latest/download/smartschool-app.zip}" || return 1
  unzip -oq "$WORK/app.zip" -d "$WORK/new" || return 1
  rm -f "$WORK/app.zip"
}

download_version() {
  local local_files incoming clash
  git -C "$DIR" fetch -q origin main || return 1
  NEW=$(git -C "$DIR" rev-parse FETCH_HEAD)
  git -C "$DIR" merge-base --is-ancestor HEAD "$NEW" \
    || stop_unchanged "this copy of SmartSchool has its own code changes that are not in the official version, so it can't be updated automatically."
  local_files=$({ git -C "$DIR" diff --name-only HEAD; git -C "$DIR" ls-files -o --exclude-standard; } | grep -vxF "$(printf '%s\n' "${GENERATED[@]}")" | sort -u || true)
  incoming=$(git -C "$DIR" diff --name-only HEAD "$NEW" | sort -u)
  clash=$(comm -12 <(echo "$local_files") <(echo "$incoming") | sed '/^$/d')
  [ -z "$clash" ] || stop_unchanged "these program files were changed on this computer, and the update needs to replace them:
$clash
Copy your changed files somewhere else, run 'git -C $DIR checkout -- <file>' for each one, then run this again."
  rm -rf "$WORK/new"
  git -C "$DIR" worktree prune
  git -C "$DIR" worktree add -q --force --detach "$WORK/new" "$NEW"
}

is_older() {
  [ ! -f "$1/app/Console/Commands/UpdateSchool.php" ] \
    || [ -n "$(comm -23 <(cd "$DIR/database/migrations" && ls | sort) <(cd "$1/database/migrations" && ls | sort))" ]
}

list_entries() {
  if [ "$FROM_GIT" = 1 ]; then
    printf '%s\n' vendor public/build
    return
  fi
  (cd "$WORK/new" && { ls -A; ls -A database | sed 's|^|database/|'; ls -A public | sed 's|^|public/|'; }) \
    | grep -vxE '\.env|storage|database|public|public/storage|database/[^/]*\.sqlite.*'
}

swap_in() {
  local e
  rm -rf "$WORK/old"
  mkdir -p "$WORK/old/database" "$WORK/old/public"
  (cd "$DIR/database/migrations" && ls) >"$WORK/old/migrations"
  for e in "${GENERATED[@]}"; do
    if [ -f "$DIR/$e" ]; then cp -p "$DIR/$e" "$WORK/old/$e.kept"; fi
  done
  list_entries >"$WORK/old/entries.part"
  while read -r e; do [ -e "$DIR/$e" ] || echo "$e"; done <"$WORK/old/entries.part" >"$WORK/old/added"
  if [ "$FROM_GIT" = 1 ]; then
    git -C "$DIR" rev-parse HEAD >"$WORK/old/commit"
    echo "$NEW" >"$WORK/old/new-commit"
    git -C "$DIR" diff --binary HEAD -- . "${GENERATED[@]/#/:(exclude)}" >"$WORK/old/local.patch"
  fi
  sync
  mv "$WORK/old/entries.part" "$WORK/old/entries"
  if [ "$FROM_GIT" = 1 ]; then
    if git -C "$DIR" ls-files --error-unmatch smartschool-start.sh >/dev/null 2>&1; then
      git -C "$DIR" checkout -q HEAD -- smartschool-start.sh
    fi
    git -C "$DIR" merge -q --ff-only "$NEW" >/dev/null
  fi
  while read -r e; do
    if [ -e "$DIR/$e" ]; then mv "$DIR/$e" "$WORK/old/$e"; fi
    mv "$WORK/new/$e" "$DIR/$e"
  done <"$WORK/old/entries"
  mkdir -p "$DIR"/storage/{app/private,app/public,framework/cache/data,framework/sessions,framework/views,logs}
  clear_caches
  sync
  touch "$WORK/old/swapped"
}

swap_back() {
  local e was now
  if [ -f "$WORK/old/commit" ]; then
    was=$(cat "$WORK/old/commit")
    now=$(cat "$WORK/old/new-commit")
    rm -f "$DIR/.git/index.lock"
    git -C "$DIR" reset -q --hard "$was" || return 1
    git -C "$DIR" diff -z --name-only --no-renames --diff-filter=A "$was" "$now" | (cd "$DIR" && xargs -0 -r rm -f --) || return 1
    if [ -s "$WORK/old/local.patch" ]; then
      git -C "$DIR" apply --whitespace=nowarn "$WORK/old/local.patch" || return 1
    fi
  fi
  while read -r e; do
    if [ -e "$WORK/old/$e" ]; then
      rm -rf "${DIR:?}/$e"
      mv "$WORK/old/$e" "$DIR/$e" || return 1
    elif [ ! -e "$WORK/new/$e" ] && grep -qxF "$e" "$WORK/old/added"; then
      rm -rf "${DIR:?}/$e"
    fi
  done <"$WORK/old/entries"
  bring_back_generated
  clear_caches
}

bring_back_generated() {
  local e
  for e in "${GENERATED[@]}"; do
    if [ -f "$WORK/old/$e.kept" ]; then cp -p "$WORK/old/$e.kept" "$DIR/$e"; fi
  done
}

finish_accepted() {
  app eschool:update --finish || return 1
  bring_back_generated
  reopen_school && clean_up
}

clean_up() {
  rm -f "$WORK/old/entries"
  if [ -d "$DIR/.git" ] && [ -e "$WORK/new" ]; then git -C "$DIR" worktree remove --force "$WORK/new" 2>/dev/null || true; fi
  rm -rf "$WORK"
  if [ -d "$DIR/.git" ]; then git -C "$DIR" worktree prune; fi
}

stop_workers() {
  if is_lan; then pkill -f "artisan (schedule:work|queue:work|reverb:start)" 2>/dev/null || true; fi
}

reopen_school() {
  app config:cache -q && app view:cache -q && app up -q || return 1
  if is_lan && [ -x "$DIR/smartschool-start.sh" ]; then "$DIR/smartschool-start.sh" >/dev/null 2>&1 || true; fi
}

backup_note() {
  if compgen -G "$DIR/storage/app/private/backups/before-update-*" >/dev/null; then echo "Your database backup is in $DIR/storage/app/private/backups."; fi
}

put_back() {
  local result=0
  if [ ! -f "$WORK/old/restoring" ]; then
    app eschool:update --restore --known="$WORK/old/migrations" || result=$?
  fi
  if [ "$result" = 3 ]; then
    sync
    touch "$WORK/old/done"
    sync
    finish_accepted || return 1
    KEPT_NEW=1
    return 0
  fi
  if [ "$result" != 0 ] && { [ -f "$WORK/old/swapped" ] || [ -f "$STATE" ]; }; then return 1; fi
  touch "$WORK/old/restoring"
  sync
  swap_back && reopen_school && clean_up
}

undo_update() {
  trap - EXIT
  trap '' INT TERM HUP
  set +e
  echo
  if [ -f "$WORK/old/done" ]; then
    if finish_accepted; then
      ok "The update was already complete, so your school now uses the new version. Your records were kept."
      exit 0
    fi
    fail "the update is complete but SmartSchool could not be opened again. Your records are safe. Run this installer again, or ask your SmartSchool contact for help."
  fi
  warn "The update could not finish. Putting your earlier version back…"
  if put_back; then
    if [ "$KEPT_NEW" = 1 ]; then
      ok "Your school was already opened with the new version, so the new version was kept. Your records were kept."
      exit 0
    fi
    fail "the update did not finish, so your earlier version was put back and is running again. No school records were lost. Please send the message above to your SmartSchool contact."
  fi
  fail "the update did not finish and the earlier version could not be put back automatically. SmartSchool stays closed so nothing gets damaged. Don't delete anything. $(backup_note) Run this installer again, or ask your SmartSchool contact for help."
}

update_school() {
  if [ -f "$WORK/old/entries" ] && [ -f "$WORK/old/done" ]; then
    finish_accepted || fail "the earlier update is complete but SmartSchool could not be opened again. Your records are safe. Please ask your SmartSchool contact for help."
  elif [ ! -f "$WORK/old/entries" ] && [ -f "$WORK/closing" ]; then
    reopen_school || fail "an earlier update was cut off and SmartSchool could not be opened again. Your records are safe. Please ask your SmartSchool contact for help."
  elif [ -f "$WORK/old/entries" ]; then
    warn "An earlier update was cut off. Putting that back first…"
    put_back || fail "the earlier update could not be undone. SmartSchool stays closed. $(backup_note) Please ask your SmartSchool contact for help."
    KEPT_NEW=0
  fi
  clean_up
  mkdir -p "$WORK"
  if [ "$PREBUILT" = 1 ]; then
    download_package || stop_unchanged "could not download the new version. Check the internet connection and try again."
  else
    download_version || stop_unchanged "could not download the new version. Check the internet connection and try again."
    ok "Downloaded the latest version"
    build_in "$WORK/new" "$DIR/storage/logs/update-build.log" || stop_unchanged "the new version could not be prepared (details: $DIR/storage/logs/update-build.log)."
  fi
  check_ready "$WORK/new" || stop_unchanged "the new version is not complete."
  if is_older "$WORK/new"; then stop_unchanged "the version offered for download is older than the one your school uses, so it was not installed."; fi
  ok "New version ready"

  bold "     Closing SmartSchool for a moment, backing up and updating the database"
  trap undo_update EXIT
  trap 'exit 1' INT TERM HUP
  touch "$WORK/closing"
  app down --retry=60 --render=errors::503 -q 2>/dev/null || app down -q 2>/dev/null || true
  stop_workers
  sleep 2
  swap_in
  app eschool:update --hold
  app config:cache -q
  app route:cache -q
  app view:cache -q
  sync
  touch "$WORK/old/done"
  sync
  app eschool:update --finish
  trap - EXIT INT TERM HUP
  clean_up
  ok "Updated to the latest version. Your records were kept."
}

if [ "$UPDATE" = 1 ]; then
  bold "2/4  Updating SmartSchool in $DIR"
  update_school
elif [ "$PREBUILT" = 1 ]; then
  bold "2/4  Downloading SmartSchool to $DIR"
  mkdir -p "$WORK"
  download_package || fail "could not download SmartSchool."
  cp -a "$WORK/new/." "$DIR/"
  clean_up
  check_ready "$DIR" || fail "the downloaded package is not complete. Run this installer again."
  ok "Downloaded the ready-made package"
else
  bold "2/4  Downloading SmartSchool to $DIR"
  if [ -d "$DIR/.git" ]; then
    git -C "$DIR" pull --ff-only -q || fail "could not download the latest version."
  else
    git clone -q --depth 1 "$REPO" "$DIR" || fail "could not download SmartSchool. Check the internet connection."
  fi
  ok "Downloaded"
  build_in "$DIR" "$DIR/storage/logs/install-build.log" || fail "the program files could not be prepared (see the lines above). Run this installer again."
  check_ready "$DIR" || fail "the program files are not complete. Run this installer again."
fi
cd "$DIR"
ok "Program files ready"

# ---------------------------------------------------------------- 3. mode
bold "3/4  How will your school use SmartSchool?"
if [ -f .env ] && grep -q '^SMARTSCHOOL_MODE=' .env; then
  MODE=$(grep '^SMARTSCHOOL_MODE=' .env | cut -d= -f2)
  ok "Keeping your earlier choice: $MODE"
else
  echo "   1) Offline on school Wi-Fi (LAN) – recommended for most schools. No internet needed."
  echo "   2) Online (web host) – for parent and student accounts. Needs a web host and a MySQL database."
  choice=$(ask "   Type 1 or 2 and press Enter [1]: " 1)
  [ "$choice" = "2" ] && MODE=hosted || MODE=lan
fi

if [ ! -f .env ]; then
  cp .env.example .env
  php artisan key:generate --force -q
fi
set_env() { if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi; }
set_env SMARTSCHOOL_MODE "$MODE"
set_env APP_ENV production
set_env APP_DEBUG false

if [ "$UPDATE" = 1 ] && [ "$MODE" = hosted ]; then
  app config:cache -q
  app up -q
  echo
  bold "SmartSchool is updated!"
  echo "  • Open $(grep '^APP_URL=' .env | cut -d= -f2-) – accounts, records and settings are the same as before."
  exit 0
fi

if [ "$MODE" = lan ]; then
  mkdir -p database
  touch database/database.sqlite
  set_env DB_CONNECTION sqlite
  set_env DB_DATABASE "$DIR/database/database.sqlite"
  LAN_IP=$({ hostname -I 2>/dev/null || ip -4 -o addr show 2>/dev/null | awk '{print $4}' | cut -d/ -f1; } | tr ' ' '\n' | grep -E '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)' | head -1)
  LAN_IP=${LAN_IP:-127.0.0.1}
  set_env APP_URL "http://$LAN_IP:$PORT"
else
  echo
  echo "   Where is this running?"
  echo "   1) A fresh server I control (VPS / cloud server) – set up everything automatically"
  echo "   2) Shared hosting – I already have a MySQL database from my hosting company"
  where=$(ask "   Type 1 or 2 and press Enter [1]: " 1)
  if [ "$where" != "2" ]; then
    AUTO=1
    DOMAIN=$(ask "     Your website domain (e.g. school.example.edu.ph): " "")
    [ -n "$DOMAIN" ] || fail "a domain is needed. Point the domain's A record to this server's IP first, then run the installer again."
    CERT_EMAIL=$(ask "     Email for the free HTTPS certificate (Let's Encrypt): " "")
    command -v apt-get >/dev/null || fail "automatic server setup currently supports Ubuntu/Debian servers. On Arch or Fedora, choose option 2 and create a MariaDB database yourself (Arch: $SUDO pacman -S mariadb), or use the local LAN mode."
    bold "     Installing the web server and database (Nginx, MariaDB, PHP-FPM)…"
    $SUDO apt-get install -y -qq nginx mariadb-server php-fpm php-mysql certbot python3-certbot-nginx >/dev/null
    DB_PASS=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 24)
    $SUDO mysql -e "CREATE DATABASE IF NOT EXISTS smartschool CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
      CREATE USER IF NOT EXISTS 'smartschool'@'localhost' IDENTIFIED BY '$DB_PASS';
      ALTER USER 'smartschool'@'localhost' IDENTIFIED BY '$DB_PASS';
      GRANT ALL PRIVILEGES ON smartschool.* TO 'smartschool'@'localhost'; FLUSH PRIVILEGES;"
    set_env DB_CONNECTION mysql
    set_env DB_HOST 127.0.0.1
    set_env DB_PORT 3306
    set_env DB_DATABASE smartschool
    set_env DB_USERNAME smartschool
    set_env DB_PASSWORD "$DB_PASS"
    set_env APP_URL "https://$DOMAIN"
    ok "Database 'smartschool' created (password saved only in $DIR/.env)"
  else
    echo "   Enter your MySQL database details (your hosting company gives you these):"
    set_env DB_CONNECTION mysql
    set_env DB_HOST "$(ask '     Host [127.0.0.1]: ' 127.0.0.1)"
    set_env DB_PORT "$(ask '     Port [3306]: ' 3306)"
    set_env DB_DATABASE "$(ask '     Database name: ' smartschool)"
    set_env DB_USERNAME "$(ask '     User: ' smartschool)"
    read -r -s -p "     Password: " dbpass </dev/tty; echo
    set_env DB_PASSWORD "$dbpass"
    set_env APP_URL "$(ask '     Website address (https://…): ' https://localhost)"
  fi
fi
ok "Mode: $([ "$MODE" = lan ] && echo 'Offline on school Wi-Fi (LAN)' || echo 'Online (web host)')"

# ---------------------------------------------------------------- 4. database + start
bold "4/4  Preparing the database"
clear_caches
if [ "$UPDATE" = 0 ]; then
  app eschool:update >storage/logs/install-database.log 2>&1 || { tail -n 5 storage/logs/install-database.log >&2; fail "the database could not be prepared. Check the database details in $DIR/.env"; }
fi
php artisan config:cache -q && php artisan route:cache -q && php artisan view:cache -q
ok "Database ready"

if [ "$MODE" = hosted ] && [ "${AUTO:-0}" = 1 ]; then
  bold "     Setting up the website…"
  sock=$(ls /run/php/php*-fpm.sock 2>/dev/null | sort -V | tail -1)
  [ -n "$sock" ] || fail "PHP-FPM is not running. Try: $SUDO systemctl start php*-fpm"
  chmod o+x "$HOME"
  $SUDO chgrp -R www-data "$DIR/storage" "$DIR/bootstrap/cache"
  $SUDO chmod -R g+rwX "$DIR/storage" "$DIR/bootstrap/cache"
  $SUDO tee /etc/nginx/sites-available/smartschool >/dev/null <<EON
server {
    listen 80;
    server_name $DOMAIN;
    root $DIR/public;
    index index.php;
    client_max_body_size 25M;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:$sock; }
    location ~ /\.(?!well-known) { deny all; }
}
EON
  $SUDO ln -sf /etc/nginx/sites-available/smartschool /etc/nginx/sites-enabled/smartschool
  $SUDO rm -f /etc/nginx/sites-enabled/default
  $SUDO nginx -t -q && $SUDO systemctl reload nginx
  if command -v ufw >/dev/null && $SUDO ufw status 2>/dev/null | grep -q "Status: active"; then $SUDO ufw allow 'Nginx Full' >/dev/null; fi
  if [ -n "$CERT_EMAIL" ]; then
    $SUDO certbot --nginx -d "$DOMAIN" -m "$CERT_EMAIL" --agree-tos --redirect -n -q && ok "HTTPS is on" \
      || warn "HTTPS could not be set up yet – check that $DOMAIN points to this server, then run: $SUDO certbot --nginx -d $DOMAIN"
  else
    warn "No email given – HTTPS skipped. Later run: $SUDO certbot --nginx -d $DOMAIN"
  fi
  ( crontab -l 2>/dev/null | grep -v 'smartschool.*schedule:run'; echo "* * * * * cd $DIR && php artisan schedule:run >> /dev/null 2>&1" ) | crontab -
  ok "Background jobs (reminders, backups) turned on"
  echo
  bold "SmartSchool is online!"
  printf '      \033[1;32mhttps://%s\033[0m\n' "$DOMAIN"
  echo "  • Open it and create the Superadmin. Write its email and password down – nobody can recover it."
  exit 0
fi

if [ "$MODE" = hosted ]; then
  echo
  bold "Connecting your website to SmartSchool"
  guess=$(ls -d "$HOME"/domains/*/public_html 2>/dev/null | head -1)
  guess=${guess:-$HOME/public_html}
  WEBROOT=$(ask "     Your website folder [$guess]: " "$guess")
  if [ -L "$WEBROOT" ] && [ "$(readlink -f "$WEBROOT")" = "$(readlink -f "$DIR/public")" ]; then
    ok "Already connected"
  else
    if [ -e "$WEBROOT" ]; then
      mv "$WEBROOT" "$WEBROOT.before-smartschool-$(date +%Y%m%d%H%M%S)"
      warn "Your old website folder was kept as $WEBROOT.before-smartschool-…"
    fi
    ln -s "$DIR/public" "$WEBROOT" && ok "Website folder now shows SmartSchool"
  fi
  ( crontab -l 2>/dev/null | grep -v 'smartschool.*schedule:run'; echo "* * * * * cd $DIR && php artisan schedule:run >> /dev/null 2>&1" ) | crontab - 2>/dev/null \
    && ok "Background jobs (reminders, backups) turned on" \
    || warn "Add this cron job in your hosting panel: cd $DIR && php artisan schedule:run"
  echo
  bold "SmartSchool is online!"
  echo "  • Open $(grep '^APP_URL=' .env | cut -d= -f2) and create the Superadmin. Write its email and password down."
  echo "  • Turn on free SSL (https) for your domain in your hosting panel if it isn't on yet."
  exit 0
fi

# LAN: start the app on the school network
cat > "$DIR/smartschool-start.sh" <<EOS
#!/usr/bin/env bash
cd "$DIR"
LAN_IP=\$({ hostname -I 2>/dev/null || ip -4 -o addr show 2>/dev/null | awk '{print \$4}' | cut -d/ -f1; } | tr ' ' '\n' | grep -E '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)' | head -1)
LAN_IP=\${LAN_IP:-127.0.0.1}
pkill -f "artisan serve --host=.* --port=$PORT" 2>/dev/null || true
pkill -f "artisan (schedule:work|queue:work|reverb:start)" 2>/dev/null || true
PHP_CLI_SERVER_WORKERS=6 nohup php artisan serve --host=0.0.0.0 --port=$PORT > storage/logs/server.log 2>&1 &
php artisan eschool:start-background  # scheduler + queue worker (+ Reverb when chat uses it)
echo "SmartSchool is running at:  http://\$LAN_IP:$PORT"
echo "Open that address in Brave or Chrome on any device connected to the same Wi-Fi."
EOS
chmod +x "$DIR/smartschool-start.sh"

# Desktop icon: double-click starts SmartSchool and opens it in the browser.
cat > "$DIR/smartschool-open.sh" <<EOS
#!/usr/bin/env bash
"$DIR/smartschool-start.sh" >/dev/null 2>&1
sleep 2
xdg-open "http://127.0.0.1:$PORT" >/dev/null 2>&1 &
EOS
chmod +x "$DIR/smartschool-open.sh"
ICON_DIR="$HOME/.local/share/icons"
APPS_DIR="$HOME/.local/share/applications"
mkdir -p "$ICON_DIR" "$APPS_DIR"
cp "$DIR/public/images/smartschool-icon.png" "$ICON_DIR/smartschool.png" 2>/dev/null || true
cat > "$APPS_DIR/smartschool.desktop" <<EOS
[Desktop Entry]
Type=Application
Name=SmartSchool
Comment=Start SmartSchool and open it in the browser
Exec="$DIR/smartschool-open.sh"
Icon=$ICON_DIR/smartschool.png
Terminal=false
Categories=Education;Office;
EOS
chmod +x "$APPS_DIR/smartschool.desktop"
DESKTOP_DIR="$(xdg-user-dir DESKTOP 2>/dev/null || echo "$HOME/Desktop")"
if [ -d "$DESKTOP_DIR" ]; then
  cp "$APPS_DIR/smartschool.desktop" "$DESKTOP_DIR/smartschool.desktop"
  chmod +x "$DESKTOP_DIR/smartschool.desktop"
  command -v gio >/dev/null && gio set "$DESKTOP_DIR/smartschool.desktop" metadata::trusted true 2>/dev/null || true
fi
command -v update-desktop-database >/dev/null && update-desktop-database "$APPS_DIR" 2>/dev/null || true
ok "SmartSchool icon added to the Desktop and the app menu"

if command -v ufw >/dev/null && $SUDO ufw status 2>/dev/null | grep -q "Status: active"; then
  $SUDO ufw allow "$PORT/tcp" >/dev/null && ok "Firewall: port $PORT opened for the school network"
fi
if [ "$UPDATE" = 1 ]; then app up -q; fi
"$DIR/smartschool-start.sh" >/dev/null
sleep 2

echo
[ "$UPDATE" = 1 ] && bold "SmartSchool is updated and ready!" || bold "SmartSchool is ready!"
echo
echo "  Open this address on any phone or computer connected to the SAME Wi-Fi:"
echo
printf '      \033[1;32mhttp://%s:%s\033[0m\n' "$LAN_IP" "$PORT"
echo
echo "  • Internet is not needed. All devices must be on the same Wi-Fi/network."
echo "  • We recommend the Brave or Chrome browser."
[ "$UPDATE" = 1 ] || echo "  • First time: the browser asks you to create the Superadmin. Write its email and password down – nobody can recover it."
echo "  • Next time, start SmartSchool with:  $DIR/smartschool-start.sh"
}

main "$@"
exit 0
