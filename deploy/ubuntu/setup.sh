#!/bin/bash
# নতুন Ubuntu Server 24.04 তৈরি করা (একবার, root হিসেবে)। আবার চালালে ক্ষতি নেই: ডাটাবেস, .env ও পাসওয়ার্ড বদলায় না।
#   DOMAIN=isp.example.com LAN="192.168.88.0/24 10.0.0.0/8" bash setup.sh
# LAN = রাউটার ও OLT যে নেটওয়ার্ক থেকে লগ পাঠায়। ঐচ্ছিক:
#   CLICKHOUSE=1        বড় নেটওয়ার্কের NAT লগ
#   TUNNEL_TOKEN=...    Cloudflare Tunnel (Public IP ছাড়াই ডোমেইনে চলবে)
#   LE_EMAIL=...        Public IP থাকলে Let's Encrypt SSL
# FreeRADIUS লাগলে প্রথম deploy এর পর: LAN="..." bash deploy/ubuntu/radius.sh
# শেষে অফিসের পিসি থেকে: DEPLOY_HOST=root@সার্ভার bash deploy/ubuntu/deploy.sh
set -euo pipefail
: "${DOMAIN:?DOMAIN দিন}" "${LAN:?LAN দিন}"
[ "$(id -u)" = 0 ] || { echo "root হিসেবে চালান" >&2; exit 1; }
# shellcheck disable=SC1091
. /etc/os-release
[ "$ID" = ubuntu ] || { echo "শুধু Ubuntu তে চলে" >&2; exit 1; }
export DEBIAN_FRONTEND=noninteractive
APP=/opt/smartisp
umask 022

echo "== প্যাকেজ"
timedatectl set-timezone Asia/Dhaka
apt-get update -q
apt-get install -yq nginx mysql-server redis-server supervisor chrony ufw fail2ban unattended-upgrades rclone curl gnupg openssl \
    php8.3-fpm php8.3-cli php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl

id smartisp >/dev/null 2>&1 || useradd --system --home "$APP" --shell /usr/sbin/nologin smartisp
install -d -o smartisp -g smartisp -m 750 "$APP" "$APP/releases" "$APP/shared" "$APP/logs"
usermod -aG smartisp www-data # nginx static ফাইল পড়বে

echo "== মেমোরি ভাগ"
RAM=$(awk '/MemTotal/ {print int($2 / 1024)}' /proc/meminfo)
CORES=$(nproc)
POOL=$((RAM * 35 / 100))
CHILDREN=$((RAM / 200)); [ "$CHILDREN" -lt 8 ] && CHILDREN=8; [ "$CHILDREN" -gt 80 ] && CHILDREN=80
cat > /etc/mysql/mysql.conf.d/smartisp.cnf <<EOF
[mysqld]
bind-address = 127.0.0.1
innodb_buffer_pool_size = ${POOL}M
innodb_redo_log_capacity = 512M
max_allowed_packet = 64M
EOF
cat > /etc/redis/redis.conf.d-smartisp <<EOF
bind 127.0.0.1 -::1
maxmemory $((RAM / 10))mb
maxmemory-policy volatile-lru
appendonly yes
EOF
grep -q redis.conf.d-smartisp /etc/redis/redis.conf || echo "include /etc/redis/redis.conf.d-smartisp" >> /etc/redis/redis.conf
cat > /etc/php/8.3/mods-available/smartisp.ini <<EOF
opcache.enable=1
opcache.memory_consumption=192
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
memory_limit=512M
upload_max_filesize=20M
post_max_size=24M
expose_php=0
date.timezone=Asia/Dhaka
EOF
phpenmod smartisp
cat > /etc/php/8.3/fpm/pool.d/smartisp.conf <<EOF
[smartisp]
user = smartisp
group = smartisp
listen = /run/php/smartisp.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = $CHILDREN
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests = 1000
EOF
rm -f /etc/php/8.3/fpm/pool.d/www.conf

echo "== ডাটাবেস ও .env"
systemctl restart mysql
if [ ! -f "$APP/shared/.env" ]; then
    PASS=$(openssl rand -hex 24)
    mysql <<EOF
CREATE DATABASE IF NOT EXISTS smartisp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'smartisp'@'localhost' IDENTIFIED BY '$PASS';
ALTER USER 'smartisp'@'localhost' IDENTIFIED BY '$PASS';
GRANT ALL PRIVILEGES ON smartisp.* TO 'smartisp'@'localhost';
GRANT ALL PRIVILEGES ON \`smartisp\\_%\`.* TO 'smartisp'@'localhost';
GRANT PROCESS ON *.* TO 'smartisp'@'localhost';
EOF
    (umask 077; cat > "$APP/shared/.env" <<EOF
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
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smartisp
DB_USERNAME=smartisp
DB_PASSWORD=$PASS

SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=$DOMAIN
FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=10800
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
MAIL_MAILER=log
EOF
    )
    chown smartisp:smartisp "$APP/shared/.env"
fi

echo "== Nginx"
cat > /etc/nginx/conf.d/smartisp-map.conf <<'EOF'
# Cloudflare Tunnel থেকে http এ আসে, কিন্তু আসল অনুরোধ https
map $http_x_forwarded_proto $smartisp_https { default $https; https on; }
EOF
[ -f /etc/nginx/sites-available/smartisp ] || cat > /etc/nginx/sites-available/smartisp <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    root $APP/current/backend/public;
    index index.php;
    client_max_body_size 24m;
    server_tokens off;

    # কাস্টমারের আসল IP (Cloudflare Tunnel এই সার্ভারেই চলে)
    set_real_ip_from 127.0.0.1;
    set_real_ip_from ::1;
    real_ip_header CF-Connecting-IP;

    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options SAMEORIGIN always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location ~ /\.(?!well-known) { deny all; }
    location /app/assets/ { expires 1y; try_files \$uri =404; }
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/smartisp.sock;
        # realpath: নতুন সংস্করণ বসলে OPcache পুরোনো ফাইল ধরে থাকে না
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_param HTTPS \$smartisp_https if_not_empty;
        fastcgi_read_timeout 120;
    }
    location ~ \.php\$ { return 404; }
}
EOF
ln -sf /etc/nginx/sites-available/smartisp /etc/nginx/sites-enabled/smartisp
rm -f /etc/nginx/sites-enabled/default
nginx -t

echo "== সব সময় চলার প্রোগ্রাম"
worker() { # নাম, কমান্ড, কয়টা, থামতে সময়
    cat <<EOF
[program:smartisp-$1]
command=/usr/bin/php $APP/current/backend/artisan $2
process_name=%(program_name)s_%(process_num)s
numprocs=$3
user=smartisp
autostart=true
autorestart=true
startretries=100
stopwaitsecs=$4
redirect_stderr=true
stdout_logfile=$APP/logs/$1.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=3

EOF
}
{
    worker network "queue:work redis --queue=network --sleep=1 --tries=1 --timeout=1750 --max-time=3600" $((CORES > 4 ? 3 : 2)) 60
    worker notifications "queue:work redis --queue=notifications --sleep=2 --tries=3 --timeout=3550 --max-time=3600" 1 60
    worker default "queue:work redis --queue=backup,default --sleep=3 --tries=1 --timeout=7200 --max-time=3600" 1 120
    worker logs "logs:listen" 1 20
    worker traps "devices:traps" 1 20
} > /etc/supervisor/conf.d/smartisp.conf
cat > /etc/cron.d/smartisp <<EOF
* * * * * smartisp [ -e $APP/current ] && cd $APP/current/backend && /usr/bin/php artisan schedule:run >/dev/null 2>&1
EOF

echo "== লগের জন্য নেটওয়ার্ক বাফার ও সময়"
cat > /etc/sysctl.d/60-smartisp.conf <<EOF
net.core.rmem_max = 33554432
net.core.rmem_default = 8388608
net.core.netdev_max_backlog = 5000
EOF
sysctl -q --system
{ for net in $LAN; do echo "allow $net"; done; } > /etc/chrony/conf.d/smartisp.conf

if [ -n "${CLICKHOUSE:-}" ]; then
    echo "== ClickHouse"
    curl -fsSL https://packages.clickhouse.com/rpm/lts/repodata/repomd.xml.key | gpg --dearmor --yes -o /usr/share/keyrings/clickhouse-keyring.gpg
    echo "deb [signed-by=/usr/share/keyrings/clickhouse-keyring.gpg] https://packages.clickhouse.com/deb stable main" > /etc/apt/sources.list.d/clickhouse.list
    apt-get update -q && apt-get install -yq clickhouse-server clickhouse-client
    if [ ! -f /root/smartisp-clickhouse.txt ]; then
        CHPASS=$(openssl rand -hex 24)
        (umask 077; printf 'ঠিকানা: http://127.0.0.1:8123\nডাটাবেস: smartisp_logs\nইউজার: smartisp\nপাসওয়ার্ড: %s\n' "$CHPASS" > /root/smartisp-clickhouse.txt)
        cat > /etc/clickhouse-server/users.d/smartisp.xml <<EOF
<clickhouse><users>
  <default><networks replace="replace"><ip>127.0.0.1</ip><ip>::1</ip></networks></default>
  <smartisp><password_sha256_hex>$(printf %s "$CHPASS" | sha256sum | cut -d' ' -f1)</password_sha256_hex>
    <networks><ip>127.0.0.1</ip><ip>::1</ip></networks><profile>default</profile><quota>default</quota></smartisp>
</users></clickhouse>
EOF
        chown clickhouse:clickhouse /etc/clickhouse-server/users.d/smartisp.xml && chmod 600 /etc/clickhouse-server/users.d/smartisp.xml
    fi
    cat > /etc/clickhouse-server/config.d/smartisp.xml <<EOF
<clickhouse><listen_host replace="replace">127.0.0.1</listen_host><max_server_memory_usage_to_ram_ratio>0.35</max_server_memory_usage_to_ram_ratio></clickhouse>
EOF
    systemctl enable clickhouse-server
    systemctl restart clickhouse-server
fi

echo "== ফায়ারওয়াল"
ufw default deny incoming >/dev/null
ufw allow OpenSSH >/dev/null
[ -n "${TUNNEL_TOKEN:-}" ] || ufw allow 'Nginx Full' >/dev/null
for net in $LAN; do
    ufw allow from "$net" to any port 5140,2055,1162,123 proto udp >/dev/null # syslog, NAT লগ, SNMP Trap, সময় (NTP)
    ufw allow from "$net" to any port 80,443 proto tcp >/dev/null
done
ufw --force enable >/dev/null

if [ -n "${TUNNEL_TOKEN:-}" ] && ! systemctl is-enabled cloudflared >/dev/null 2>&1; then
    echo "== Cloudflare Tunnel"
    curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg -o /usr/share/keyrings/cloudflare-main.gpg
    echo "deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main" > /etc/apt/sources.list.d/cloudflared.list
    apt-get update -q && apt-get install -yq cloudflared
    cloudflared service install "$TUNNEL_TOKEN"
fi

systemctl enable --quiet nginx php8.3-fpm redis-server supervisor chrony fail2ban
systemctl restart redis-server php8.3-fpm nginx chrony

if [ -n "${LE_EMAIL:-}" ]; then
    echo "== SSL"
    apt-get install -yq certbot python3-certbot-nginx
    certbot --nginx -d "$DOMAIN" -m "$LE_EMAIL" --agree-tos --redirect --non-interactive
fi

echo
echo "সার্ভার তৈরি। এবার অফিসের পিসি থেকে: DEPLOY_HOST=root@<সার্ভার> bash deploy/ubuntu/deploy.sh"
[ -n "${CLICKHOUSE:-}" ] && echo "ClickHouse এর পাসওয়ার্ড: /root/smartisp-clickhouse.txt (Studio → BTRC লগ → লগ সোর্স → সেটিংসে দিন)"
exit 0
