<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// architecture.md §৯। OS থেকে প্রতি মিনিটে `php artisan schedule:run` চলতে হবে
// (Windows: deploy/windows/install-scheduler.ps1, Linux: cron)।

// Studio তে "scheduler চলছে কি না" দেখানোর জন্য
Schedule::call(fn () => Cache::put('scheduler.heartbeat', now()->timestamp, 3600))->everyMinute()->name('heartbeat');

Schedule::command('health:check')->everyFiveMinutes()->withoutOverlapping(10);

// 00, 03, 06 … টায় চলে; পিসি বন্ধ থাকায় বাদ গেলে চালু হওয়ার ৫ মিনিটের মধ্যে
Schedule::command('backup:run --due')->everyFiveMinutes()->withoutOverlapping(240);
Schedule::command('backup:restore-test')->weeklyOn(5, '04:00')->withoutOverlapping(240);

// মেয়াদ শেষের আগে বিল, মেয়াদ শেষে বন্ধ
Schedule::command('billing:run')->hourlyAt(5)->withoutOverlapping(120);
Schedule::command('referrals:apply')->dailyAt('01:20')->withoutOverlapping(30);

// টিকেটের সময় (SLA) পার হলে অ্যালার্ট ও Telegram; পুরোনো "সমাধান হয়েছে" টিকেট বন্ধ
Schedule::command('tickets:check')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('alerts:escalate')->everyFiveMinutes()->withoutOverlapping(10); // গুরুতর অ্যালার্ট অনেকক্ষণ খোলা থাকলে SMS

// মেয়াদ শেষের আগে কাস্টমারকে রিমাইন্ডার SMS
Schedule::command('sms:reminders')->dailyAt('10:00')->withoutOverlapping(60);

// প্রোভাইডারের ডেলিভারি রিপোর্ট (যে প্রোভাইডারকে জিজ্ঞেস করা যায়)
Schedule::command('sms:delivery')->everyFifteenMinutes()->withoutOverlapping(30);

// মালিকের জন্য দিনের সারাংশ Telegram এ (সেটিংসের সময় হলে দিনে একবার)
Schedule::command('telegram:daily-summary')->everyFifteenMinutes()->withoutOverlapping(10);

// callback না আসা অনলাইন পেমেন্ট গেটওয়ের সাথে মেলানো (ধাপ ৫)
Schedule::command('payments:verify')->everyFiveMinutes()->withoutOverlapping(10);

// কোনো লেনদেনের জার্নাল বাদ পড়লে ধরা; গত মাসের ডেডিকেটেড ও Upstream বিল (ধাপ ৭)
Schedule::command('accounts:sync')->everyTenMinutes()->withoutOverlapping(30);
Schedule::command('accounts:monthly')->dailyAt('01:30')->withoutOverlapping(60);

// রাউটারের অবস্থা, অনলাইন তালিকা ও ব্যবহার (ধাপ ৮); কত মিনিট পরপর তা সেটিংসে
Schedule::command('network:poll')->everyMinute()->withoutOverlapping(10);
Schedule::command('radius:sync')->everyMinute()->withoutOverlapping(10); // RADIUS রাউটার না থাকলে কিছু করে না
Schedule::command('network:traffic-roll')->dailyAt('02:20')->withoutOverlapping(120); // ইন্টারফেস গ্রাফ জুড়ে দেওয়া ও পুরোনো মোছা

// OLT, ONU ও switch (ধাপ ৯); কত মিনিট পরপর তা সেটিংসে
Schedule::command('devices:poll')->everyMinute()->withoutOverlapping(10);
Schedule::command('devices:prune')->dailyAt('02:40')->withoutOverlapping(60);

// BTRC লগ (ধাপ ১০)। লগ নেওয়ার প্রোগ্রাম (logs:listen) আলাদা চলে
Schedule::command('logs:check')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('logs:archive')->dailyAt('00:20')->withoutOverlapping(600);
Schedule::command('logs:verify')->weeklyOn(6, '05:00')->withoutOverlapping(600);

// NOC এর ২৪ ঘণ্টার গ্রাফ (ধাপ ১১)
Schedule::command('trash:prune')->dailyAt('03:10')->withoutOverlapping(60);
Schedule::command('noc:sample')->everyFiveMinutes()->withoutOverlapping(10);

// আলাদা queue worker না থাকলে এগুলোই কাজ চালায়; শেষে রাখা, কারণ কাজ শেষ না হওয়া পর্যন্ত আটকে থাকে।
// SMS এর worker আলাদা, যাতে লম্বা ব্যাকআপ চলার সময়ও SMS আটকে না থাকে।
if (config('queue.default') === 'database') {
    // রাউটারের কাজ আগে: বিল দিলে লাইন যেন এক মিনিটের মধ্যে চালু হয়
    Schedule::command('queue:work --queue=network --stop-when-empty --tries=1 --timeout=1750')->everyMinute()->withoutOverlapping(30);
    Schedule::command('queue:work --queue=notifications --stop-when-empty --tries=3 --timeout=3550')->everyMinute()->withoutOverlapping(60);
    Schedule::command('queue:work --queue=backup,default --stop-when-empty --tries=1 --timeout=7200')->everyMinute()->withoutOverlapping(240);
}
