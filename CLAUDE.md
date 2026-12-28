# Smart ISP 365 — কাজের নিয়ম

মালিক বাংলায় কথা বলেন — উত্তর সবসময় বাংলায়।

## নতুন সেশন শুরু হলে
1. শুধু এই দুটো অংশ পড়ুন, পুরো ফাইল নয়: `development_history.md` এর সবার উপরের এন্ট্রি (বিশেষ করে "পরবর্তী কাজ") আর `plan.md` এর §৩ স্ট্যাটাস ট্র্যাকার ও §৩ক "কাজের ক্রম"।
2. `git status` ও `git log --oneline -5` দেখে নিন — অসমাপ্ত কাজ থাকলে আগে সেটা।
3. মালিক "পরের কাজ শুরু করেন" বললে পরবর্তী ধাপ ধরুন; মালিকের নির্দেশ: "ধাপে ধাপে সব গুলো কাজ শেষ করবেন"।
4. মালিকের কাছ থেকে যা অপেক্ষমাণ (ডিভাইস তথ্য, Google অ্যাকাউন্ট ইত্যাদি) তা `chat_history.md` এর শেষ অংশে — পরের কাজ তার উপর নির্ভর করলে পড়ুন।

## প্রতিটি কাজ শুরুর আগে (বাধ্যতামূলক)
কাজের সাথে মেলে এমন ডকের শুধু দরকারি অংশ পড়ুন। আগে `grep -n '^##' <ফাইল>` দিয়ে শিরোনাম দেখে অংশ বেছে নিন; ডকগুলো বড় (মোট প্রায় ৬৭০ KB), পুরোটা পড়বেন না:
- API, মডিউল, কাঠামো বা deploy → `architecture.md`
- টেবিল, migration বা query → `database_schema.md` এর ওই টেবিলের অংশ
- স্ক্রিন বা কম্পোনেন্ট → `UI.md` এর ডিজাইন সিস্টেম ও ওই স্ক্রিনের অংশ
- ফেজের কাজ → `plan.md` এর ওই ফেজ
- মালিকের চাহিদা বা আগের সিদ্ধান্ত নিয়ে প্রশ্ন → `chat_history.md` এ বিষয় দিয়ে খুঁজুন

## প্রতিটি কাজ শেষে (বাধ্যতামূলক)
- `plan.md` — চেকবক্স ও ফেজ স্ট্যাটাস আপডেট
- `development_history.md` — নতুন এন্ট্রি (উপরে)
- `database_schema.md` — টেবিল বদলালে আপডেট + changelog
- `architecture.md` / `UI.md` — কাঠামো বা UI বদলালে আপডেট
- `chat_history.md` — নতুন চাহিদা বা সিদ্ধান্ত থাকলে যোগ
- তারপর commit ও GitHub এ push

## Git নিয়ম (মালিকের নির্দেশ)
- GitHub Contributors এ শুধু **lifewithsagor** থাকবে, আর কেউ না
- commit author: `lifewithsagor` (repo-local `git config user.name lifewithsagor`, মালিকের ইমেইল)
- commit message বা PR এ `Co-Authored-By` বা অন্য কোনো co-author / "Generated with" লাইন দেওয়া যাবে না
- push এর আগে যাচাই: `git log --format=%B | grep -i co-authored` কিছু দেখাবে না

## ডেভ এনভায়রনমেন্ট
- PHP: `F:\web\php\php.exe` · MySQL: `F:\web\mysql\bin\mysql.exe` (root, পাসওয়ার্ড নেই) · Composer: `C:\Users\Administrator\tools\composer\composer.bat`
- Apache ও MySQL Windows service হিসেবে অটো চালু থাকে
- প্রজেক্ট: `F:\web\htdocs\SmartISP365` · URL: http://localhost/smartisp (পাবলিক: http://103.154.48.25/smartisp)
- Frontend পরিবর্তনের পর `cd frontend && npm run build` চালালে /smartisp এ দেখা যাবে
- লাইভ: https://smartispapp.com (cPanel)। deploy: commit এর পর `DEPLOY_HOST=user@server bash deploy/cpanel/deploy.sh`; সার্ভারের পাসওয়ার্ড কোথাও লেখা যাবে না। বিস্তারিত `architecture.md` §১
- রুটের `.htaccess` গার্ড সরানো যাবে না (না হলে `.env` ও `.git` ওয়েবে খোলা হয়ে যাবে)
- বিস্তারিত: `architecture.md` §১ "ডেভেলপমেন্ট এনভায়রনমেন্ট" ও "Apache এ কীভাবে চলে"
- Bash টুলে `php` PATH এ নাও থাকতে পারে → `/f/web/php/php.exe artisan ...` ব্যবহার করুন (cwd `backend`)
- VS Code টাস্ক (`.vscode/tasks.json`, Terminal → Run Task): Frontend build/lint, Dev server (Laravel :8000 + Vite :5173, hot reload — http://localhost:5173/studio), migrate, cache clear, route list, tests
- Backend টেস্ট: `php artisan test` (sqlite in-memory, আসল ডাটাবেস ছোঁয় না)

## টেস্ট ও ডাটাবেস নিয়ম
- আসল ডাটাবেসে `migrate:fresh` / `migrate:reset` / `db:wipe` চালানো যাবে না — এতে সুপার এডমিন ও audit log মুছে যাবে
- ব্রাউজার টেস্ট: `playwright-cli` (skill আছে)। টেস্টের জন্য বানানো ইউজার/কাস্টমার কাজ শেষে মুছে ফেলতে হবে
- সুপার এডমিনের পাসওয়ার্ড কোথাও লেখা বা commit করা যাবে না
- force push শুধু মালিকের স্পষ্ট অনুমতিতে

## কোড নিয়ম
- Backend: Laravel 12, মডিউল কাঠামো `backend/app/Modules/<Module>/`
- Frontend: React + Vite, `frontend/src/apps/<app>/`
- API: `/api/v1`, রেসপন্স ফরম্যাট `architecture.md` অনুযায়ী
- ডিভাইস কমান্ড সবসময় Queue Job এ
- ক্রেডেনশিয়াল/NID সবসময় encrypted
- UI টেক্সট i18n (বাংলা ডিফল্ট + English)
