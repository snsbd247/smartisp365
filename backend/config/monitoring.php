<?php

// সার্ভার হেলথ (architecture.md §৯)। `after` = পরপর কতবার সমস্যা পেলে অ্যালার্ট (৫ মিনিট পরপর দেখা হয়)
return [
    'disk' => ['warning' => 80, 'critical' => 90, 'after' => 1],     // ব্যবহৃত %
    'memory' => ['warning' => 90, 'critical' => 97, 'after' => 3],
    'cpu' => ['warning' => 90, 'critical' => 101, 'after' => 3],      // শুধু warning
    'connections' => ['warning' => 80, 'critical' => 95, 'after' => 1], // MySQL max_connections এর %
    'clock' => ['warning' => 2, 'critical' => 60, 'after' => 2],      // সেকেন্ড; BTRC লগ ও 2FA এর জন্য
    'internet' => ['after' => 2],
    'web' => ['after' => 2],
    'queue_wait_minutes' => 30,

    'ntp_servers' => ['time.google.com', 'pool.ntp.org'],
    'internet_hosts' => ['1.1.1.1', '8.8.8.8'],

    'metric_days' => 7,
    'alert_days' => 180,
];
