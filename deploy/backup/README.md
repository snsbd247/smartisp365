# ব্যাকআপ: চালু করা ও উদ্ধার

সব কমান্ড সার্ভারের `backend` ফোল্ডার থেকে চালাতে হবে।

## একবারই যা করতে হবে
1. **Key:** Studio → সেটিংস → ব্যাকআপ → "Encryption key তৈরি করুন"। Key টি এই কম্পিউটারের বাইরে লিখে রাখুন। **Key হারালে ব্যাকআপ আর খোলা যাবে না।**
2. **Scheduler (Windows):** Administrator PowerShell এ `powershell -ExecutionPolicy Bypass -File ..\deploy\windows\install-scheduler.ps1`
   Linux এ cron: `* * * * * cd /path/backend && php artisan schedule:run >> /dev/null 2>&1`
3. **Google Drive:** `php artisan backup:connect-drive` → ব্রাউজারে Google অ্যাকাউন্টে লগিন করে অনুমতি দিন। আগের ব্যাকআপগুলোও পরের রানে Drive এ যাবে।
4. `.env`: `BACKUP_MYSQL_BIN`, `BACKUP_RCLONE_BIN`, দরকার হলে `BACKUP_PATH` (সম্ভব হলে অন্য ডিস্কে)।

## একই সার্ভারে উদ্ধার
```
# আলাদা ডাটাবেসে খুলে দেখা (আসল ডাটা ছোঁয় না); 12 = Studio এর তালিকার ব্যাকআপ id বা .enc ফাইলের পাথ
php artisan backup:restore 12 --database=smartisp_check

# আসল ডাটাবেস আগের অবস্থায় ফেরানো: ডাটাবেসের নাম টাইপ করতে বলবে, আর আগে এখনকার অবস্থার একটা ব্যাকআপ নেবে
php artisan down
php artisan backup:restore 12 --database=smartisp
php artisan up

# ফাইল (.env ও আপলোড) zip হিসেবে খোলা
php artisan backup:restore 13 --to=files.zip
```
রিস্টোরের আগের নিরাপত্তা কপির পাথ পর্দায় দেখাবে, সেটা রেখে দিন; রিস্টোরের পর ওটা Studio এর তালিকায় থাকে না।
ব্যাকআপের পরে যোগ হওয়া নতুন টেবিল রিস্টোরে মোছে না; বাকি সব টেবিল ব্যাকআপের অবস্থায় ফেরে।

## নতুন কম্পিউটারে উদ্ধার (আগেরটা নষ্ট)
Drive এর `SmartISP365-Backup/বছর-মাস/দিন/` থেকে শেষ `*_db.sql.gz.enc`, শেষ `*_files-full.zip.enc` এবং তার পরের সব `*_files.zip.enc` নামান।

Key একটা `key.txt` ফাইলে এক লাইনে লিখুন। অ্যাপ ছাড়াই খোলা যায় (Git Bash বা Linux):
```
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -in 12-00-01_db.sql.gz.enc -out db.sql.gz -pass file:key.txt
gunzip db.sql.gz
mysql -uroot -e "CREATE DATABASE smartisp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot --default-character-set=utf8mb4 smartisp < db.sql

openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -in 12-00-05_files-full.zip.enc -out files.zip -pass file:key.txt
```
1. Zip এর ভেতরের `.env` ও `storage` নতুন `backend` ফোল্ডারে বসান। আগে full, তারপর বাকিগুলো সময়ের ক্রমে।
   **`.env` এর `APP_KEY` অবশ্যই আগেরটা হতে হবে**, না হলে NID ও ডিভাইসের পাসওয়ার্ড খোলা যাবে না।
2. `php artisan migrate --force`, তারপর উপরের "একবারই যা করতে হবে" এর ২ ও ৩।
3. `key.txt` মুছে ফেলুন।

## যাচাই
- প্রতি শুক্রবার ভোর ৪টায় শেষ ব্যাকআপ একটা সাময়িক ডাটাবেসে (`<নাম>_restore_test`) খুলে দেখা হয়, তারপর মুছে দেওয়া হয়। হাতে চালাতে: `php artisan backup:restore-test`
- ফলাফল Studio → সেটিংস → ব্যাকআপ এ; ব্যর্থ হলে Telegram এ বার্তা।
