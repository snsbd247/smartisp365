#!/bin/bash
# Ubuntu সার্ভারে চলে (deploy.sh পাঠায়): নতুন সংস্করণ খোলা, migration, তারপর চালু করা। ব্যবহার: remote.sh <release>
set -euo pipefail
umask 022
REL=$1
APP=/opt/smartisp
NEW=$APP/releases/$REL
B=$NEW/backend
[ -f "$APP/shared/.env" ] || { echo "আগে setup.sh চালান" >&2; exit 1; }
artisan() { (cd "$1" && runuser -u smartisp -- php artisan "${@:2}"); }

[ -d "$APP/shared/storage" ] || cp -a "$B/storage" "$APP/shared/storage"
rm -rf "${B:?}/storage"
ln -s "$APP/shared/storage" "$B/storage"
ln -s "$APP/shared/.env" "$B/.env"
# আগের build এর ফাইলও থাকে, যাতে খোলা ট্যাব না ভাঙে
[ -d "$APP/current/backend/public/app/assets" ] && find "$APP/current/backend/public/app/assets" -type f -mtime -30 -exec cp -np {} "$B/public/app/assets/" \;
chown -R smartisp:smartisp "$NEW" "$APP/shared"

OLD=$(readlink -f "$APP/current" || true)
if [ -n "$OLD" ] && [ -d "$OLD/backend" ]; then artisan "$OLD/backend" down --retry=30 >/dev/null || true; fi
trap 'artisan "$B" up >/dev/null 2>&1 || true' EXIT
artisan "$B" migrate --force
artisan "$B" db:seed --class=RoleSeeder --force
artisan "$B" db:seed --class=SuperAdminSeeder --force
for cache in config route event; do artisan "$B" $cache:cache >/dev/null; done

ln -sfn "$NEW" "$APP/current.new" && mv -T "$APP/current.new" "$APP/current"
systemctl reload php8.3-fpm
artisan "$B" up >/dev/null
supervisorctl reread >/dev/null && supervisorctl update >/dev/null
artisan "$B" queue:restart >/dev/null # চলতি কাজ শেষ করে নতুন কোডে চালু হয়
supervisorctl restart 'smartisp-logs:*' 'smartisp-traps:*' >/dev/null || true # পুরোনো সার্ভারে traps নেই

find "$APP/releases" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | head -n -3 | xargs -r rm -rf
curl -fsS -o /dev/null -w "up → %{http_code}\n" -H "Host: $(sed -n 's#^APP_URL=https\?://##p' "$APP/shared/.env")" -H 'X-Forwarded-Proto: https' http://127.0.0.1/up || true
supervisorctl status || true
echo "চালু: $REL"
