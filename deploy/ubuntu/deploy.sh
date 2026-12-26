#!/bin/bash
# নিজের Ubuntu সার্ভারে নতুন সংস্করণ বসানো (Git Bash থেকে; আগে সার্ভারে setup.sh একবার):
#   DEPLOY_HOST=root@192.168.88.10 bash deploy/ubuntu/deploy.sh
# শুধু commit করা কোড যায় (git HEAD)।
set -euo pipefail
ROOT=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
: "${DEPLOY_HOST:?DEPLOY_HOST=root@server দিন}"
SSH=${DEPLOY_SSH:-ssh}
PHP=${PHP:-/f/web/php/php.exe}
COMPOSER=${COMPOSER_PHAR:-/c/Users/Administrator/tools/composer/composer.phar}
REL=$(date +%Y%m%d%H%M%S)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
P=$TMP/$REL
mkdir -p "$P"

git -C "$ROOT" archive HEAD backend deploy/ubuntu/remote.sh | tar -x -C "$P"
mv "$P/deploy/ubuntu/remote.sh" "$P/remote.sh"
rm -rf "$P/deploy" "$P/backend/tests" "$P/backend/public/app"

(cd "$P/backend" && "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-scripts --quiet) &
VENDOR=$!
OUT=$P/backend/public/app
(cd "$ROOT/frontend" && MSYS2_ENV_CONV_EXCL=APP_BASE_PATH APP_BASE_PATH=/ APP_OUT_DIR="$(cygpath -m "$OUT" 2>/dev/null || echo "$OUT")" npm run build >/dev/null)
wait $VENDOR
grep -q 'src="/app/assets/' "$OUT/index.html" || { echo "build এর ঠিকানা ভুল" >&2; exit 1; }
sed -i 's/\r$//' "$P/remote.sh"

tar -cz -C "$TMP" "$REL" | $SSH "$DEPLOY_HOST" "tar -xz --no-same-owner -C /opt/smartisp/releases && bash /opt/smartisp/releases/$REL/remote.sh $REL"
