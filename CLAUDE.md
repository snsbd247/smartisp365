# Smart ISP 365 — কাজের নিয়ম

## প্রতিটি কাজ শুরুর আগে (বাধ্যতামূলক)
এই ফাইলগুলো পড়ে বর্তমান অবস্থা বুঝে তারপর কাজ শুরু করতে হবে:
1. `plan.md` — কোন ফেজ চলছে, কোন কাজ বাকি
2. `architecture.md` — কাঠামো, কনভেনশন
3. `database_schema.md` — টেবিল ডিজাইন
4. `UI.md` — ডিজাইন সিস্টেম ও স্ক্রিন
5. `development_history.md` — শেষ কী হয়েছে, পরবর্তী কাজ
6. `chat_history.md` — মালিকের চাহিদা ও সিদ্ধান্ত

## প্রতিটি কাজ শেষে (বাধ্যতামূলক)
- `plan.md` — চেকবক্স ও ফেজ স্ট্যাটাস আপডেট
- `development_history.md` — নতুন এন্ট্রি (উপরে)
- `database_schema.md` — টেবিল বদলালে আপডেট + changelog
- `architecture.md` / `UI.md` — কাঠামো বা UI বদলালে আপডেট
- `chat_history.md` — নতুন চাহিদা বা সিদ্ধান্ত থাকলে যোগ
- তারপর commit ও GitHub এ push

## ডেভ এনভায়রনমেন্ট
- PHP: `F:\web\php\php.exe` · MySQL: `F:\web\mysql\bin\mysql.exe` (root, পাসওয়ার্ড নেই) · Composer: `C:\Users\Administrator\tools\composer\composer.bat`
- Apache ও MySQL Windows service হিসেবে অটো চালু থাকে
- বিস্তারিত: `architecture.md` §১ "ডেভেলপমেন্ট এনভায়রনমেন্ট"

## কোড নিয়ম
- Backend: Laravel 12, মডিউল কাঠামো `backend/app/Modules/<Module>/`
- Frontend: React + Vite, `frontend/src/apps/<app>/`
- API: `/api/v1`, রেসপন্স ফরম্যাট `architecture.md` অনুযায়ী
- ডিভাইস কমান্ড সবসময় Queue Job এ
- ক্রেডেনশিয়াল/NID সবসময় encrypted
- UI টেক্সট i18n (বাংলা ডিফল্ট + English)
