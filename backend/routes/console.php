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

// টিকেটের সময় (SLA) পার হলে অ্যালার্ট ও Telegram; পুরোনো "সমাধান হয়েছে" টিকেট বন্ধ
Schedule::command('tickets:check')->everyFiveMinutes()->withoutOverlapping(10);

// আলাদা queue worker না থাকলে এটাই কাজগুলো চালায়; শেষে রাখা, কারণ কাজ শেষ না হওয়া পর্যন্ত আটকে থাকে
if (config('queue.default') === 'database') {
    Schedule::command('queue:work --queue=backup,default --stop-when-empty --tries=1 --timeout=7200')->everyMinute()->withoutOverlapping(240);
}
