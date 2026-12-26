#!/bin/bash
# FreeRADIUS বসানো (ঐচ্ছিক; setup.sh ও প্রথম deploy.sh এর পরে, সার্ভারে root হিসেবে)। আবার চালালে ক্ষতি নেই।
#   LAN="192.168.88.0/24 10.0.0.0/8" bash radius.sh
# LAN = রাউটার যে নেটওয়ার্ক থেকে আসে। শেষে Studio → রাউটার → সম্পাদনায় "RADIUS (এই সার্ভার)" বাছা যাবে।
set -euo pipefail
: "${LAN:?LAN দিন}"
[ "$(id -u)" = 0 ] || { echo "root হিসেবে চালান" >&2; exit 1; }
APP=/opt/smartisp
ENV="$APP/shared/.env"
RAD=/etc/freeradius/3.0
DB=$(sed -n 's/^DB_DATABASE=//p' "$ENV")
[ -n "$DB" ] && mysql -N "$DB" -e "SELECT 1 FROM nas LIMIT 0" || { echo "আগে setup.sh ও deploy.sh চালান (nas টেবিল নেই)" >&2; exit 1; }
export DEBIAN_FRONTEND=noninteractive
apt-get install -yq freeradius freeradius-mysql freeradius-utils

echo "== সীমিত ডাটাবেস ইউজার (শুধু RADIUS এর টেবিল)"
PASS=$(openssl rand -hex 24)
{
    echo "CREATE USER IF NOT EXISTS 'smartisp_radius'@'localhost';"
    echo "ALTER USER 'smartisp_radius'@'localhost' IDENTIFIED BY '$PASS';"
    for t in nas radcheck radreply radusergroup radgroupcheck radgroupreply; do echo "GRANT SELECT ON \`$DB\`.$t TO 'smartisp_radius'@'localhost';"; done
    echo "GRANT SELECT, INSERT, UPDATE ON \`$DB\`.radacct TO 'smartisp_radius'@'localhost';"
    echo "GRANT INSERT ON \`$DB\`.radpostauth TO 'smartisp_radius'@'localhost';"
} | mysql

echo "== FreeRADIUS"
cat > "$RAD/mods-available/smartisp_sql" <<EOF
sql {
    dialect = "mysql"
    driver = "rlm_sql_mysql"
    server = "localhost"

    login = "smartisp_radius"
    password = "$PASS"
    radius_db = "$DB"
    acct_table1 = "radacct"
    acct_table2 = "radacct"
    postauth_table = "radpostauth"
    authcheck_table = "radcheck"
    groupcheck_table = "radgroupcheck"
    authreply_table = "radreply"
    groupreply_table = "radgroupreply"
    usergroup_table = "radusergroup"
    client_table = "nas"
    delete_stale_sessions = no
    read_clients = yes
    group_attribute = "SQL-Group"
    pool {
        start = 4
        min = 2
        max = 24
        spare = 6
        uses = 0
        lifetime = 0
        idle_timeout = 60
        retry_delay = 5
    }
    \$INCLUDE \${modconfdir}/sql/main/mysql/queries.conf
}
EOF
chown root:freerad "$RAD/mods-available/smartisp_sql" && chmod 640 "$RAD/mods-available/smartisp_sql"
rm -f "$RAD/mods-enabled/sql"
ln -sf ../mods-available/smartisp_sql "$RAD/mods-enabled/smartisp_sql"

# লগিনের চেষ্টায় দেওয়া পাসওয়ার্ড যেন টেবিলে না বসে
sed -i "s/'%{%{User-Password}:-%{Chap-Password}}'/''/" "$RAD/mods-config/sql/main/mysql/queries.conf"
if sed -n '/^post-auth/,$p' "$RAD/mods-config/sql/main/mysql/queries.conf" | grep -v '^[[:space:]]*#' | grep -q 'User-Password'; then
    echo "queries.conf এ পাসওয়ার্ড লেখা বন্ধ করা যায়নি, হাতে দেখুন" >&2
    exit 1
fi

cat > "$RAD/sites-available/smartisp" <<'EOF'
# শুধু PPPoE (MS-CHAP, PAP) ও Hotspot (CHAP, PAP); EAP বা proxy নেই
server smartisp {
    listen {
        type = auth
        ipaddr = *
        port = 1812
    }
    listen {
        type = acct
        ipaddr = *
        port = 1813
    }
    authorize {
        filter_username
        preprocess
        chap
        mschap
        sql
        pap
    }
    authenticate {
        Auth-Type PAP {
            pap
        }
        Auth-Type CHAP {
            chap
        }
        Auth-Type MS-CHAP {
            mschap
        }
    }
    preacct {
        preprocess
        acct_unique
    }
    accounting {
        sql
        attr_filter.accounting_response
    }
    post-auth {
        sql
        Post-Auth-Type REJECT {
            sql
            attr_filter.access_reject
        }
    }
}
EOF
rm -f "$RAD/sites-enabled/default" "$RAD/sites-enabled/inner-tunnel"
ln -sf ../sites-available/smartisp "$RAD/sites-enabled/smartisp"
rm -f "$RAD/mods-enabled/eap" # inner-tunnel ছাড়া eap চালু হয় না

SECRET=$(sed -n 's/^RADIUS_STATUS_SECRET=//p' "$ENV")
if [ -z "$SECRET" ]; then
    SECRET=$(openssl rand -hex 16)
    printf '\nRADIUS_STATUS_SECRET=%s\n' "$SECRET" >> "$ENV"
fi
cat > "$RAD/clients.conf" <<EOF
client localhost {
    ipaddr = 127.0.0.1
    secret = $SECRET
}
EOF
chown root:freerad "$RAD/clients.conf" && chmod 640 "$RAD/clients.conf"
freeradius -XC >/dev/null || { echo "FreeRADIUS এর কনফিগে ভুল: freeradius -XC চালিয়ে দেখুন" >&2; exit 1; }

echo "== রাউটার যোগ বা বদল হলে FreeRADIUS আবার পড়বে"
cat > /usr/local/sbin/smartisp-radius-reload <<EOF
#!/bin/bash
# nas টেবিল শুধু চালুর সময় পড়া হয়, তাই বদলালে restart (এক সেকেন্ডের কম)
new=\$(mysql -N "$DB" -e "SELECT nasname, secret FROM nas ORDER BY id" | sha256sum) || exit 0
old=\$(cat /run/smartisp-radius.sum 2>/dev/null)
[ "\$new" = "\$old" ] && exit 0
systemctl restart freeradius && echo "\$new" > /run/smartisp-radius.sum
EOF
chmod 755 /usr/local/sbin/smartisp-radius-reload
echo "* * * * * root /usr/local/sbin/smartisp-radius-reload >/dev/null 2>&1" > /etc/cron.d/smartisp-radius

for net in $LAN; do
    ufw allow from "$net" to any port 1812,1813 proto udp >/dev/null
done
systemctl enable --quiet freeradius
rm -f /run/smartisp-radius.sum
/usr/local/sbin/smartisp-radius-reload
if [ -e "$APP/current" ]; then
    (cd "$APP/current/backend" && runuser -u smartisp -- php artisan config:cache >/dev/null)
    systemctl reload php8.3-fpm
    supervisorctl restart 'smartisp-network:*' >/dev/null
fi
echo "FreeRADIUS তৈরি। Studio → রাউটার → সম্পাদনা → \"RADIUS (এই সার্ভার)\" বাছুন, তারপর সেটআপ স্ক্রিপ্ট চালান।"
