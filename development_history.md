# Smart ISP 365 — Development History

প্রতিটি কাজ শেষে এখানে নতুন এন্ট্রি যোগ করতে হবে (সবচেয়ে নতুন এন্ট্রি উপরে)।

এন্ট্রি ফরম্যাট:
```
## YYYY-MM-DD — শিরোনাম
- ফেজ:
- কী করা হয়েছে:
- পরিবর্তিত ফাইল:
- টেস্ট:
- পরবর্তী কাজ:
- সমস্যা/নোট:
```

---

## 2026-12-19 — Frontend কাঠামো (Admin Panel শেল)
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - `frontend/` এ Vite + React 19 প্রজেক্ট; লাইব্রেরি: antd 6, @ant-design/icons, react-router-dom 7, @tanstack/react-query, axios, i18next, react-i18next, dayjs
  - থিম টোকেন (`src/theme.js`), বাংলা/English i18n (`src/i18n/`), ফন্ট Hind Siliguri + Inter
  - API client (`src/api/client.js`): `/api/v1`, Sanctum cookie, 401 হলে লগিনে পাঠায়
  - Auth (`src/auth/`): AuthContext + RequireAuth; `VITE_DEMO_MODE=true` হলে backend ছাড়াই লগিন
  - Admin লেআউট: সাইডবার মেনু (UI.md এর পুরো মেনু, প্রতিটি পেজের ফেজ নম্বর সহ), হেডার
  - পেজ: Login, Dashboard (KPI শেল), ComingSoon প্লেসহোল্ডার
- **পরিবর্তিত ফাইল:** `frontend/*` (নতুন), `plan.md`, `architecture.md`, `UI.md`
- **টেস্ট:** `npm run build` সফল, `npm run lint` (oxlint) কোনো সতর্কতা নেই; ব্রাউজারে ডেমো লগিন → ড্যাশবোর্ড → মেনু নেভিগেশন → ভাষা পরিবর্তন যাচাই করা হয়েছে
- **পরবর্তী কাজ:**
  1. ডেভেলপমেন্ট পিসিতে PHP 8.3 + Composer + MySQL (Laragon) ইনস্টল
  2. `backend/` এ Laravel 11 + Core মডিউল (Auth, Role, Branch/Zone/Area, Settings, Audit log)
  3. Frontend কে আসল `/auth/login`, `/auth/me`, `/auth/logout` API তে যুক্ত করা
- **সমস্যা/নোট:**
  - বান্ডেল ~1.1 MB (antd); পরে পেজভিত্তিক lazy-load (code splitting) করতে হবে
  - PowerShell দিয়ে লেখা `.env.local` এ BOM ছিল, তাই Vite ভেরিয়েবল পড়েনি। BOM ছাড়া লিখে ঠিক করা হয়েছে।

## 2026-12-19 — প্রজেক্ট প্ল্যানিং ও ডকুমেন্টেশন
- **ফেজ:** ১ (শুরু)
- **কী করা হয়েছে:**
  - ১০ ফেজের মাস্টার প্ল্যান চূড়ান্ত (`plan.md`)
  - আর্কিটেকচার: লোকাল সার্ভার (মডেল A) / cPanel + লোকাল Log Server (মডেল B) (`architecture.md`)
  - সব মডিউলের ডাটাবেস স্কিমা খসড়া v0.1 (`database_schema.md`)
  - UI ডিজাইন সিস্টেম, মেনু, স্ক্রিন তালিকা (`UI.md`)
  - আলোচনার সারাংশ (`chat_history.md`)
  - কাজের নিয়ম (`CLAUDE.md`), `.gitignore`, `README.md`
  - Git রিপো ইনিশিয়ালাইজ ও GitHub এ পুশ
- **পরিবর্তিত ফাইল:** সব নতুন
- **টেস্ট:** প্রযোজ্য নয় (শুধু ডকুমেন্টেশন)
- **পরবর্তী কাজ:**
  1. ডেভেলপমেন্ট পিসিতে PHP 8.3 + Composer + MySQL (Laragon) ইনস্টল
  2. `backend/` এ Laravel 11 প্রজেক্ট তৈরি
  3. `frontend/` এ React + Vite প্রজেক্ট তৈরি
  4. Core মডিউল: Auth, Role/Permission, Branch/Zone/Area, Settings, Audit log
- **সমস্যা/নোট:**
  - ডেভেলপমেন্ট পিসিতে PHP, Composer, MySQL নেই (Node.js v26 ও npm আছে)
  - Prerequisites (OLT ব্র্যান্ড, RouterOS ভার্সন, Public IP তথ্য, BTRC নির্দেশনা) এখনো পাওয়া যায়নি
