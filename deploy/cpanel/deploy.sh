#!/bin/bash
# smartispapp.com এ নতুন সংস্করণ বসানো (Git Bash থেকে, প্রজেক্টের যেকোনো জায়গা থেকে):
#   DEPLOY_HOST=user@server bash deploy/cpanel/deploy.sh
# শুধু commit করা কোড যায় (git HEAD)। পাসওয়ার্ড ssh নিজে চায়; এই ফাইলে কোনো গোপন তথ্য নেই।
set -euo pipefail
ROOT=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
: "${DEPLOY_HOST:?DEPLOY_HOST=user@server দিন}"
DOMAIN=${DEPLOY_DOMAIN:-smartispapp.com}
SSH=${DEPLOY_SSH:-ssh}
PHP=${PHP:-/f/web/php/php.exe}
COMPOSER=${COMPOSER_PHAR:-/c/Users/Administrator/tools/composer/composer.phar}
REL=$(date +%Y%m%d%H%M%S)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
P=$TMP/$REL
mkdir -p "$P/web"

git -C "$ROOT" archive HEAD backend deploy/cpanel | tar -x -C "$P"
mv "$P/deploy/cpanel/htaccess" "$P/htaccess"
mv "$P/deploy/cpanel/remote.sh" "$P/remote.sh"
cp "$P/deploy/cpanel/index.php" "$P/backend/public/favicon.ico" "$P/backend/public/robots.txt" "$P/web/"
rm -rf "$P/deploy" "$P/backend/tests"

(cd "$P/backend" && "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-scripts --quiet) &
VENDOR=$!
(cd "$ROOT/frontend" && MSYS2_ENV_CONV_EXCL=APP_BASE_PATH APP_BASE_PATH=/ APP_OUT_DIR="$(cygpath -m "$P/web/app" 2>/dev/null || echo "$P/web/app")" npm run build >/dev/null)
wait $VENDOR
grep -q 'src="/app/assets/' "$P/web/app/index.html" || { echo "build এর ঠিকানা ভুল" >&2; exit 1; }
sed -i 's/\r$//' "$P/remote.sh" "$P/htaccess"

tar -cz -C "$TMP" "$REL" | $SSH "$DEPLOY_HOST" "mkdir -p smartisp/releases && tar -xz -C smartisp/releases && bash smartisp/releases/$REL/remote.sh $REL $DOMAIN"
curl -fsS -o /dev/null -w "https://$DOMAIN/up → %{http_code}\n" "https://$DOMAIN/up"
