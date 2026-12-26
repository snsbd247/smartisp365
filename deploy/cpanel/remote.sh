#!/bin/bash
# সার্ভারে চলে (deploy.sh পাঠায়): নতুন সংস্করণ খোলা, migration, তারপর চালু করা।
# প্রথমবার ডাটাবেস, .env ও সুপার এডমিনও বানায়। ব্যবহার: remote.sh <release> <domain>
set -euo pipefail
umask 022
REL=$1 DOMAIN=$2
APP=$HOME/smartisp WEB=$HOME/public_html
NEW=$APP/releases/$REL
mkdir -p "$APP/shared" && chmod 700 "$APP/shared"
ENV=$APP/shared/.env
B=$NEW/backend

if [ ! -f "$ENV" ]; then
    DB=${USER}_smartisp
    PASS=$(openssl rand -hex 20)
    for call in "create_database name=$DB" "create_user name=$DB password=$PASS" "set_privileges_on_database user=$DB database=$DB privileges=ALL"; do
        uapi --output=json Mysql $call 2>/dev/null | php -r '$r = json_decode(stream_get_contents(STDIN), true)["result"]; if (! $r["status"]) { fwrite(STDERR, "MySQL: ".implode(" ", $r["errors"] ?? [])."\n"); exit(1); }'
    done
    (umask 077; cat > "$ENV" <<EOF
APP_NAME="Smart ISP 365"
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://$DOMAIN
APP_LOCALE=bn
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=Asia/Dhaka
BCRYPT_ROUNDS=12

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$DB
DB_USERNAME=$DB
DB_PASSWORD=$PASS

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=$DOMAIN
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=log
EOF
    )
    echo "ডাটাবেস ও .env তৈরি হয়েছে"
fi

[ -d "$APP/shared/storage" ] || cp -a "$B/storage" "$APP/shared/storage"
rm -rf "${B:?}/storage" "${B:?}/public"
ln -s "$APP/shared/storage" "$B/storage"
ln -s "$WEB" "$B/public"
ln -s "$ENV" "$B/.env"

cd "$B"
[ -e "$APP/current" ] && php "$APP/current/backend/artisan" down --retry=30 >/dev/null || true
trap 'php "$B/artisan" up >/dev/null 2>&1 || true' EXIT
php artisan migrate --force
php artisan db:seed --class=RoleSeeder --force
php artisan db:seed --class=SuperAdminSeeder --force
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan event:cache >/dev/null

# ওয়েবের অংশ; আগের build এর ফাইল ৩০ দিন থাকে, যাতে খোলা ট্যাব না ভাঙে
cp -r "$NEW/web/." "$WEB/"
rm -f "$WEB/robots.txt" # এখন Laravel থেকে যায় (routes/web.php)
find "$WEB/app" -type f -mtime +30 -delete
PHPBLOCK=$(sed -n '/^# php -- BEGIN cPanel/,/^# php -- END cPanel/p' "$WEB/.htaccess" 2>/dev/null || true)
{ cat "$NEW/htaccess"; echo; echo "$PHPBLOCK"; } > "$WEB/.htaccess.new" && mv "$WEB/.htaccess.new" "$WEB/.htaccess"
ln -sfn "$NEW" "$APP/current.new" && mv -T "$APP/current.new" "$APP/current"

LINE="* * * * * cd $APP/current/backend && $(command -v php) artisan schedule:run >/dev/null 2>&1"
crontab -l 2>/dev/null | grep -qF "$APP/current/backend" || { (crontab -l 2>/dev/null; echo "$LINE") | crontab -; echo "cron বসেছে"; }
php artisan queue:restart >/dev/null

ls -1d "$APP"/releases/*/ | sort | head -n -3 | while read -r old; do case $old in "$APP"/releases/20*) rm -rf "$old" ;; esac; done
echo "চালু: $REL"
