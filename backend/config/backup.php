<?php

// ব্যাকআপ (architecture.md §৭ঙ)। encryption key এখানে নয় — Studio → সেটিংস → ব্যাকআপ থেকে তৈরি হয়।
return [
    // লোকাল কপি কোথায় থাকবে; সম্ভব হলে অন্য ডিস্কে দিন
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    // mysqldump ও mysql যে ফোল্ডারে (PATH এ থাকলে ফাঁকা)
    'mysql_bin' => env('BACKUP_MYSQL_BIN', ''),

    'rclone' => [
        'binary' => env('BACKUP_RCLONE_BIN', 'rclone'),
        'config' => env('BACKUP_RCLONE_CONFIG') ?: storage_path('app/rclone.conf'),
        'remote' => env('BACKUP_RCLONE_REMOTE', 'gdrive:SmartISP365-Backup'),
    ],

    // .env ছাড়া যে ফোল্ডারগুলো files ব্যাকআপে যাবে
    'directories' => [storage_path('app/private'), storage_path('app/public')],

    'interval_hours' => 3,
    'retention_days' => 30,       // Google Drive (আর Drive এ না গেলে লোকালেও)
    'local_retention_days' => 7,  // Drive এ পৌঁছানোর পর লোকাল কপি
    'min_keep' => 24,             // যত পুরোনোই হোক, শেষ এতগুলো সফল ডাটাবেস ব্যাকআপ কখনো মুছবে না
    'full_every_days' => 7,       // files: পূর্ণ কপি; মাঝেরগুলোতে শুধু নতুন/বদলানো ফাইল
];
