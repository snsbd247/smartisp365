<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\LoginActivity;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\UserScope;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerPackageRate;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Network\Models\Router;
use App\Modules\Package\Models\Package;
use App\Modules\Report\Models\ReportTemplate;

/** ব্রাঞ্চ, এলাকা, সব রোলের ইউজার, প্যাকেজ, রিসেলার ও রাউটার: বাকি সব এগুলোর ওপর দাঁড়ায় */
final class Office
{
    /** ব্রাঞ্চ => [কোড, নাম, ঠিকানা, lat, lng, জোন => [এলাকা, …]] */
    private const PLACES = [
        ['DM1', 'সাভার অফিস', 'বাজার রোড, সাভার, ঢাকা', 23.8480, 90.2580, ['সাভার বাজার' => ['বাজার রোড', 'নামাবাজার', 'উত্তরপাড়া'], 'রেডিও কলোনি' => ['কলোনি গেট', 'ছায়াবীথি'], 'গেন্ডা' => ['গেন্ডা বাসস্ট্যান্ড', 'মজিদপুর']]],
        ['DM2', 'আশুলিয়া অফিস', 'বাইপাইল মোড়, আশুলিয়া, ঢাকা', 23.9440, 90.2720, ['বাইপাইল' => ['বাইপাইল মোড়', 'বগাবাড়ি'], 'জিরাবো' => ['জিরাবো বাজার', 'পুকুরপাড়']]],
    ];

    /** রোল => [চাবি, নাম, ব্রাঞ্চ] */
    private const PEOPLE = [
        ['admin', 'admin', 'মাহবুব আলম', null], ['manager', 'manager', 'নাজমুল হুদা', 0], ['accountant', 'accountant', 'শারমিন আক্তার', null],
        ['support', 'support', 'তানিয়া ইসলাম', null], ['log_officer', 'logofficer', 'ফারুক হোসেন', null],
        ['technician', 'technician', 'রুবেল মিয়া', 0], ['technician', 'technician2', 'সোহেল রানা', 1], ['technician', 'technician3', 'জাহিদ হাসান', 0],
        ['collector', 'collector', 'আলমগীর হোসেন', 0], ['collector', 'collector2', 'বিপ্লব সরকার', 1], ['field_staff', 'field', 'মিজানুর রহমান', 0],
        ['reseller', 'reseller', 'কামাল উদ্দিন', 0], ['reseller', 'reseller2', 'রাসেল আহমেদ', 1],
    ];

    /** চাবি => [নাম, ধরন, Mbps, দাম, মেয়াদ, একক, জনপ্রিয়, হোম পেজে] */
    private const PACKAGES = [
        'home10' => ['হোম ১০ Mbps', 'pppoe', 10, 500, 1, 'month', false, true], 'home20' => ['হোম ২০ Mbps', 'pppoe', 20, 700, 1, 'month', true, true],
        'home30' => ['ফ্যামিলি ৩০ Mbps', 'pppoe', 30, 900, 1, 'month', false, true], 'home50' => ['গেমার ৫০ Mbps', 'pppoe', 50, 1300, 1, 'month', false, true],
        'office60' => ['অফিস ৬০ Mbps', 'static', 60, 2500, 1, 'month', false, false], 'dhcp15' => ['কলোনি ১৫ Mbps', 'dhcp', 15, 600, 1, 'month', false, false],
        'hot1' => ['হটস্পট ১ দিন', 'hotspot', 5, 20, 1, 'day', false, false], 'hot7' => ['হটস্পট ৭ দিন', 'hotspot', 5, 100, 7, 'day', false, false],
    ];

    /** সেভ করা রিপোর্ট: নাম, রিপোর্ট, ফিল্টার, কলাম, সময়, নোট */
    private const REPORTS = [
        ['এ মাসের বকেয়া', 'dues', [], ['code', 'name', 'mobile', 'area', 'total'], 'this_month', 'প্রতি সকালে কালেক্টরদের দেওয়া হয়'],
        ['গত মাসের আদায়', 'collection', [], [], 'last_month', null],
        ['৭ দিনে মেয়াদ শেষ', 'expiry', [], [], 'next7', 'আগেই ফোন করে জানানো হয়'],
    ];

    public function __construct(private DemoWorld $w) {}

    public function build(): void
    {
        $w = $this->w;
        $area = 0;
        foreach (self::PLACES as $b => [$code, $name, $address, $lat, $lng, $zones]) {
            $branch = $w->things["branch.{$b}"] = Branch::create(['code' => $code, 'name' => $name, 'address' => $address, 'lat' => $lat, 'lng' => $lng, 'phone' => $w->mobile(900 + $b), 'status' => 'active']);
            foreach ($zones as $zone => $areas) {
                $z = Zone::create(['branch_id' => $branch->id, 'name' => $zone, 'status' => 'active']);
                foreach ($areas as $i => $title) {
                    $w->things['area.'.$area++] = Area::create(['zone_id' => $z->id, 'name' => $title, 'is_coverage' => true, 'status' => 'active']);
                }
            }
        }
        foreach (self::PEOPLE as $n => [$role, $key, $name, $b]) {
            $user = User::create(['branch_id' => $b === null ? null : $w->things["branch.{$b}"]->id, 'name' => $name, 'email' => "{$key}@example.com", 'mobile' => $w->mobile(800 + $n),
                'password' => $w->password, 'status' => 'active']);
            $user->assignRole($role);
            $w->users[$key] = $user;
            $n === 0 && $w->as($w->admin = $user);
        }
        // দ্বিতীয় টেকনিশিয়ান শুধু নিজের জোনের কাজ দেখে
        UserScope::create(['user_id' => $w->users['technician2']->id, 'scope_type' => 'zone', 'scope_id' => $w->things['area.7']->zone_id]);

        foreach (self::PACKAGES as $key => [$name, $type, $mbps, $price, $validity, $unit, $popular, $home]) {
            $w->things["package.{$key}"] = Package::create(['name' => $name, 'connection_type' => $type, 'download_kbps' => $mbps * 1000, 'upload_kbps' => $mbps * 1000, 'price' => $price,
                'validity' => $validity, 'validity_unit' => $unit, 'mikrotik_profile' => 'demo-'.$key, 'is_public' => $home, 'is_popular' => $popular, 'show_on_home' => $home, 'status' => 'active',
                'features' => $home ? ["{$mbps} Mbps সমান স্পিড", 'YouTube, Facebook ও BDIX আলাদা ক্যাশ', '২৪ ঘণ্টা সাপোর্ট', $mbps >= 30 ? 'রিয়েল IP (আলাদা চার্জে)' : 'ফ্রি FTP ও লাইভ টিভি'] : null]);
        }
        foreach ([['reseller', 'কামাল নেটওয়ার্ক', 0, 'percent', 20], ['reseller2', 'রাসেল কেবল অ্যান্ড নেট', 1, 'fixed', 120]] as $i => [$key, $name, $b, $type, $value]) {
            $reseller = $w->things["reseller.{$i}"] = Reseller::create(['user_id' => $w->users[$key]->id, 'branch_id' => $w->things["branch.{$b}"]->id, 'name' => $name, 'mobile' => $w->users[$key]->mobile,
                'commission_type' => $type, 'commission_value' => $value, 'credit_limit' => $i ? 0 : 2000, 'status' => 'active']);
            $i || ResellerPackageRate::create(['reseller_id' => $reseller->id, 'package_id' => $w->things['package.home20']->id, 'rate' => 540]);
        }
        foreach ([['সাভার মেইন রাউটার', 0, 10, 'control', 'CCR2004-1G-12S+2XS'], ['আশুলিয়া রাউটার', 1, 11, 'control', 'CCR1036-8G-2S+'], ['বাজার হটস্পট', 0, 12, 'control', 'RB5009UG+S+']] as $i => [$name, $b, $ip, $mode, $model]) {
            $router = $w->things["router.{$i}"] = Router::create(['branch_id' => $w->things["branch.{$b}"]->id, 'name' => $name, 'host' => "192.0.2.{$ip}", 'api_port' => 8728, 'use_ssl' => false, 'username' => 'demo',
                'password' => 'demo-only', 'mode' => $mode, 'is_active' => true, 'notes' => 'ডেমো রাউটার, আসল সংযোগ হয় না']);
            $router->forceFill(['status' => 'online', 'identity' => 'DEMO-R'.($i + 1), 'model' => $model, 'ros_version' => '7.16.2 (stable)', 'serial' => 'DEMO'.$w->code(8), 'cpu_load' => mt_rand(8, 30),
                'memory_total' => 4294967296, 'memory_free' => 3006477107, 'uptime' => '41d6h12m', 'last_seen_at' => $w->now, 'last_checked_at' => $w->now, 'usage_at' => $w->now])->saveQuietly();
        }
        foreach (self::REPORTS as [$name, $report, $params, $columns, $period, $note]) {
            ReportTemplate::create(['name' => $name, 'report' => $report, 'params' => $params, 'columns' => $columns, 'period' => $period, 'is_shared' => true, 'note' => $note, 'created_by' => $w->admin->id]);
        }
        $w->daily('09:10', fn ($at) => $this->logins($at));
    }

    private function logins($at): void
    {
        foreach (['admin', 'manager', 'accountant', 'support', 'technician', 'collector'] as $key) {
            if (! $this->w->chance(35)) {
                continue;
            }
            $user = $this->w->users[$key];
            $time = $at->copy()->addMinutes(mt_rand(0, 45));
            if ($time->gt($this->w->now)) {
                continue;
            }
            $row = ['panel' => $user->panel(), 'login' => $user->email, 'ip' => '198.51.100.'.mt_rand(10, 60),
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'];
            if ($this->w->chance(6)) {
                LoginActivity::insert($row + ['user_id' => $user->id, 'status' => 'failed', 'created_at' => $time]);
            }
            LoginActivity::insert($row + ['user_id' => $user->id, 'status' => 'success', 'created_at' => $time->copy()->addMinute()]);
            $user->forceFill(['last_login_at' => $time, 'last_login_ip' => $row['ip']])->saveQuietly();
        }
    }
}
