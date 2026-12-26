<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ৩ এর বাকি: FreeRADIUS ও IP–MAC binding। rad* ও nas টেবিলের নাম ও ঘর FreeRADIUS 3.2 এর নিজের (rlm_sql, mysql);
 * FreeRADIUS এর আলাদা MySQL ইউজার শুধু এই টেবিলগুলো দেখে (deploy/ubuntu/radius.sh)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->string('auth', 10)->default('local')->after('mode'); // local = রাউটারের নিজের তালিকা, radius = এই সার্ভার
            $table->text('radius_secret')->nullable()->after('auth'); // encrypted; FreeRADIUS এর জন্য nas.secret এ খোলা থাকে
            $table->string('lan_interface', 100)->nullable()->after('dhcp_server'); // Static IP এর ARP binding এ
        });

        foreach (['radcheck', 'radreply'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('username', 64)->default('')->index();
                $table->string('attribute', 64)->default('');
                $table->char('op', 2)->default(':=');
                $table->string('value', 253)->default('');
            });
        }
        foreach (['radgroupcheck', 'radgroupreply'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('groupname', 64)->default('')->index();
                $table->string('attribute', 64)->default('');
                $table->char('op', 2)->default(':=');
                $table->string('value', 253)->default('');
            });
        }
        Schema::create('radusergroup', function (Blueprint $table) {
            $table->id();
            $table->string('username', 64)->default('')->index();
            $table->string('groupname', 64)->default('');
            $table->integer('priority')->default(1);
        });
        Schema::create('nas', function (Blueprint $table) {
            $table->id();
            $table->string('nasname', 128)->index();
            $table->string('shortname', 32)->nullable();
            $table->string('type', 30)->nullable()->default('other');
            $table->integer('ports')->nullable();
            $table->string('secret', 60)->default('');
            $table->string('server', 64)->nullable();
            $table->string('community', 50)->nullable();
            $table->string('description', 200)->nullable();
            $table->string('require_ma', 4)->default('auto');
            $table->string('limit_proxy_state', 4)->default('auto');
        });
        Schema::create('radacct', function (Blueprint $table) {
            $table->bigIncrements('radacctid');
            $table->string('acctsessionid', 64)->default('')->index();
            $table->string('acctuniqueid', 32)->default('')->unique();
            $table->string('username', 64)->default('')->index();
            $table->string('realm', 64)->nullable()->default('');
            $table->string('nasipaddress', 15)->default('')->index();
            $table->string('nasportid', 32)->nullable();
            $table->string('nasporttype', 32)->nullable();
            $table->dateTime('acctstarttime')->nullable()->index();
            $table->dateTime('acctupdatetime')->nullable();
            $table->dateTime('acctstoptime')->nullable();
            $table->integer('acctinterval')->nullable();
            $table->unsignedInteger('acctsessiontime')->nullable();
            $table->string('acctauthentic', 32)->nullable();
            $table->string('connectinfo_start', 128)->nullable();
            $table->string('connectinfo_stop', 128)->nullable();
            $table->bigInteger('acctinputoctets')->nullable();
            $table->bigInteger('acctoutputoctets')->nullable();
            $table->string('calledstationid', 50)->default('');
            $table->string('callingstationid', 50)->default('');
            $table->string('acctterminatecause', 32)->default('');
            $table->string('servicetype', 32)->nullable();
            $table->string('framedprotocol', 32)->nullable();
            $table->string('framedipaddress', 15)->default('');
            $table->string('framedipv6address', 45)->default('');
            $table->string('framedipv6prefix', 45)->default('');
            $table->string('framedinterfaceid', 44)->default('');
            $table->string('delegatedipv6prefix', 45)->default('');
            $table->string('class', 64)->nullable();
            $table->unsignedTinyInteger('sync_state')->default(0); // আমাদের ঘর: 0 = নতুন, 1 = শুরু তোলা হয়েছে, 2 = শেষও
            $table->index(['sync_state', 'acctstoptime']);
        });
        Schema::create('radpostauth', function (Blueprint $table) {
            $table->id();
            $table->string('username', 64)->default('')->index();
            $table->string('pass', 64)->default(''); // সবসময় খালি; radius.sh FreeRADIUS কে পাসওয়ার্ড লিখতে দেয় না
            $table->string('reply', 32)->default('');
            $table->timestamp('authdate', 6)->useCurrent()->index();
            $table->string('class', 64)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['radpostauth', 'radacct', 'nas', 'radusergroup', 'radgroupreply', 'radgroupcheck', 'radreply', 'radcheck'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('routers', fn (Blueprint $table) => $table->dropColumn(['auth', 'radius_secret', 'lan_interface']));
    }
};
