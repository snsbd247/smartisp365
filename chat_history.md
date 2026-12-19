# Smart ISP 365 — Chat History (আলোচনা ও সিদ্ধান্তের সারাংশ)

প্রতিটি আলোচনার গুরুত্বপূর্ণ চাহিদা ও সিদ্ধান্ত এখানে সংক্ষেপে লেখা হবে (সবচেয়ে পুরোনো উপরে)।

---

## সেশন ১ — 2026-12-19

### ১. প্রাথমিক চাহিদা (মালিকের ভাষায় সারাংশ)
- ISP, প্রায় ৭০০০+ কাস্টমার
- নেটওয়ার্কে MikroTik রাউটার, OLT, managed switch
- কানেকশন: কিছু DHCP, কিছু Hotspot ভাউচার, কিছু PPPoE, কিছু Static IP
- Hotspot ইউজার অনলাইনে পেমেন্ট করে ভাউচার নম্বর পায় → WiFi তে কানেক্ট করলে লগিন পেজ → ভাউচার দিলে কানেক্ট
- বাকি ইউজারদের স্টাফ গিয়ে কানেক্ট করে দেয়
- **চাওয়া:** পুরো ব্যবসা ফুল অটোমেশন
  - সফটওয়্যার থেকেই MikroTik + OLT + ONU ম্যানেজ
  - Google Map এ কাস্টমারের লোকেশন + নেটওয়ার্ক ডায়াগ্রাম (কোন ফাইবারের কোন কোরে কোন ONU তে কানেক্টেড)
  - ফুল HRM, ফুল Accounts, ফুল Inventory, কমপ্লিট Website
- **স্ট্যাক:** Frontend React JS, Backend Laravel, Database MySQL, Deploy shared cPanel
- **শর্ত:** ১০টি ফেজে পুরো কাজ শেষ করতে হবে

### ২. প্রথম প্ল্যান
- ১০ ফেজের প্ল্যান দেওয়া হয়
- shared cPanel এর সীমাবদ্ধতা (outbound port, background process, BTRC লগ) তুলে ধরা হয়, NOC Local Agent প্রস্তাব করা হয়

### ৩. সিদ্ধান্ত: "সব পোর্ট কানেক্ট করা যাবে কোন সমস্যা নাই"
- Local Agent বাধ্যতামূলক নয় → cPanel থেকে সরাসরি ডিভাইসে কানেক্ট
- নিরাপত্তা: IP whitelist, আলাদা API user, এনক্রিপ্টেড ক্রেডেনশিয়াল
- cron-ভিত্তিক queue, polling-ভিত্তিক রিয়েলটাইম

### ৪. সিদ্ধান্ত: "প্রয়োজনে লোকাল পিসিতে হোস্ট করবো"
- একই কোড cPanel ও লোকাল সার্ভার দুই জায়গায় চলবে (`.env` সুইচ)
- লোকাল মোডে: Supervisor queue worker, Reverb WebSocket, FreeRADIUS, Syslog
- বাইরে থেকে অ্যাক্সেস: Cloudflare Tunnel / Public IP

### ৫. সিদ্ধান্ত: "BTRC লগ (Syslog/NAT) সিস্টেম অবশ্যই থাকা লাগবে"
- লোকাল সার্ভার বাধ্যতামূলক হলো
- BTRC লগের জন্য আলাদা ফেজ (ফেজ ৪), MikroTik ফেজের ঠিক পরে
- ClickHouse লগ স্টোর, NetFlow/IPFIX, Deterministic NAT, Lookup Engine, hash chain integrity
- লগ মেয়াদ ও ফিল্ড configurable — BTRC/ISPAB থেকে লিখিত নির্দেশনা নিতে হবে
- হার্ডওয়্যার আপডেট: 32–64 GB RAM, RAID 1 লগ স্টোরেজ
- ফেজ পুনর্বিন্যাস: Accounts + Inventory (ফেজ ৯), HRM + Website + Go-Live (ফেজ ১০); মোট ~১০–১১ মাস

### ৬. সিদ্ধান্ত: Google Drive ব্যাকআপ
- **"প্রতিদিন ৩ ঘন্টা পর পর গুগল ড্রাইভে ব্যাকআপ যাবে, ১ মাস এর ব্যাকআপ থাকবে, পুরোনো অটো ডিলিট"**
- দিনে ৮ বার (00, 03, 06, 09, 12, 15, 18, 21), ৩০ দিন retention (~২৪০ ব্যাকআপ)
- DB + uploads (incremental) + config → compress → AES-256 encrypt → checksum → rclone → Drive
- BTRC লগ Drive এ যাবে না (সাইজ বিশাল) → RAID + External HDD/NAS এ দৈনিক archive
- সুরক্ষা: পরপর ফেইল হলে অটো ডিলিট বন্ধ, কমপক্ষে শেষ ২৪টি সফল ব্যাকআপ রাখা, সাপ্তাহিক রিস্টোর টেস্ট
- Google One প্ল্যান লাগবে (১৫ GB ফ্রি যথেষ্ট নয়)
- ব্যাকআপ সিস্টেম ফেজ ১ এ যুক্ত (ফেজ ১ = ৩–৪ সপ্তাহ)

### ৭. ফাইনাল প্ল্যান অনুমোদনের জন্য দেখানো হয়

### ৮. নির্দেশনা: ডকুমেন্টেশন ও GitHub
- **"plan.md · architecture.md · database_schema.md · UI.md · development_history.md · chat_history.md — এই ফাইলগুলো তৈরি করে সব আপডেট করে GitHub এ পুশ করে কাজ শুরু করবে"**
- GitHub: https://github.com/snsbd247/smartisp365.git
- **স্থায়ী নিয়ম:** প্রতিটি কাজ শুরুর আগে এই ফাইলগুলো চেক করতে হবে, কাজ শেষে আপডেট করতে হবে
- ফাইলগুলো তৈরি, রিপো ইনিশিয়ালাইজ ও পুশ করা হলো

### এখনো অপেক্ষমাণ তথ্য
- OLT ব্র্যান্ড ও মডেল
- RouterOS ভার্সন ও রাউটার সংখ্যা
- Public IP সংখ্যা, কাস্টমার NAT এর পেছনে কিনা
- BTRC লগ নির্দেশনার লিখিত কপি
- ডেভেলপমেন্ট পিসিতে PHP/Composer/MySQL (Laragon) ইনস্টল
