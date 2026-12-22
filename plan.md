# Smart ISP 365 — Master Plan

> **নিয়ম:** প্রতিটি কাজ শুরুর আগে এই ফাইল + `architecture.md`, `database_schema.md`, `UI.md`, `development_history.md`, `chat_history.md` পড়তে হবে। কাজ শেষে সংশ্লিষ্ট ফাইল আপডেট করতে হবে।

সর্বশেষ আপডেট: 2026-12-22

---

## ১. প্রজেক্ট সারসংক্ষেপ

| বিষয় | বিবরণ |
|---|---|
| ব্যবসা | ISP, ৭০০০+ কাস্টমার |
| কানেকশন টাইপ | PPPoE, Hotspot (Voucher), DHCP, Static IP |
| নেটওয়ার্ক | MikroTik, OLT, ONU, Managed Switch |
| লক্ষ্য | ফুল অটোমেশন — নেটওয়ার্ক, বিলিং, পেমেন্ট, GIS ম্যাপ, BTRC লগ, Accounts, Inventory, HRM, Website |
| Frontend | React JS |
| Backend | Laravel |
| Database | MySQL (অ্যাপ) + ClickHouse (BTRC লগ) |
| হোস্টিং | লোকাল সার্ভার (সুপারিশকৃত) অথবা cPanel + লোকাল Log Server |
| ব্যাকআপ | প্রতি ৩ ঘণ্টায় Google Drive এ, ৩০ দিন রাখা, পুরোনো অটো ডিলিট |
| মোট সময় | ~১০–১১ মাস |
| GitHub | https://github.com/snsbd247/smartisp365 |

---

## ২. মূল সিদ্ধান্তসমূহ (Decisions)

1. **Stack:** React (Vite) + Laravel 12 API + MySQL 8।
2. **হোস্টিং:** সব পোর্ট খোলা, প্রয়োজনে লোকাল PC/সার্ভারে হোস্ট। একই কোড cPanel ও লোকাল দুই জায়গায় চলবে (`.env` দিয়ে সুইচ)।
3. **BTRC লগ বাধ্যতামূলক** → লোকাল সার্ভার অবশ্যই লাগবে (Syslog/NetFlow + বিশাল স্টোরেজ)।
4. **ব্যাকআপ:** প্রতি ৩ ঘণ্টায় Google Drive, ৩০ দিন retention, পুরোনো অটো ডিলিট। BTRC লগ Drive এ যাবে না — RAID + External HDD/NAS এ দৈনিক archive।
5. লগ স্টোরেজের জন্য ClickHouse (MySQL এ শত কোটি রো সামলানো কঠিন)।
6. **চারটি আলাদা লগিন প্যানেল** (একই ডোমেইন, আলাদা পাথ):

| কে | লগিন URL | লগিনের পর | কোন ফেজে |
|---|---|---|---|
| কাস্টমার | `domainname.com/login` | `domainname.com/account/...` | ফেজ ১ (লগিন) · ফেজ ৫ (পূর্ণ পোর্টাল) |
| এডমিন (মালিক, ম্যানেজার, অ্যাকাউন্ট্যান্ট, সাপোর্ট, লগ অফিসার) | `domainname.com/studio` | `domainname.com/studio/...` | ফেজ ১ |
| স্টাফ (টেকনিশিয়ান, কালেক্টর, ফিল্ড স্টাফ) | `domainname.com/staff` | `domainname.com/staff/...` | ফেজ ১ (লগিন) · ফেজ ৮ (পূর্ণ অ্যাপ) |
| রিসেলার | `domainname.com/reseller` | `domainname.com/reseller/...` | ফেজ ১ (লগিন) · ফেজ ২ (পূর্ণ প্যানেল) |
| সবাই (ওয়েবসাইট) | `domainname.com/` ব্রাউজ করলেই ওয়েবসাইট | — | ফেজ ১ (প্রাথমিক হোম পেজ) · ফেজ ১০ (পূর্ণ CMS) |

   - প্রতিটি প্যানেল শুধু নিজের ধরনের ইউজারকে ঢুকতে দেবে (যেমন স্টাফ `/studio` এ লগিন করতে পারবে না)।
   - ডেভেলপমেন্টে একই কাঠামো `/smartisp` এর নিচে: `localhost/smartisp/login`, `/smartisp/studio`, `/smartisp/staff`, `/smartisp/reseller`। ডোমেইনে গেলে অ্যাপ রুটে (`/`) চলবে, শুধু `APP_PATH` বদলাতে হবে।

---

## ৩. ১০টি ফেজ — স্ট্যাটাস ট্র্যাকার

| ফেজ | নাম | সময় | স্ট্যাটাস |
|---|---|---|---|
| ১ | Foundation, লোকাল সার্ভার ও ব্যাকআপ | ৩–৪ সপ্তাহ | 🟡 চলমান (ডকুমেন্টেশন, Laravel 12, চার প্যানেলের Auth, Studio সেটিংস (ব্রাঞ্চ, কোম্পানি, ইউজার, রোল, অডিট লগ), ব্যাকআপ সিস্টেম, সার্ভার হেলথ ও অ্যালার্ট সম্পন্ন; মালিকের key তৈরি, Drive ও Telegram সংযোগ বাকি; পরবর্তী: Ubuntu সেটআপ স্ক্রিপ্ট, cPanel deploy) |
| ২ | কাস্টমার, KYC, প্যাকেজ ও বিলিং | ৩–৪ সপ্তাহ | 🟢 সম্পন্ন (প্যাকেজ, কাস্টমার, KYC, অটো বিল, কালেকশন, লেজার, Excel, রিসেলার ব্যালেন্স/কমিশন ও রিসেলার প্যানেল; মোবাইল OTP ফেজ ৫ এ, রিসেলারের টিকেট ফেজ ৮ এ, রাউটারে আসল লাইন বন্ধ/চালু ফেজ ৩ এ) |
| ৩ | MikroTik ও RADIUS | ৪–৫ সপ্তাহ | ⚪ বাকি |
| ৪ | BTRC লগ সিস্টেম | ৪–৫ সপ্তাহ | ⚪ বাকি |
| ৫ | অনলাইন পেমেন্ট, ভাউচার ও কাস্টমার পোর্টাল | ৩ সপ্তাহ | ⚪ বাকি |
| ৬ | OLT ও ONU | ৪–৫ সপ্তাহ | ⚪ বাকি |
| ৭ | GIS ম্যাপ ও ফাইবার টপোলজি | ৪–৫ সপ্তাহ | ⚪ বাকি |
| ৮ | সাপোর্ট, ফিল্ড অপারেশন ও NOC | ৩–৪ সপ্তাহ | ⚪ বাকি |
| ৯ | Accounts ও Inventory | ৪–৫ সপ্তাহ | ⚪ বাকি |
| ১০ | HRM, Website, টেস্টিং ও Go-Live | ৫ সপ্তাহ | ⚪ বাকি |

স্ট্যাটাস চিহ্ন: ⚪ বাকি · 🟡 চলমান · 🟢 সম্পন্ন · 🔴 আটকে আছে

---

## ৪. ফেজভিত্তিক বিস্তারিত কাজ

চেকবক্স `[x]` = সম্পন্ন · `[~]` = আংশিক।

### ফেজ ১ — Foundation, লোকাল সার্ভার ও ব্যাকআপ (৩–৪ সপ্তাহ)
- [x] প্রজেক্ট ডকুমেন্টেশন (plan, architecture, schema, UI, history)
- [x] GitHub রিপো সেটআপ
- [x] ডেভেলপমেন্ট এনভায়রনমেন্ট: XAMPP কে `F:\web` এ স্থানান্তর, Composer ইনস্টল, Apache/MySQL অটো-স্টার্ট
- [x] Laravel 12 API প্রজেক্ট (`backend/`), MySQL `smartisp` ডাটাবেস, টাইমজোন Asia/Dhaka
- [x] প্রজেক্ট `F:\web\htdocs\SmartISP365` এ, URL `/smartisp` (localhost / LAN / 103.154.48.25), Sanctum + `/api/v1`
- [ ] 103.154.48.25/smartisp বাইরে থেকে যাচাই
- [x] React + Vite প্রজেক্ট (`frontend/`) — Studio লেআউট, পুরো মেনু, ড্যাশবোর্ড শেল, বাংলা/English
- [x] Frontend কে আসল Auth API এর সাথে যুক্ত করা; ডেমো মোড বাদ
- [x] **চার প্যানেলের Auth** (Sanctum session cookie):
  - [x] এডমিন — `/studio` (মোবাইল/ইমেইল + পাসওয়ার্ড + 2FA TOTP; প্রোফাইলে 2FA চালু/বন্ধ ও পাসওয়ার্ড পরিবর্তন)
  - [x] স্টাফ — `/staff` (মোবাইল + পাসওয়ার্ড)
  - [x] রিসেলার — `/reseller` (মোবাইল + পাসওয়ার্ড; রিসেলার রেকর্ড active হতে হবে)
  - [x] কাস্টমার — `/login` (কাস্টমার আইডি/মোবাইল + পাসওয়ার্ড) · মোবাইল OTP লগিন ফেজ ৫ এ (SMS gateway লাগবে)
  - [x] প্যানেলভিত্তিক অ্যাক্সেস নিয়ন্ত্রণ (ভুল প্যানেলে লগিন আটকানো), লগিন rate limit, audit log
- [x] Frontend রাউট পুনর্গঠন: Admin Panel `/` থেকে `/studio` এ; `/login`, `/staff`, `/reseller` এর লগিন পেজ ও শেল
- [x] `domainname.com/` এ ওয়েবসাইটের প্রাথমিক হোম পেজ (কোম্পানির নাম, প্যাকেজ, যোগাযোগ, "কাস্টমার লগিন" বাটন)। পূর্ণ CMS ওয়েবসাইট ফেজ ১০ এ।
- [x] Role/Permission ও ইউজার ম্যানেজমেন্ট (`/studio/settings/users`; নতুন মডিউলের অনুমতি সেই ফেজে যোগ হবে) — Studio: Super Admin, Admin, Manager, Accountant, Support, Log Officer · Staff: Technician, Collector, Field Staff · Reseller: Reseller
- [x] Branch/POP → Zone → Area → সাব-এলাকা (`/studio/settings/branches`)
- [x] Settings মডিউল: কোম্পানির তথ্য ও লোগো (`/studio/settings/company`), ওয়েবসাইট ও লগিন পেজে দেখায়। SMS/Payment Gateway সেটিংস ফেজ ৫ এ
- [x] Audit log ও দেখার পেজ (`/studio/settings/audit-log`)
- [ ] লোকাল সার্ভার সেটআপ স্ক্রিপ্ট (Ubuntu, Nginx, PHP 8.3 + OPcache, MySQL (InnoDB buffer pool RAM অনুযায়ী), Redis, ClickHouse, Supervisor, NTP, Cloudflare Tunnel)
- [x] Windows ডেভ/লাইভ পিসিতে PHP OPcache চালু ও MySQL `innodb_buffer_pool_size` 16M → 1G (মালিকের অনুমতিতে, 2026-12-22)
- [x] **ব্যাকআপ সিস্টেম:** প্রতি ৩ ঘণ্টায়, ৩০ দিন retention, encryption, checksum, অটো ডিলিট, Backup Dashboard (`/studio/settings/backup`), ব্যর্থতায় Telegram অ্যালার্ট, সাপ্তাহিক রিস্টোর টেস্ট, রিস্টোর কমান্ড
- [ ] **ব্যাকআপ চালু করা** (`deploy/backup/README.md`):
  - [x] Windows scheduled task বসানো (`deploy/windows/install-scheduler.ps1`)
  - [ ] মালিক: Studio থেকে encryption key তৈরি করে পিসির বাইরে লিখে রাখা
  - [ ] মালিক: Google Drive যুক্ত করা (`php artisan backup:connect-drive`), তারপর আসল Drive এ আপলোড যাচাই
- [x] **Server Health Monitor + অ্যালার্ট** (`/studio/settings/health`): প্রতি ৫ মিনিটে ১০ ধরনের চেক, হেডারে বেল, ড্যাশবোর্ডে অ্যালার্ট, Telegram এ খবর
- [ ] মালিক: Telegram বট যুক্ত করে টেস্ট বার্তা পাঠানো
- [ ] cPanel deploy অপশন (মডেল B)

**ডেলিভারেবল:** লাইভ সার্ভারে লগিন, ড্যাশবোর্ড, ইউজার ম্যানেজমেন্ট, অটো ব্যাকআপ চালু।

### ফেজ ২ — কাস্টমার, KYC, প্যাকেজ ও বিলিং (৩–৪ সপ্তাহ)
- [x] কাস্টমার প্রোফাইল (connection type: PPPoE/Hotspot/DHCP/Static, GPS) — তালিকা, নতুন কাস্টমার + কানেকশন, প্রোফাইলের ট্যাব, একাধিক কানেকশন
- [~] KYC: NID নম্বর (এনক্রিপ্টেড) + ছবি, কাস্টমার ছবি, যাচাই পেজ ✔ · মোবাইল OTP ভেরিফাই ফেজ ৫ এ (SMS gateway লাগবে)
- [x] প্যাকেজ (স্পিড, দাম, মেয়াদ; MikroTik profile ও RADIUS group এর নাম রাখা হয়, রাউটারে প্রয়োগ ফেজ ৩ এ)
- [x] অটো মাসিক Invoice, prorated বিল, ডিসকাউন্ট, OTC (`billing:run` প্রতি ঘণ্টায়)
- [x] ক্যাশ কালেকশন (কোন স্টাফ), আংশিক/অগ্রিম পেমেন্ট, রসিদ প্রিন্ট, পেমেন্ট বাতিল, কাস্টমার লেজার
- [x] Expiry, grace period, suspend রুল (Studio → সেটিংস → বিলিং নিয়ম; রাউটারে আসল বন্ধ/চালু ফেজ ৩ এ)
- [x] Reseller/Sub-ISP ব্যালেন্স ও কমিশন (Studio → কাস্টমার → রিসেলার)
- [~] **রিসেলার প্যানেল (`/reseller`):** নিজের কাস্টমার তালিকা, নতুন কাস্টমার, রিচার্জ/বিল কালেকশন (নিজের ব্যালেন্স থেকে), ব্যালেন্স ও কমিশন রিপোর্ট ✔ · নিজের কাস্টমারের টিকেট ফেজ ৮ এ
- [x] Excel ইমপোর্ট (টেমপ্লেট, সব ভুল একসাথে) ও এক্সপোর্ট

### ফেজ ৩ — MikroTik ও RADIUS (৪–৫ সপ্তাহ)
- [ ] মাল্টি-রাউটার ম্যানেজমেন্ট, হেলথ (CPU/RAM/uptime)
- [ ] PPPoE: Secret CRUD, enable/disable, অনলাইন লিস্ট, kick
- [ ] Hotspot: User, Profile, Voucher জেনারেট, Login পেজ টেমপ্লেট
- [ ] DHCP: lease → static binding, MAC binding
- [ ] Static IP: Simple Queue, IP-MAC binding, address-list
- [ ] FreeRADIUS: PPPoE + Hotspot auth/accounting, CoA/Disconnect
- [ ] বকেয়ায় অটো disconnect / পেমেন্টে অটো reconnect, "বিল বকেয়া" redirect পেজ
- [ ] লাইভ bandwidth গ্রাফ (WebSocket)
- [ ] DHCP lease ও Static IP অ্যাসাইনমেন্ট হিস্টোরি
- [ ] বর্তমান রাউটার থেকে ৭০০০ কাস্টমার ইমপোর্ট

### ফেজ ৪ — BTRC লগ সিস্টেম (৪–৫ সপ্তাহ)
- [ ] MikroTik এ Syslog + NetFlow/IPFIX কনফিগ অটো পুশ
- [ ] Syslog + NetFlow Collector → ClickHouse (partitioned, compressed)
- [ ] OLT/Switch Syslog
- [ ] Session correlation (RADIUS + DHCP + Hotspot + Static)
- [ ] Lookup Engine: Public IP + Port + সময় → কাস্টমার (PDF/Excel রিপোর্ট)
- [ ] কাস্টমারভিত্তিক লগ সার্চ
- [ ] Deterministic NAT (Port-Block) মডিউল
- [ ] Integrity: দৈনিক SHA-256 hash chain, read-only archive, External HDD/NAS এ কপি
- [ ] লগ সার্চে আলাদা permission + 2FA + audit trail
- [ ] লগ বন্ধ / ডিস্ক পূর্ণ অ্যালার্ট
- [ ] BTRC পর্যায়ক্রমিক রিপোর্ট
- [ ] Pilot: ১টি রাউটারে ৭ দিন → স্টোরেজ ক্যালকুলেশন

### ফেজ ৫ — অনলাইন পেমেন্ট, ভাউচার ও কাস্টমার পোর্টাল (৩ সপ্তাহ)
- [ ] bKash (Tokenized), Nagad, SSLCommerz/aamarPay
- [ ] Hotspot: লগিন পেজ থেকে কেনা → অটো ভাউচার → SMS → অটো লগিন
- [ ] অনলাইন পেমেন্টে তাৎক্ষণিক reconnect
- [ ] কাস্টমার পোর্টাল (PWA) — লগিন `/login`, পোর্টাল `/account`: বিল, পেমেন্ট, প্যাকেজ আপগ্রেড, ব্যবহার, অভিযোগ
- [ ] SMS: রিমাইন্ডার, expiry নোটিশ, পেমেন্ট কনফার্মেশন
- [ ] Reconciliation + callback ফেইল হলে ৫ মিনিট পর পর ভেরিফাই

### ফেজ ৬ — OLT ও ONU (৪–৫ সপ্তাহ)
- [ ] Multi-vendor driver (VSOL, BDCOM, C-Data, Huawei, ZTE)
- [ ] PON পোর্ট, ONU discovery, authorize, কাস্টমার বাইন্ড
- [ ] RX/TX power, temperature, distance, হিস্টোরি গ্রাফ
- [ ] ONU reboot, deregister, VLAN/profile
- [ ] অ্যালার্ট: লো সিগন্যাল, offline, LOS; SNMP Trap
- [ ] Managed Switch মনিটরিং

### ফেজ ৭ — GIS ম্যাপ ও ফাইবার টপোলজি (৪–৫ সপ্তাহ)
- [ ] ম্যাপে POP, OLT, Joint Box, Splitter, Pole, Customer (লাইভ স্ট্যাটাস রঙ)
- [ ] ফাইবার ক্যাবল রুট, কোর, color code, splice
- [ ] Splitter পোর্ট ম্যাপিং
- [ ] Path Trace: Customer → ONU → Splitter → Core → Joint Box → PON → OLT
- [ ] React Flow ডায়াগ্রাম
- [ ] Impact analysis + বাল্ক SMS
- [ ] মোবাইল GPS দিয়ে পয়েন্ট যোগ

### ফেজ ৮ — সাপোর্ট, ফিল্ড অপারেশন ও NOC (৩–৪ সপ্তাহ)
- [ ] টিকেট, SLA, অ্যাসাইন
- [ ] নতুন কানেকশন workflow
- [ ] স্টাফ অ্যাপ (PWA, `/staff`): কাজের তালিকা, GPS check-in, ছবি, কাস্টমার OTP, বিল কালেকশন, ONU সিগন্যাল চেক
- [ ] লাইভ NOC ড্যাশবোর্ড (নেটওয়ার্ক + লগ + ব্যাকআপ স্ট্যাটাস)
- [ ] এলাকাভিত্তিক বাল্ক নোটিশ

### ফেজ ৯ — Accounts ও Inventory (৪–৫ সপ্তাহ)
- [ ] Chart of Accounts, Double-entry, অটো জার্নাল
- [ ] Cash/Bank/Mobile Wallet, Expense, Vendor Payable
- [ ] স্টাফ কালেকশন রিকনসিলিয়েশন
- [ ] রিপোর্ট: Trial Balance, P&L, Balance Sheet, Cash Flow, Ledger, Day Book, VAT
- [ ] Inventory: Product, Warehouse, Serial/MAC ট্র্যাকিং, Purchase, Supplier, Low stock

### ফেজ ১০ — HRM, Website, টেস্টিং ও Go-Live (৫ সপ্তাহ)
- [ ] HRM: Employee, Attendance (ZKTeco/GPS), Leave, Payroll, Commission
- [ ] Website CMS (`domainname.com/`): প্যাকেজ, কভারেজ ম্যাপ, অনলাইন আবেদন, Quick Pay, SEO; হেডারে "কাস্টমার লগিন" (`/login`) লিংক
- [ ] Executive ড্যাশবোর্ড ও রিপোর্ট
- [ ] BTRC compliance audit
- [ ] Disaster Recovery টেস্ট (Google Drive থেকে নতুন সার্ভারে ≤ ২ ঘণ্টা)
- [ ] Security audit, লোড টেস্ট
- [ ] Pilot এলাকা → সবার জন্য Go-Live, স্টাফ ট্রেনিং

---

## ৫. টাইমলাইন

```
মাস:    1    2    3    4    5    6    7    8    9    10   11
ফেজ ১  ████                                    ← ব্যাকআপ চালু
ফেজ ২      ███
ফেজ ৩         ████
ফেজ ৪             ████                         ← BTRC লগ চালু
ফেজ ৫                 ███                      ← মূল অটোমেশন লাইভ
ফেজ ৬                    ████
ফেজ ৭                        ████
ফেজ ৮                            ███
ফেজ ৯                               ████
ফেজ ১০                                  █████  ← ফুল সিস্টেম লাইভ
```

---

## ৬. শুরুর আগে প্রয়োজনীয় (Prerequisites)

| # | বিষয় | স্ট্যাটাস |
|---|---|---|
| 1 | BTRC এর বর্তমান লগ নির্দেশনা (মেয়াদ, ফিল্ড, রিপোর্ট ফরম্যাট) — লিখিত কপি | ⚪ অপেক্ষমাণ |
| 2 | OLT ব্র্যান্ড ও মডেল | ⚪ অপেক্ষমাণ |
| 3 | RouterOS ভার্সন (v6/v7), রাউটারের সংখ্যা | ⚪ অপেক্ষমাণ |
| 4 | Public IP সংখ্যা, কাস্টমার NAT এর পেছনে কিনা | ⚪ অপেক্ষমাণ |
| 5 | লোকাল সার্ভার হার্ডওয়্যার | ⚪ অপেক্ষমাণ |
| 6 | ডেভেলপমেন্ট পিসিতে PHP/Composer/MySQL | 🟢 সম্পন্ন (XAMPP `F:\web`: PHP 8.2.12, MariaDB 10.4, Composer 2.11) |
| 7 | টেস্ট MikroTik ও টেস্ট OLT | ⚪ অপেক্ষমাণ |
| 8 | bKash/Nagad merchant API, SMS gateway, Google Maps API key, Cloudflare | ⚪ অপেক্ষমাণ |
| 9 | ব্যাকআপের জন্য আলাদা Google অ্যাকাউন্ট + Google One প্ল্যান | ⚪ অপেক্ষমাণ |
| 10 | ব্যাকআপ Encryption key | 🟡 সিস্টেম তৈরি; মালিক Studio থেকে key বানিয়ে নিজের কাছে রাখবেন |
