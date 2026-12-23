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

## 2026-12-23 — ধাপ ৩: টিকেট ও সাপোর্ট (ফেজ ৮ক)
- **ফেজ:** ৮ক (দফা ১ এর শেষ ধাপ — দফা ১ সম্পন্ন)
- **কী করা হয়েছে:**
  - **টিকেট (`/studio/support/tickets`, নতুন `Support` মডিউল):**
    - তালিকার উপরে ভাগ, প্রতিটায় সংখ্যা: কাজ বাকি, আমার, কাউকে দেওয়া হয়নি, সময় পার, সব টিকেট
    - ফিল্টার: স্ট্যাটাস, অগ্রাধিকার, ধরন, কাকে দেওয়া, কোথা থেকে, জোন/এলাকা, তারিখ, সার্চ (নম্বর, বিষয়, কাস্টমার)
    - নতুন টিকেট:
      - কাস্টমার খুঁজে বাছাই; কাস্টমার না থাকলে ব্রাঞ্চ/জোন/এলাকা
      - কাস্টমারের একাধিক কানেকশন থাকলে কোনটা
      - ধরন বাছলে অগ্রাধিকার ও বিষয় নিজে বসে
      - কাকে দেওয়া, কোথা থেকে এসেছে (ফোন/অফিস/স্টাফ), সর্বোচ্চ ৫টা ছবি/PDF
    - টিকেটের ড্রয়ার:
      - কাকে দেওয়া (মাঠের স্টাফ ও অফিস আলাদা ভাগে)
      - স্ট্যাটাস বদল: কাজ শুরু, সমাধান, বন্ধ, আবার খোলা। সমাধান ও আবার খোলায় নোট বাধ্যতামূলক
      - সময়সীমা: কত বাকি, বা কত দেরি
      - ছবি বড় করে দেখা; PDF আলাদা উইন্ডোতে
      - কাস্টমারের রেটিং; পুরো ইতিহাস (কে কখন কী করেছে, মন্তব্য)
    - মন্তব্য ডিফল্ট "শুধু অফিস" (ভেতরের নোট); সুইচ দিলে রিসেলার/কাস্টমারও দেখে
    - **সময়সীমা (SLA):**
      - জরুরি ২ ঘণ্টা, বেশি ৬, মাঝারি ২৪, কম ৭২; কোনো ধরনের জন্য আলাদা দেওয়া যায়
      - `tickets:check` প্রতি ৫ মিনিটে চলে; সময় পার হলে অ্যালার্ট ও Telegram পাঠায় (বেশি/জরুরি হলে CRITICAL, বাকি WARNING)
      - আবার খুললে সময় নতুন করে শুরু
    - সমাধানের ৩ দিন পর টিকেট নিজে বন্ধ হয় (সেটিংস থেকে বদলানো যায়; ০ দিলে বন্ধ হবে না)
    - টিকেট মোছা যায় না; ইতিহাস থাকে `ticket_events` এ
  - **সেটিংস → টিকেট (`settings.manage`):** অগ্রাধিকার অনুযায়ী সময় (১–৭২০ ঘণ্টা), কত দিন পর নিজে বন্ধ; ধরন যোগ/বদল/বন্ধ (নাম, অগ্রাধিকার, নিজস্ব সময়)
  - **কাস্টমার প্রোফাইলে "টিকেট" ট্যাব:** সেই কাস্টমারের সব টিকেট; সেখান থেকে নতুন টিকেট
  - **স্টাফ অ্যাপ → আজকের কাজ:**
    - তালিকা: নিজের নামে দেওয়া খোলা টিকেট (যেটার সময় কম সেটা আগে), আর শেষ ৭ দিনে শেষ করা কাজ
    - টিকেটের পাতা: কাস্টমারকে কল, কানেকশন, [কাজ শুরু] [কাজ শেষ] (নোটসহ), নোট ও ছবি, ইতিহাস
  - **রিসেলার প্যানেল → টিকেট:**
    - শুধু নিজের কাস্টমারের টিকেট দেখে; অফিসের ভেতরের নোট দেখে না
    - নতুন টিকেট দিতে পারে; উত্তর লিখলে অফিস সবসময় দেখে
    - সমাধান হওয়া টিকেট আবার খুলতে পারে (কারণ লিখতে হয়)
  - **রেটিং:** সমাধানের পর অফিস কাস্টমারের দেওয়া ১–৫ রেটিং ও মন্তব্য বসায়; পোর্টালে কাস্টমার নিজে দেবেন ধাপ ৪ এ
  - **টিকেট রিপোর্ট:**
    - রিপোর্ট পেজে নতুন ট্যাব; ভাগ: ধরন, কে দেখেছে, এলাকা, কোথা থেকে, বা প্রতিটা টিকেট
    - কলাম: মোট, খোলা, সমাধান, সময়ের মধ্যে, সময় পার, গড় সময়, গড় রেটিং
    - প্রিন্ট ও Excel
  - **ড্যাশবোর্ড:**
    - "খোলা টিকেট" কার্ড, নিচে সময় পার কতগুলো
    - "আজ সমাধান" কার্ড, নিচে কাউকে দেওয়া হয়নি কতগুলো
    - "মনোযোগ দরকার" এ সময় পার ও কাউকে না দেওয়া টিকেট
    - মেনুতে কাউকে না দেওয়া টিকেটের সংখ্যা
  - **ছবি ও ফাইল:** ছবি ব্রাউজারেই ছোট হয় (বড় দিক সর্বোচ্চ ১৬০০px, JPEG), সার্ভারে এনক্রিপ্ট করে রাখা হয়; jpg/png/webp/pdf, একটায় সর্বোচ্চ ৮ MB
- **পরিবর্তিত ফাইল:**
  - নতুন backend:
    - `Support/Models/`: Ticket, TicketCategory, TicketComment, TicketAttachment, TicketEvent
    - `Support/Services/`: TicketService, TicketSettings, TicketView
    - `Support/Http/Controllers/`: TicketController, TicketSettingsController, StaffTicketController, ResellerTicketController, ServesTicketFiles
    - `Support/Console/CheckTickets`, `Support/routes.php`
    - migration `2026_12_23_220000_create_ticket_tables`, `tests/Feature/TicketTest.php`
  - নতুন frontend:
    - `studio/pages/support/`: Tickets, TicketTable, TicketDrawer, TicketFormDrawer, CustomerTickets
    - `studio/pages/settings/Tickets.jsx`, `staff/pages/Tasks.jsx`, `staff/pages/TicketView.jsx`, `reseller/pages/Tickets.jsx`
    - `components/tickets/`: constants, PriorityTag, SlaText, TicketFiles, TicketTimeline, TicketUpload, CommentBox, TicketInfo, MoveModal
    - `components/CustomerSearchSelect.jsx`, `hooks/useTickets.js`, `utils/compressImage.js`
  - বদল backend: `Permissions`, `DashboardController`, `ReportService`, `ReportController`, `bootstrap/app.php`, `routes/api.php`, `routes/console.php`
  - বদল frontend: `StudioApp.jsx`, `menu.jsx`, `StudioLayout.jsx`, `Dashboard.jsx`, `CustomerProfile.jsx`, `Reports.jsx`, `StaffApp.jsx`, `ResellerApp.jsx`, `MobileShell.jsx`, `StatusTag.jsx`, `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:**
  - migration আসল ডাটাবেসে চালানো: ৫টা নতুন টেবিল, ৭টা শুরুর ধরন
  - `RoleSeeder` চালানো: `tickets.view` ও `tickets.manage` পেয়েছে ম্যানেজার ও সাপোর্ট (এডমিনের আগে থেকেই সব আছে)
- **টেস্ট:**
  - `php artisan test`: ১১৪ passed (৩২৮১ assertion)
  - নতুন `TicketTest`: ৬টা টেস্ট, ১৯৭ assertion। যাচাই করে: পুরো জীবনচক্র, SLA ও অ্যালার্ট, নিজে বন্ধ, স্টাফ ও রিসেলারের সীমা, ফাইল, রিপোর্ট
  - lint পরিষ্কার, i18n ১০৯৬/১০৯৬, build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে দেখা হয়েছে:
    - Studio: তালিকা ও সংখ্যা, মেনুর সংখ্যা; ড্রয়ারে কাস্টমারকে দেখানো মন্তব্য ও ছবি (২৫ KB এ ছোট হয়েছে, ডিস্কে এনক্রিপ্টেড); সমাধান (নোট বাধ্যতামূলক) ও রেটিং; নতুন টিকেট ফর্ম
    - স্টাফ অ্যাপ: কাজের তালিকা, কাজ শুরু, ছবিসহ নোট, কাজ শেষ
    - রিসেলার: শুধু নিজের কাস্টমারের টিকেট, ভেতরের নোট লুকানো, উত্তর, আবার খোলা, নতুন টিকেট
    - ড্যাশবোর্ড, টিকেট রিপোর্ট, সেটিংস → টিকেট, প্রোফাইলের ট্যাব, ডার্ক মোড ও English
    - পরে সাময়িক ডাটাবেস ও ফাইল মুছে ফেলা হয়েছে
  - ব্রাউজারে পাওয়া ও ঠিক করা:
    - ২৩ ঘণ্টা ৫৯ মিনিটকে "১ দিন বাকি" দেখাচ্ছিল; এখন সময় নিচের দিকে গোনা হয়
    - রেটিংয়ে বাংলা ও ইংরেজি অঙ্ক মিশে যাচ্ছিল
    - রিপোর্টের ৫টা সারাংশ কার্ড দুই লাইনে চলে যাচ্ছিল
    - আবার খোলা টিকেটে পুরোনো সময়সীমা থেকে যাচ্ছিল, তাই সাথে সাথে "সময় পার" দেখাত; এখন সময় নতুন করে শুরু হয়
- **পরবর্তী কাজ:** দফা ২ — ধাপ ৪ (ফেজ ৫ক: কাস্টমার পোর্টাল, SMS ও নোটিফিকেশন), তারপর ধাপ ৫ (ফেজ ৫খ: অনলাইন পেমেন্ট)
- **সমস্যা/নোট:**
  - কাজের সময় নেওয়া সিদ্ধান্ত `chat_history.md` §২৩ এ
  - টেস্ট সার্ভার `LARAVEL_STORAGE_PATH` মানে না, তাই ব্রাউজার টেস্টের দুটো ফাইল আসল `storage/app/private/tickets` এ চলে গিয়েছিল। আসল ডাটাবেসে কোনো টিকেট নেই যাচাই করে ফাইলগুলো মুছে ফেলা হয়েছে
  - টেকনিশিয়ান নিজের নামে দেওয়া টিকেট ব্রাঞ্চ/এলাকা সীমা ছাড়াই দেখেন, কিন্তু শুধু কাজ শুরু ও শেষ করতে পারেন

## 2026-12-23 — ধাপ ২: রিপোর্ট, ড্যাশবোর্ড ও নিরাপত্তা (ফেজ ২গ)
- **ফেজ:** ২গ (দফা ১ এর দ্বিতীয় ধাপ)
- **কী করা হয়েছে:**
  - **রিপোর্ট (`/studio/reports`, নতুন `Report` মডিউল):** এক পেজে ৮টা ট্যাব:
    - বকেয়া: কত দিনের (০–৩০, ৩১–৬০, ৬১–৯০, ৯০+), সবচেয়ে পুরোনো বিল
    - কালেকশন: দিন, মাস, কে নিয়েছে, মাধ্যম বা প্রতিটা পেমেন্ট ধরে; মাধ্যম ও কালেক্টর ফিল্টার
    - এলাকা: কাস্টমার, চালু, বন্ধ, বিল, আদায়, বকেয়া
    - প্যাকেজ: চালু, বন্ধ, নতুন, মাসিক আয়, বিল
    - রিসেলার: কাস্টমার, টপ-আপ, রিচার্জ, কমিশন, কাস্টমারের বকেয়া, ব্যালেন্স
    - নতুন ও বন্ধ কাস্টমার
    - মেয়াদ শেষ হবে (ডিফল্ট আজ থেকে ৭ দিন)
    - BTRC গ্রাহক তালিকা (সাধারণ ফরম্যাট, NID ছাড়া)
    - ফিল্টার: সময় (এই মাস, গত মাস, গত ৩০ দিন এক ক্লিকে), ব্রাঞ্চ, জোন, এলাকা (সাব-এলাকাসহ), প্যাকেজ, রিসেলার
    - উপরে সারাংশ কার্ড, নিচে মোটের সারি; প্রিন্ট (সবসময় লাইট) ও Excel (বাংলা শিরোনাম, সময় ও মোটসহ; audit log এ `report_exported`)
    - স্ক্রিনে সর্বোচ্চ ২০০০ সারি (বেশি হলে লেখা আসে, Excel এ সব), সময়সীমা সর্বোচ্চ ১ বছর। অনুমতি `reports.view` (এডমিন, ম্যানেজার, অ্যাকাউন্ট্যান্ট)
  - **ড্যাশবোর্ড:**
    - স্ট্যাটাস অনুযায়ী সংখ্যা (ক্লিক করলে সেই তালিকা), এই মাসে নতুন/বন্ধ
    - এই মাসের বিলিং অগ্রগতি (কত বিল, কত আদায়, কত বাকি; ইনভয়েস স্ট্যাটাস)
    - আর্থিক সারাংশ: আজ, এই মাস, বকেয়া, অগ্রিম, মাধ্যম অনুযায়ী
    - "মনোযোগ দরকার": পেন্ডিং কাস্টমার, বকেয়ায় বন্ধ, KYC বাকি, ৬০ দিনের বেশি পুরোনো বকেয়া, অনুমোদনের অপেক্ষা
    - ৭ দিনে মেয়াদ শেষ, সাম্প্রতিক পেমেন্ট, এলাকার অবস্থা (বকেয়া/বন্ধ বেশি এমন ৮টা), রিসেলার সারাংশ (কম ব্যালেন্সসহ)
    - অনুমতি না থাকলে সেই অংশ আসে না (যেমন `billing.view` ছাড়া টাকার অংশ)
  - **কাস্টমার কবে বন্ধ হয়েছে:** `customers.left_at` — স্ট্যাটাস left হলে আজকের তারিখ, ফিরলে মুছে যায়। আগের বন্ধ কাস্টমারে শেষ পরিবর্তনের তারিখ বসানো
  - **লাইট/ডার্ক মোড:** Studio ও রিসেলার প্যানেলের হেডারে চাঁদ/সূর্য বোতাম; ব্রাউজারে মনে রাখে (`smartisp.theme`); প্রিন্ট সবসময় লাইট
  - **লগিন ইতিহাস:**
    - চার প্যানেলের সব লগিন যায় `login_activities` এ, সাথে IP ও ডিভাইস (ব্রাউজার/OS)
    - ধরন: সফল, ভুল পাসওয়ার্ড, অনুমতি নেই, 2FA ভুল, বেশি চেষ্টা
    - সেটিংস → "লগিন ও অনলাইন" (`audit.view`); প্রোফাইলে নিজের শেষ ১০টা লগিন
  - **এখন অনলাইন ও জোর করে লগআউট:**
    - অনলাইন = সেশনের মেয়াদের (১২০ মিনিট) ভেতরে কাজ করেছে এমন ইউজার (`users.view`), প্রতি মিনিটে রিফ্রেশ
    - "লগআউট করে দিন" (`users.manage`, নিজের চেয়ে বড় রোলে নয়): সব সেশন মুছে যায়, "মনে রাখুন" ও API টোকেনও বাতিল হয়
    - ইউজার তালিকার মেনুতেও আছে
  - **জোন/এলাকা সীমা:**
    - ইউজার ফর্মে জোন/এলাকার গাছ (`user_scopes`)
    - সীমা থাকলে ইউজার শুধু সেই জোন/এলাকার কাস্টমার, বিল ও পেমেন্ট দেখে (`BranchScope`)
    - কাস্টমার বানানো বা সরানোও শুধু সেখানে; Excel ইমপোর্ট করতে পারে না
    - সীমিত ইউজার অন্যকে নিজের সীমার বাইরের জায়গা দিতে পারে না
  - **ইউজারভিত্তিক বাড়তি অনুমতি:** Studio রোলের ইউজারকে রোলের বাইরে বাড়তি অনুমতি (নিজের যা আছে শুধু তাই দেওয়া যায়); তালিকায় "+N অনুমতি" ও "এলাকায় সীমিত" ট্যাগ
- **পরিবর্তিত ফাইল:**
  - নতুন: `Report/` (`Services/ReportService`, `Http/Controllers/ReportController`, `routes.php`), `Core/Models/LoginActivity.php`, `Core/Models/UserScope.php`, `Core/Services/LoginRecorder.php`, `Core/Support/UserAgent.php`, `Core/Http/Controllers/Studio/SecurityController.php`, migration `2026_12_23_200000_create_login_activities_and_user_scopes` ও `2026_12_23_210000_add_left_at_to_customers`, `tests/Feature/SecurityTest.php`, `tests/Feature/ReportTest.php`; frontend `reports/Reports.jsx`, `settings/Security.jsx`, `components/LoginStatusTag.jsx`, `hooks/useThemeMode.js`, `components/ThemeModeProvider.jsx`, `components/ThemeToggle.jsx`
  - বদল: `DashboardController`, `BillingService`, `Customer`, `User`, `BranchScope`, `UserAccess`, `UserController`, `ManagedUserResource`, `CustomerController`, `CustomerFileController`, `UserAuthController`, `CustomerAuthController`, `AppServiceProvider`, `Permissions`, `Core/routes.php`, `routes/api.php`, `CustomerBillingTest`; frontend `Dashboard.jsx`, `Users.jsx`, `Profile.jsx`, `AuthContext.jsx`, `menu.jsx`, `StudioApp.jsx`, `StudioLayout.jsx`, `ResellerApp.jsx`, `PrintModal.jsx`, `theme.js`, `index.css`, `Backup.jsx`, `Health.jsx`, `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:** দুই migration আসল ডাটাবেসে চালানো; `RoleSeeder` চালানো (`reports.view` পেয়েছে এডমিন, ম্যানেজার, অ্যাকাউন্ট্যান্ট)
- **টেস্ট:**
  - `php artisan test`: ১০৮ passed (৩০৮৪ assertion); নতুন `SecurityTest` (৬টা), `ReportTest` (৩টা), ড্যাশবোর্ডের টেস্ট বড় করা
  - lint পরিষ্কার, i18n ৯৪১/৯৪১, build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে দেখা হয়েছে:
    - ড্যাশবোর্ড লাইট ও ডার্ক; ৮টা রিপোর্ট, প্রিন্ট (ডার্ক মোডেও লাইট), Excel ডাউনলোড
    - অনলাইন ইউজার; সাপোর্টকে জোর করে লগআউট (তার পরের ক্লিকে লগিন পেজ)
    - ইউজার ড্রয়ারে জোন বাছাই ও বাড়তি অনুমতি; সীমিত সাপোর্ট শুধু নিজের জোনের ২ জন কাস্টমার দেখে, রিপোর্ট মেনু পায় না
    - লগিন ইতিহাস, প্রোফাইলে শেষ লগিন, রিসেলার প্যানেল ডার্ক
    - পরে সাময়িক ডাটাবেস মুছে ফেলা হয়েছে
  - ব্রাউজারে পাওয়া ও ঠিক করা: রিপোর্টের টেবিলে antd এর `rowKey` সতর্কবার্তা
- **পরবর্তী কাজ:** ধাপ ৩ — ফেজ ৮ক (টিকেট: ধরন, অগ্রাধিকার, অ্যাসাইন, SLA ও Telegram অ্যালার্ট, মন্তব্য ও ছবি, স্ট্যাটাসের ইতিহাস; প্রোফাইলে টিকেট ট্যাব; রিসেলার প্যানেলে টিকেট; বন্ধের পর রেটিং; টিকেট রিপোর্ট), দফা ১ এর শেষ ধাপ
- **সমস্যা/নোট:**
  - কাজের সময় নেওয়া সিদ্ধান্ত `chat_history.md` §২২ এ
  - BTRC গ্রাহক রিপোর্ট এখন সাধারণ তালিকা; মালিক ফরম্যাট দিলে কলাম বদলানো হবে। NID রিপোর্টে যায় না
  - পুরোনো বন্ধ কাস্টমারের "বন্ধের তারিখ" আসলে শেষ পরিবর্তনের দিন; নতুনগুলো সঠিক

## 2026-12-23 — ধাপ ১: কাস্টমার প্রোফাইল ২.০ ও বিলিং উন্নয়ন (ফেজ ২খ)
- **ফেজ:** ২খ (দফা ১ এর প্রথম ধাপ)
- **কী করা হয়েছে:**
  - **স্টেটমেন্ট:** প্রোফাইল → "প্রিন্ট / PDF" → স্টেটমেন্ট। তারিখ বাছাই (এই মাস, গত মাস, ৬/১২ মাস), শুরুর ব্যালেন্স (তারিখের আগের শেষ লেজার এন্ট্রি থেকে), প্রতিটা এন্ট্রি, মোট ও শেষের ব্যালেন্স; প্রিন্ট/PDF ও Excel (সর্বোচ্চ ৫০০০ এন্ট্রি)
  - **কাস্টমার ফর্ম:** লোগো, কোম্পানির তথ্য ও BTRC লাইসেন্স, কাস্টমারের ছবি (KYC এর photo), তথ্য, কানেকশন, শর্তাবলি, দুই পক্ষের সই। কাস্টমার তালিকায় "ফাঁকা ফর্ম"। শর্তাবলি সেটিংস → কোম্পানি (`form_terms`, পাবলিক API তে যায় না; না থাকলে প্রিন্টে শর্তের অংশ থাকে না)
  - **মওকুফ ও অনুমোদন:** আগের "ডিসকাউন্ট" বোতামের বদলে "মওকুফ" (`invoices.waived`, কারণ বাধ্যতামূলক, লেজারে `adjustment`)। একটা বিলে মোট মওকুফ `waiver_approval_above` (৳৫০০) এর বেশি হলে আর ইউজারের `billing.approve` না থাকলে অনুরোধ যায় (HTTP 202)। সাধারণ `ApprovalService` (ধরন → অনুমতি + handler), বিলিং → অনুমোদন পেজ, মেনুতে অপেক্ষমাণ সংখ্যা। নিজের অনুরোধ নিজে অনুমোদন করা যায় না; অনুমোদনের সময় বিল বদলে গেলে (বকেয়া কম) অনুরোধ অপেক্ষমাণই থাকে
  - **অস্থায়ী মেয়াদ:** কানেকশন ট্যাবে বোতাম (`billing.collect`), সর্বোচ্চ `temp_extend_max_days` (৩) দিন, বিল দেওয়ার আগে একবার (`billing.manage` আবার দিতে পারে)। এই সময়ে `billing:run` বন্ধ করে না; বিল দিলে মুছে যায়। বকেয়ায় বন্ধ লাইন এভাবে চালু হলে খোলা বিলের মেয়াদ সেদিন থেকে (টাকা দিয়ে চালু হওয়ার একই নিয়ম, `renew_from` = payment হলে)
  - **একসাথে কাজ (কাস্টমার তালিকা):** ক্ষতিপূরণে মেয়াদ বাড়ানো (জোন/এলাকা/প্যাকেজ, ১–১৫ দিন, শুধু চালু কানেকশন; পরের বকেয়া বিলও সরে; নির্দিষ্ট বিলিং তারিখের কাস্টমারের শেষ তারিখ একই থাকে, বাড়তি দিনের টাকা পরের বিল থেকে মওকুফ) আর প্যাকেজ বদল (একই কানেকশন টাইপ, দাম পরের বিল থেকে)
  - **নতুন বিলের নিয়ম:** নির্দিষ্ট বিলিং তারিখের কাস্টমারের মেয়াদ তারিখের সাথে না মিললে পরের বিল prorated হয়ে আবার তারিখে ফেরে
  - **রিসেলারের প্যাকেজ রেট:** রিসেলার → "প্যাকেজ রেট"। রেট থাকলে কমিশনের বদলে রেট কাটা হয় (কমিশন = বিল − রেট, মাইনাসও হতে পারে); রিসেলার প্যানেলে প্যাকেজের পাশে "আপনার খরচ"
  - **স্টাফ অ্যাপ:** কাস্টমার সার্চ (আইডি, নাম, মোবাইল, ইউজারনেম), কাস্টমারের পাতা (কল, বকেয়া বিল, কানেকশন ও অস্থায়ী মেয়াদ, সাম্প্রতিক পেমেন্ট), টাকা জমা ও রসিদ (কালেক্টর ও ফিল্ড স্টাফ; নগদ/bKash/Nagad; আগের তারিখ দেওয়া যায় না), নিজের দিনের কালেকশন
  - শেয়ার্ড: `Core/Support/Xlsx` (Excel ডাউনলোড), `Billing/Support/PaymentRules` (Studio ও স্টাফের একই নিয়ম), `PrintModal` এ লোগো ও টুলবার, প্রিন্টের CSS; স্টাফ অ্যাপে `RowList` (antd এর `List` deprecated)
- **ভুল ঠিক:** `PrintModal` কোম্পানির তথ্য পড়ত না (`useCompany` এর ফল ভুলভাবে নেওয়া) — রসিদ ও বিলে এখন কোম্পানির নাম ও ঠিকানা আসে
- **পরিবর্তিত ফাইল:**
  - নতুন: `Core/Models/ApprovalRequest.php`, `Core/Services/ApprovalService.php`, `Core/Http/Controllers/Studio/ApprovalController.php`, `Core/Support/Xlsx.php`, `Billing/Http/Controllers/StatementController.php`, `Billing/Http/Controllers/StaffController.php`, `Billing/Support/PaymentRules.php`, `Customer/Http/Controllers/ServiceBulkController.php`, `Customer/Models/ResellerPackageRate.php`, migration `2026_12_23_100000_create_approval_requests_and_billing_extras`, `tests/Feature/BillingToolsTest.php`; frontend `billing/StatementModal.jsx`, `billing/Approvals.jsx`, `customers/CustomerFormModal.jsx`, `customers/BulkDrawers.jsx`, `staff/pages/` (Search, CustomerView, Collection), `staff/components/RowList.jsx`
  - বদল: `BillingService`, `BillingSettings`, `BillingController`, `InvoiceResource`, `Invoice`, `Billing/routes.php`, `Customer/routes.php`, `ServiceController`, `ResellerController`, `ResellerPanelController`, `ResellerService`, `Reseller`, `CustomerService`, `CustomerResource`, `CustomerFileController`, `Permissions`, `CompanyController`, `Core/routes.php`, `AuditLog`; frontend `PrintModal`, `index.css`, `CustomerProfile`, `CustomerList`, `ServicesTab`, `InvoiceModal`, `ReceiptModal`, `CustomerCell`, `Resellers`, reseller `CustomerNew`, settings `Billing` ও `Company`, `menu.jsx`, `StudioApp`, `StudioLayout`, `StaffApp`, `StatusTag`, `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:** নতুন migration আসল ডাটাবেসে চালানো হয়েছে; `RoleSeeder` চালানো (এডমিন `billing.approve` পেয়েছে)
- **টেস্ট:**
  - `php artisan test`: ৯৯ passed (২৮৮৬ assertion); নতুন `BillingToolsTest` (৯টা) ও রিসেলার রেটের টেস্ট
  - lint পরিষ্কার, i18n ৭৭৮/৭৭৮, build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে: ফাঁকা ও পূরণ করা ফর্ম, স্টেটমেন্ট, হিসাবরক্ষকের ৬০০ টাকার মওকুফ → অনুমোদন পেজ (মেনুতে ১) → সুপার এডমিনের অনুমোদন, অস্থায়ী মেয়াদ, একসাথে মেয়াদ বাড়ানো ও প্যাকেজ বদল, রিসেলার রেট ও রিসেলার প্যানেলে খরচ, দুই সেটিংস পেজ, স্টাফ অ্যাপে সার্চ → টাকা জমা → রসিদ → কালেকশন। পরে সাময়িক ডাটাবেস মুছে ফেলা হয়েছে
  - ব্রাউজারে পাওয়া ও ঠিক করা: শর্তাবলির বাংলা নম্বর দুবার দেখাত; অনুমোদনের তালিকায় কাস্টমারের মোবাইল আসত না; অস্থায়ী মেয়াদে চালু অবস্থায় টাকা দিলে মেয়াদ পুরোনো তারিখেই থাকত আর পরদিন আবার বন্ধ হত (এখন চালু হওয়ার দিন থেকে নতুন মেয়াদ, টেস্টে যোগ করা)
- **পরবর্তী কাজ:** ধাপ ২ — ফেজ ২গ (রিপোর্ট, ড্যাশবোর্ড, লাইট/ডার্ক মোড, লগিন ইতিহাস, অনলাইন ইউজার ও জোর করে লগআউট, জোন/এলাকা সীমা, ইউজারভিত্তিক অনুমতি), দফা ১ এর ভেতরে থামা ছাড়া; তারপর ধাপ ৩ (টিকেট)
- **সমস্যা/নোট:**
  - কাজের সময় নেওয়া সিদ্ধান্তগুলো (মওকুফের সীমা ৫০০, অস্থায়ী ৩ দিন, শুধু এডমিন অনুমোদন দেয় ইত্যাদি) সেটিংস ও রোল থেকে বদলানো যায়; `chat_history.md` §২১ এ লেখা
  - স্টেটমেন্টের তারিখ = লেজারে এন্ট্রির সময় (আগের তারিখ দিয়ে নেওয়া পেমেন্টও যেদিন এন্ট্রি হয়েছে সেদিনে দেখায়), যাতে চলতি ব্যালেন্স ঠিক থাকে

## 2026-12-22 — ফাইনাল প্ল্যান: মালিকের নতুন চাহিদা ও CIS এর সাথে তুলনা
- **ফেজ:** প্ল্যান (সব ফেজ)
- **কী করা হয়েছে:**
  - মালিকের নতুন চাহিদা (কাস্টমার প্রোফাইল, পোর্টাল, প্রোডাক্ট বিক্রি, ইনভেন্টরি, অ্যাকাউন্টস) আর প্রতিযোগী সফটওয়্যার CIS এর ১৯ গ্রুপের ফিচার মিলিয়ে ১৪ ধাপের কাজের ক্রম (`plan.md` §৩ক)
  - বড় ফেজ ভাগ: ২খ, ২গ, ৫ক/৫খ, ৮ক/৮খ, ৯ক/৯খ, ১০ক/১০খ; প্রতিটার চেকলিস্ট; CIS তুলনা (§৪ক); নতুন প্রয়োজনীয় তথ্যের তালিকা (§৬)
  - `database_schema.md` এ নতুন খসড়া টেবিল (v0.7, কোনো migration নয়), `UI.md` এ পরিকল্পিত মেনু, প্রোফাইলের ট্যাব, পোর্টাল ও ড্যাশবোর্ড, `architecture.md` এ পরিকল্পিত মডিউল
- **পরিবর্তিত ফাইল:** `plan.md`, `database_schema.md`, `UI.md`, `architecture.md`, `chat_history.md`, `CLAUDE.md`
- **পরবর্তী কাজ:** ধাপ ১ — ফেজ ২খ (কাস্টমার প্রোফাইল ২.০ ও বিলিং উন্নয়ন: স্টেটমেন্ট, কাস্টমার ফর্ম, মওকুফ/সমন্বয় ও অনুমোদন, অস্থায়ী মেয়াদ, বাল্ক মেয়াদ বাড়ানো, রিসেলারের প্যাকেজভিত্তিক দাম, স্টাফ প্যানেলে বিল নেওয়া), মালিকের সম্মতির পর
- **সমস্যা/নোট:**
  - ফেজ নম্বর বদলানো হয়নি: কোডের মেনু (`apps/studio/menu.jsx`) আর "শীঘ্রই আসছে" পেজে ফেজ নম্বর দেখায়
  - "অনু" কে ONU ধরা হয়েছে; ভুল হলে মালিক জানাবেন

## 2026-12-22 — এডমিনদের জন্য 2FA বাধ্যতামূলক (ফেজ ১)
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - সুপার এডমিন, এডমিন, অ্যাকাউন্ট্যান্ট ও লগ অফিসারের 2FA চালু না থাকলে Studio এর API 403 (`code: two_factor_setup_required`) দেয়; শুধু `studio/auth/*` (me, 2FA সেটআপ, পাসওয়ার্ড বদল, লগআউট) খোলা
  - Frontend: `TwoFactorGate` লগিনের পর পুরো পেজ জুড়ে 2FA সেটআপ দেখায়, চালু হলে যে পেজ খুলতে চেয়েছিলেন সেখানে যায়; মাঝপথে রোল বদলালে পরের ক্লিকেই এই পেজ আসে (403 → `me` আবার আনা)
  - এই রোলগুলো 2FA বন্ধ করতে পারে না (409); প্রোফাইলে "বাধ্যতামূলক" লেখা; ইউজার তালিকায় "বাকি (বাধ্যতামূলক)" ট্যাগ
  - ফোন হারালে: অন্য এডমিন ইউজার পেজ থেকে রিসেট করবেন, অথবা সার্ভারে `php artisan user:reset-two-factor <মোবাইল/ইমেইল>` (নিশ্চিত করতে হয়, audit log এ থাকে)
  - `.env` এ `TWO_FACTOR_MANDATORY=false` দিলে নিয়ম বন্ধ হয় (টেস্টে বন্ধ, `TwoFactorTest` এ চালু)
  - 2FA কার্ড `Profile.jsx` থেকে আলাদা কম্পোনেন্টে (`components/TwoFactorCard.jsx`)
- **পরিবর্তিত ফাইল:** `config/auth.php`, `Core/Models/User.php`, `Core/Http/Middleware/EnsurePanel.php`, `Core/Http/Controllers/Auth/TwoFactorController.php`, `Core/Http/Resources/UserResource.php`, `Core/Console/ResetTwoFactor.php` (নতুন), `bootstrap/app.php`, `phpunit.xml`, `tests/Feature/TwoFactorTest.php` (নতুন); frontend `apps/studio/TwoFactorGate.jsx` ও `components/TwoFactorCard.jsx` (নতুন), `StudioApp.jsx`, `Profile.jsx`, `settings/Users.jsx`, `api/client.js`, `auth/AuthContext.jsx`, `i18n/bn.js`, `i18n/en.js`
- **টেস্ট:**
  - `php artisan test`: ৮৯ passed (২৬৭৩ assertion), এর মধ্যে নতুন ৬টা 2FA টেস্ট
  - lint পরিষ্কার, i18n ৬৮৮/৬৮৮
  - সাময়িক ডাটাবেসে ব্রাউজারে পুরো ধারা: লগিন → বাধ্যতামূলক পেজ → QR → কোড → Studio; মোবাইল; মাঝপথে রোল বদল। পরে সাময়িক ডাটাবেস মুছে ফেলা হয়েছে
- **আসল সিস্টেমে:** কোড ও build লাইভ; সুপার এডমিন পরের বার Studio তে ঢুকলেই 2FA চালু করতে হবে
- **পরবর্তী কাজ:** ফাইনাল প্ল্যান (উপরের এন্ট্রি)
- **সমস্যা/নোট:** Ubuntu সেটআপ স্ক্রিপ্ট ও cPanel deploy এখন করা হলো না। কোন সার্ভারে চলবে তা ঠিক হলে Go-Live এর আগে করা হবে (ধাপ ১০ ও ১৪)

## 2026-12-22 — PHP OPcache চালু ও MySQL এর মেমোরি বাড়ানো
- **ফেজ:** ১ (সার্ভার), মালিকের অনুমতিতে
- **কী করা হয়েছে:**
  - `F:\web\php\php.ini`: OPcache চালু (২৫৬MB, ২০০০০ ফাইল, `validate_timestamps=1`, `revalidate_freq=2`), JIT `disable`
  - `F:\web\mysql\bin\my.ini`: `innodb_buffer_pool_size` 16M → 1G
  - আগের কনফিগ `.bak-20261222` নামে রাখা; লাইনের শেষ (CRLF) অক্ষত, শুধু ওই লাইনগুলো বদলানো
  - MySQL একবার (২.৪ সে), Apache দুবার (৩.৫ সে করে) রিস্টার্ট। দ্বিতীয়বার JIT বন্ধ করতে
- **ফল:** ডাটাবেস লাগে না এমন API ০.১৮ → ০.০১৬ সেকেন্ড; ডাটাবেস লাগে এমন API ০.১৯ → ০.০৩–০.১২ সেকেন্ড (মাপার সময় একই MySQL এ অন্য প্রজেক্টের টেস্ট চলছিল)
- **যাচাই:** `php -v` এ OPcache, `@@innodb_buffer_pool_size` = 1024MB, পেজগুলো 200, `.env` 403, কোনো অ্যালার্ট ওঠেনি, হেলথ চেক ও scheduler চলছে
- **পরবর্তী কাজ:** আগের এন্ট্রির মতো (ফেজ ১ এর বাকি, তারপর ফেজ ৩)
- **সমস্যা/নোট:**
  - JIT চালু অথচ buffer 0 থাকায় প্রথম রিস্টার্টের পর `error.log` এ ১১৫০টা `VirtualProtect() failed [87]` লাইন এসেছিল (প্রতিটা নতুন ক্যাশ হওয়া ফাইলে একটা); JIT বন্ধের পর আর আসে না
  - Apache চালুর সময় `sodium` লোড না হওয়ার সতর্কতা আগে থেকেই আছে; আমাদের কোড sodium ব্যবহার করে না
  - একই MySQL এ অন্য প্রজেক্টের টেস্ট চললে এই সাইটের query মাঝে মাঝে আটকে যায়

## 2026-12-22 — ফেজ ২: প্যাকেজ, কাস্টমার, KYC, বিলিং ও রিসেলার
- **ফেজ:** ২
- **কী করা হয়েছে:**
  - `Modules/Package`: প্যাকেজ (স্পিড, দাম, মেয়াদ মাস/দিন/ঘণ্টা, MikroTik profile ও RADIUS group এর নাম, ওয়েবসাইটে দেখাবে কিনা)
  - `Modules/Customer`: কাস্টমার তালিকা (৭০০০+ রো, ফিল্টার, সর্ট), নতুন কাস্টমার ও প্রথম কানেকশন একসাথে, প্রোফাইল (তথ্য, কানেকশন, ইনভয়েস, পেমেন্ট, লেজার), একাধিক কানেকশন, লাইন বন্ধ/চালু, স্ট্যাটাস (ফ্রি সহ), কাস্টমার পোর্টাল চালু/বন্ধ
  - KYC: NID নম্বর এনক্রিপ্টেড (খোঁজার জন্য hash), NID/ছবি/চুক্তির ফাইল এনক্রিপ্ট করে রাখা, যাচাই/বাতিল, KYC যাচাই পেজ
  - `Modules/Billing`: `billing:run` প্রতি ঘণ্টায় মেয়াদ শেষের ৫ দিন আগে বিল বানায় ও মেয়াদ + grace শেষে লাইন বন্ধ করে; প্রথম বিল prorated বা পূর্ণ, সংযোগ ফি (OTC), আলাদা বিল, ডিসকাউন্ট, বিল বাতিল; টাকা জমা (ক্যাশ/bKash/Nagad/ব্যাংক, কে নিয়েছে), আংশিক ও অগ্রিম, পুরোনো বিল আগে শোধ; রসিদ প্রিন্ট; পেমেন্ট বাতিলে মেয়াদ আগের জায়গায় ফেরে; সব হিসাব কাস্টমার লেজারে; বকেয়া, ইনভয়েস, পেমেন্ট পেজ; সেটিংস → বিলিং নিয়ম
  - Excel ইমপোর্ট (টেমপ্লেট, ২৫০ রো করে, সব ভুল একসাথে দেখায়) ও এক্সপোর্ট
  - ড্যাশবোর্ডে আসল সংখ্যা ও ৬ মাসের কালেকশন; হেডারের গ্লোবাল সার্চ এখন কাজ করে
  - রিসেলার: Studio → কাস্টমার → রিসেলার (ব্যালেন্স দেওয়া, বাড়ানো/কমানো, লেনদেন)। রিসেলার প্যানেল: ড্যাশবোর্ড, আমার কাস্টমার, নতুন কাস্টমার, রিচার্জ/কালেকশন, কাস্টমারের পেজ (বকেয়া শোধ, পরের মেয়াদ রিচার্জ, এডিট, পাসওয়ার্ড দেখা, রসিদ), ব্যালেন্স ও লেনদেন, কমিশন রিপোর্ট
  - `Core/Support/BranchScope`: ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চ, রিসেলার শুধু নিজের কাস্টমার দেখে
  - অনুমতি: `customers`, `kyc`, `packages`, `billing` (view/collect/manage), `resellers`
- **বাগ ঠিক:** লগআউট বা অন্য ইউজার লগিন করলে আগের ইউজারের কাস্টমার ডাটা ব্রাউজারের মেমোরিতে থেকে যেত, এখন মুছে যায়; মোবাইলে রিসেলার হেডার ভেঙে যেত; Excel এর তারিখ সংখ্যা হয়ে আসত; ৭০০০ রো ইমপোর্টে ৫৯৭ সেকেন্ড লাগত, এখন ৯৩; রসিদ প্রিন্টে ফাঁকা দ্বিতীয় পাতা
- **টেস্ট:**
  - `php artisan test`: ৮৩ passed (২৬১৬ assertion), এর মধ্যে বিলিং ২৪টা ও রিসেলার ৯টা
  - ৭০০০ কাস্টমারের সাময়িক ডাটাবেসে ব্রাউজারে সব পেজ, English, মোবাইল ৩৯০px, অনুমতি ছাড়া ইউজার; রিসেলারের পুরো ধারা (ব্যালেন্স দেওয়া → নতুন কাস্টমার → রিচার্জ → কমিশন → কম ব্যালেন্সে আটকানো)
  - মাপ: ইমপোর্ট ৯৩ সে, প্রথম বিলিং রানে ১৪০৩টা বিল ১০৯ সে, পরের রান ০.৩ সে
- **আসল সিস্টেমে:** দুটো migration, `RoleSeeder`, build; scheduler এ `billing:run` প্রতি ঘণ্টার ৫ মিনিটে (এখনো কাস্টমার নেই)
- **পরবর্তী কাজ:** ফেজ ১ এর বাকি (Ubuntu সার্ভার সেটআপ স্ক্রিপ্ট, cPanel deploy, এডমিন/অ্যাকাউন্ট্যান্ট/লগ অফিসারের জন্য 2FA বাধ্যতামূলক), তারপর ফেজ ৩ (MikroTik ও RADIUS, RouterOS ভার্সন লাগবে)। মালিক: ব্রাঞ্চ ও প্যাকেজ বানিয়ে Excel থেকে কাস্টমার আনা।
- **সমস্যা/নোট:**
  - লাইন "বন্ধ" এখন শুধু সফটওয়্যারের হিসাবে; রাউটারে আসল বন্ধ/চালু ফেজ ৩ এ
  - PHP OPcache বন্ধ ও MySQL `innodb_buffer_pool_size=16M`: ৭০০০ কাস্টমারে সাইট ধীর হবে। বদলাতে Apache ও MySQL রিস্টার্ট লাগবে, মালিকের অনুমতির অপেক্ষায়

## 2026-12-20 — সার্ভার হেলথ ও Telegram অ্যালার্ট (ফেজ ১, ধাপ ৪)
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - `Modules/Monitoring`: `health:check` প্রতি ৫ মিনিটে CPU, RAM, ডিস্ক, ওয়েব, ডাটাবেস সংযোগ, ইন্টারনেট, ঘড়ি, queue, ব্যর্থ কাজ ও ব্যাকআপ দেখে
  - `Modules/Notification`: `alerts` টেবিল ও `AlertCenter`; একই সমস্যায় বারবার বার্তা যায় না, নেট না থাকলে পরে যায়, ঠিক হলেও জানায়। ব্যাকআপের অ্যালার্টও এখন এখান দিয়ে
  - MySQL বন্ধ থাকলেও Telegram এ খবর যায় (`DatabaseWatch`); সার্ভার বন্ধ থাকলে চালু হওয়ার পর কতক্ষণ বন্ধ ছিল জানায়
  - Studio → সেটিংস → সার্ভার ও অ্যালার্ট পেজ; হেডারের বেল ও ড্যাশবোর্ডের অ্যালার্ট প্যানেল এখন আসল; Telegram সেটিংস ব্যাকআপ পেজ থেকে এখানে সরানো
- **বাগ ঠিক:** মোবাইলে Studio হেডার চওড়ায় ধরত না; ড্যাশবোর্ডে antd `List` এর deprecated সতর্কতা
- **টেস্ট:**
  - `php artisan test`: ৫০ passed (৩২৪ assertion), ১৪টা হেলথের
  - সাময়িক ডাটাবেসে আসল মাপ; ভুল পোর্ট দিয়ে ডাটাবেস বন্ধের অবস্থা; ব্রাউজারে পেজ, বেল, মোবাইল, অনুমতি ছাড়া ইউজার
  - **যাচাই হয়নি:** আসল Telegram বার্তা (বট লাগবে); Linux এ মাপ নেওয়ার অংশ
- **আসল সিস্টেমে:** migration ও `RoleSeeder` চালানো, build করা, scheduler থেকে চেক চলছে
- **পরবর্তী কাজ (ফেজ ১, ধাপ ৫):** Ubuntu সার্ভার সেটআপ স্ক্রিপ্ট ও cPanel deploy অপশন। তারপর ফেজ ২।
- **সমস্যা/নোট:**
  - এই পিসির Windows Time (`w32time`) সার্ভিস বন্ধ। ঘড়ি এখন ০.৩ সেকেন্ড এদিক-ওদিক; ২ সেকেন্ড হলে অ্যালার্ট আসবে
  - scheduler এই ফোল্ডারের কোডই চালায়: নতুন টেবিল লাগে এমন কমান্ড `routes/console.php` এ যোগ করার আগে আসল ডাটাবেসে migration দিতে হবে
  - হেডারের ব্রাঞ্চ সিলেক্ট ও গ্লোবাল সার্চ এখনো শুধু দেখানোর জন্য

## 2026-12-20 — ব্যাকআপ সিস্টেম (ফেজ ১, ধাপ ৩)
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - `Modules/Backup`: এনক্রিপ্টেড ডাটাবেস ও ফাইল ব্যাকআপ, Drive আপলোড (rclone), মেয়াদ শেষে ডিলিট, সাপ্তাহিক রিস্টোর টেস্ট। কমান্ড: `backup:run`, `backup:restore`, `backup:restore-test`, `backup:connect-drive`
  - `Modules/Notification`: ছোট Telegram নোটিফায়ার (Server Health ও এটাই ব্যবহার করবে)
  - Studio → সেটিংস → ব্যাকআপ পেজ; ড্যাশবোর্ডে শেষ ব্যাকআপের আসল সময়; permission `backup.view`, `backup.manage`
  - `routes/console.php` এ scheduler (ব্যাকআপ, রিস্টোর টেস্ট, queue), `deploy/windows/install-scheduler.ps1`, `deploy/backup/README.md`
- **খসড়া থেকে বদল:** zstd এর বদলে gzip (PHP তে আলাদা কিছু লাগে না, যেকোনো কম্পিউটারে খোলা যায়); ওয়েব থেকে রিস্টোর রাখা হয়নি
- **বাগ ঠিক (টেস্টে ধরা পড়েছে):** dump এ `cache_locks` চলে যাওয়ায় রিস্টোরের পর ৪ ঘণ্টা নতুন ব্যাকআপ আটকে থাকত; এখন `cache`, `cache_locks`, `sessions` এর শুধু কাঠামো যায়
- **পরিবর্তিত ফাইল:** `backend/app/Modules/{Backup,Notification}/`, `backend/config/backup.php`, `backend/config/queue.php`, `backend/routes/`, migration `2026_12_20_000000`, `frontend/src/apps/studio/pages/settings/Backup.jsx`, `deploy/`, ডক
- **টেস্ট:**
  - `php artisan test`: ৩৭ passed (২৬০ assertion), এর ১৮টা ব্যাকআপের
  - আসল mysqldump/rclone দিয়ে সাময়িক ডাটাবেসে (পরে মুছে ফেলা): ১৫ লাখ সারি ৩০ সেকেন্ডে ব্যাকআপ, ১ মিনিটে রিস্টোর, checksum হুবহু; বাংলা/ইমোজি ঠিক; শুধু `openssl` দিয়ে খোলা যায়; ভুল key, কাটা ফাইল ও ভুল পাথে স্পষ্ট এরর
  - ব্রাউজার: key তৈরি, ব্যাকআপ চালানো, ডাউনলোড, ভুল ইনপুট, মোবাইল, English
  - **যাচাই হয়নি:** আসল Google Drive (টেস্টে Drive এর জায়গায় লোকাল ফোল্ডার ছিল), আসল Telegram বার্তা
- **আসল সিস্টেমে:** migration ও `RoleSeeder` চালানো, build করা। `.env`: `BACKUP_PATH=C:/SmartISP365-Backup` (ডাটাবেস F তে, C আলাদা ফিজিক্যাল ডিস্ক), `BACKUP_MYSQL_BIN`, `BACKUP_RCLONE_BIN`। rclone 1.76.1 `C:\Users\Administrator\tools\rclone` এ (অফিসিয়াল SHA-256 মেলানো)
- **পরবর্তী কাজ (ফেজ ১, ধাপ ৪):** Server Health Monitor + Telegram অ্যালার্ট।
- **সমস্যা/নোট:**
  - **ব্যাকআপ এখনো চলছে না।** বাকি: মালিকের key তৈরি, Drive যুক্ত করা (plan.md ফেজ ১)। Windows task "SmartISP365 Scheduler" মালিকের অনুমতিতে বসানো হয়েছে, প্রতি মিনিটে চলছে
  - রিস্টোরের পর `backups` টেবিলও পুরোনো হয়, তাই তার পরের ব্যাকআপগুলো তালিকায় থাকে না (ফাইল থাকে)

## 2026-12-19 — Studio সেটিংস: Branch/Zone/Area, কোম্পানি, ইউজার ও রোল, অডিট লগ (ফেজ ১, ধাপ ২)
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - **অনুমতি:** `Permissions.php` এ ৭টি permission, রাউটে `can:`; `RoleSeeder` শুধু নতুন permission এর ডিফল্ট দেয়; `UserAccess` নিজের চেয়ে বেশি অনুমতির ইউজার/রোলে হাত দিতে দেয় না
  - **API:** locations গাছ + branch/zone/area CRUD (ভেতরে কিছু থাকলে মোছা যায় না), কোম্পানি সেটিংস + লোগো + পাবলিক API, ইউজার CRUD (রিসেলার হলে `resellers` রেকর্ডও), পাসওয়ার্ড ও 2FA রিসেট, রোলের অনুমতি, অডিট লগ তালিকা
  - ব্রাঞ্চ-নির্দিষ্ট ইউজার শুধু নিজের ব্রাঞ্চের জায়গা, ইউজার ও অডিট লগ দেখে
  - **Frontend:** সেটিংসের ৪টি পেজ, শেয়ার্ড কম্পোনেন্ট, অনুমতি অনুযায়ী মেনু; ওয়েবসাইট ও লগিন পেজে কোম্পানির নাম/লোগো/যোগাযোগ
  - বাংলা validation বার্তা (`lang/bn/validation.php`)
- **বাগ ঠিক:**
  - `Setting` এনক্রিপ্টেড মান খুলে cache টেবিলে রাখছিল; এখন cache এ এনক্রিপ্টেডই থাকে
  - লগিনের পর আগের পেজে না ফিরে সবসময় ড্যাশবোর্ডে যেত (`LoginPage`)
  - route model binding এর আগে এখন প্যানেল যাচাই হয় (লগিন ছাড়া 404/401 দেখে id আছে কি না বোঝা যেত)
  - `phpunit.xml` এ `APP_URL=http://localhost` (না হলে টেস্টের রিকোয়েস্ট `/smartisp` এর কারণে SPA রাউটে যেত)
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Core/**`, `backend/bootstrap/app.php`, `backend/lang/bn/`, `backend/database/seeders/RoleSeeder.php`, `backend/tests/Feature/StudioSettingsTest.php`, `frontend/src/**`, ডক
- **টেস্ট:**
  - `php artisan test`: ১৯ passed (১৪৬ assertion)
  - ব্রাউজার (playwright, আলাদা সাময়িক ডাটাবেসে, টেস্টের পর মুছে ফেলা): চারটি পেজের কাজ, ভুল ইনপুটের বার্তা, ব্রাঞ্চ-নির্দিষ্ট সাপোর্ট ইউজার, 403 পেজ, রিসেলার লগিন, 2FA লগিন
  - আসল ডাটাবেসে শুধু `RoleSeeder` চালানো হয়েছে (৭ permission); build এর পর /smartisp, /studio, API ঠিক আছে, `.env` 403
- **পরবর্তী কাজ (ফেজ ১, ধাপ ৩):** Google Drive ব্যাকআপ (প্রতি ৩ ঘণ্টা, ৩০ দিন, encryption, Backup Dashboard), তারপর Server Health Monitor + Telegram অ্যালার্ট।
- **সমস্যা/নোট:**
  - ব্যাকআপের Drive অংশ চালু করতে মালিকের Google অ্যাকাউন্ট ও encryption key রাখার সিদ্ধান্ত লাগবে; লোকাল ব্যাকআপ অংশ তার আগেই করা যায়
  - হেডারের ব্রাঞ্চ সিলেক্ট, গ্লোবাল সার্চ ও নোটিফিকেশন বেল এখনো শুধু দেখানোর জন্য
  - মোবাইল স্ক্রিনে (390px) Studio হেডার চওড়ায় ধরে না; ইউজার মেনু কেটে যায়
  - 2FA এখনো ঐচ্ছিক; architecture §১১ অনুযায়ী এডমিন রোলে বাধ্যতামূলক করা বাকি

## 2026-12-19 — VS Code ও নতুন সেশনের জন্য প্রজেক্ট ফোল্ডার প্রস্তুত
- **ফেজ:** ১ (সহায়ক কাজ)
- **কী করা হয়েছে:**
  - `.vscode/settings.json` — টার্মিনালের PATH এ php/mysql/composer, PHP 8.2 validate, vendor/node_modules/build ফোল্ডার সার্চ থেকে বাদ
  - `.vscode/tasks.json` — Frontend build/lint, Check (lint + build), Dev server (Laravel :8000 + Vite :5173), migrate, migrate status, cache clear, route list, tests
  - `.vscode/extensions.json` — সুপারিশকৃত এক্সটেনশন (Claude Code, Intelephense, Laravel, Oxc, DotENV)
  - `.gitignore` — `.vscode` এর এই তিনটা ফাইল commit হবে, বাকি না; `.claude/settings.local.json` বাদ
  - `CLAUDE.md` — "নতুন সেশন শুরু হলে" অংশ, VS Code টাস্ক, টেস্ট ও ডাটাবেস নিয়ম (migrate:fresh নিষেধ, টেস্ট ডেটা মুছে ফেলা, পাসওয়ার্ড commit না করা)
  - GitHub এ history force push সম্পন্ন — Contributors API তে শুধু `lifewithsagor` (৭ commit)
- **টেস্ট:** Vite dev server (:5173) → proxy → Laravel (:8000): পেজ 200, CSRF 204, লগিন API 422 (ভুল পাসওয়ার্ড, সঠিক বার্তা) — dev mode কাজ করে। `php artisan test` 2 passed।
- **পরবর্তী কাজ (ফেজ ১, ধাপ ২):** Branch/Zone/Area CRUD (API + UI), কোম্পানি Settings, ইউজার ও রোল ম্যানেজমেন্ট, Audit log viewer।
- **সমস্যা/নোট:**
  - প্রজেক্টের `.claude/settings.json` (Claude এর অনুমতি তালিকা) Claude Code এর নিরাপত্তা নিয়মে আটকে গেছে — দরকার হলে মালিক নিজে `/permissions` দিয়ে যোগ করবেন।
  - GitHub রিপো পেজের Contributors সাইডবার cache থেকে দেখায়, আপডেট হতে সময় লাগতে পারে।

---

## 2026-12-19 — চার প্যানেলের Auth (backend + frontend), ওয়েবসাইট হোম, GitHub contributor ঠিক করা
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - **Backend (Core + Customer মডিউল):**
    - migration: `branches/zones/areas`, `users` (2FA, branch, status), spatie permission (+`roles.panel`), `settings`, `audit_logs`, `resellers`, `customers`
    - `Panel` ম্যাপ: studio (super_admin, admin, manager, accountant, support, log_officer) · staff (technician, collector, field_staff) · reseller (reseller) · customer (`customers` টেবিল, guard `customer`)
    - API: `/api/v1/{studio|staff|reseller|customer}/auth/login|me|logout|password`; Studio 2FA লগিন ধাপ ও 2FA setup/confirm/disable
    - `panel:<name>` middleware, ভুল প্যানেলে লগিন 403, লগিন rate limit (ইউজারনেম+IP মিনিটে ৫, IP মিনিটে ২০), সব লগিন/লগআউট/ব্যর্থতা audit log এ
    - বাংলা JSON এরর (401/403/404/419/422/429/500)
    - seeder: সব রোল + `.env` এর `SUPERADMIN_*` থেকে সুপার এডমিন (পাসওয়ার্ড না দিলে random)
  - **বাগ ঠিক:** rate limit এর 429 ভুল করে 500 আসছিল, কারণ `Throwable` render callback `HttpResponseException` কেও ধরছিল। এখন সেটার নিজের response ফেরত যায়।
  - **Frontend:**
    - `apps/admin` → `apps/studio`, সব Studio রাউট `/studio` এর নিচে
    - নতুন অ্যাপ: `portal` (`/login`, `/account`), `staff` (`/staff`), `reseller` (`/reseller`), `website` (`/`, 404 পেজ)
    - প্যানেলভিত্তিক `AuthProvider`/`PanelProvider`/`useAuth`, শেয়ার্ড `LoginPage` (2FA ধাপ সহ), `MobileShell`, `ChangePasswordForm`, `ProfileCard`
    - Studio প্রোফাইল: পাসওয়ার্ড পরিবর্তন, 2FA চালু (QR কোড + কী) / বন্ধ (পাসওয়ার্ড দিয়ে)
    - axios: 419 এ CSRF নিয়ে একবার retry, 401 এ সেই প্যানেলের লগিন পেজে
    - প্রতি অ্যাপ আলাদা lazy chunk
    - **ডেমো মোড পুরোপুরি বাদ** (`VITE_DEMO_MODE` আর নেই)
  - **GitHub:** মালিকের নির্দেশে ("গিটহাবে Contributors এ শুধু lifewithsagor থাকবে") আগের সব commit থেকে `Co-Authored-By` লাইন বাদ দিয়ে history নতুন করে লেখা হয়েছে, author নাম `lifewithsagor`। এরপর থেকে কোনো co-author লাইন যাবে না (CLAUDE.md "Git নিয়ম")। পুরনো history এর ব্যাকআপ bundle রাখা হয়েছে।
- **পরিবর্তিত ফাইল:**
  - `backend/app/Modules/Core/**`, `backend/app/Modules/Customer/**`, `backend/bootstrap/app.php`, `backend/app/Providers/AppServiceProvider.php`, `backend/config/auth.php`, `backend/database/**`, `backend/routes/api.php`
  - `frontend/src/**` (App.jsx, auth/, api/, apps/studio|portal|staff|reseller|website, components/, i18n/), `frontend/.env.example`
  - ডক: `plan.md`, `architecture.md`, `database_schema.md`, `UI.md`, `README.md`, `CLAUDE.md`, `chat_history.md`
- **টেস্ট:**
  - curl (চার প্যানেল): CSRF 204 → লগিন 200 → নিজের `me` 200, অন্য প্যানেলের `me` 403/401 → লগআউট → `me` 401
  - স্টাফ বা রিসেলার দিয়ে `/studio` বা `/staff` এ লগিন → 403 "এই অ্যাকাউন্ট দিয়ে এখানে লগিন করা যাবে না"
  - ভুল পাসওয়ার্ড 422, খালি ফর্ম 422, CSRF ছাড়া 419, ৬ষ্ঠ ভুল চেষ্টায় 429
  - ব্রাউজার (playwright):
    - ওয়েবসাইট `/`: শুধু `/login` এর লিংক আছে
    - `/studio/dashboard` → লগিনে যায় → লগিনের পর ফেরত আসে
    - 2FA: চালু → লগআউট → লগিন → ভুল কোডে "কোডটি সঠিক নয়" → সঠিক কোডে ড্যাশবোর্ড
    - পাসওয়ার্ড পরিবর্তন: ভুল বর্তমান পাসওয়ার্ডে এরর, সঠিকে সফল
    - রিসেলার ড্যাশবোর্ড ও ব্যালেন্স; স্টাফ ও কাস্টমার মোবাইল (390px) শেল
    - লগিন থাকা অবস্থায় `/login` → `/account`; অজানা URL → 404; কনসোলে এরর নেই
  - `oxlint` পরিষ্কার, `npm run build` সফল
  - টেস্ট অ্যাকাউন্ট (স্টাফ, রিসেলার, Studio, কাস্টমার TEST0001) টেস্টের পর মুছে ফেলা হয়েছে; শুধু সুপার এডমিন আছে
- **পরবর্তী কাজ (ফেজ ১, ধাপ ২):** Branch/Zone/Area CRUD (API + UI), কোম্পানি Settings, ইউজার ও রোল ম্যানেজমেন্ট (Studio/স্টাফ/রিসেলার ইউজার তৈরি), Audit log viewer। এরপর Google Drive ব্যাকআপ, Server Health Monitor।
- **সমস্যা/নোট:**
  - main chunk ~৭১০ KB (antd + React)। পরে manualChunks দিয়ে ছোট করা যাবে।
  - কাস্টমার OTP লগিন, পাসওয়ার্ড ভুলে গেছি ও Quick Pay ফেজ ৫ এ (SMS gateway লাগবে)।
  - VS Code পুরনো ফোল্ডারে খোলা থাকায় `apps/admin` ফোল্ডার rename আটকে গিয়েছিল; ফাইল আলাদা করে সরানো হয়েছে।

## 2026-12-19 — প্ল্যান আপডেট: চার প্যানেলের লগিন URL ও ওয়েবসাইট
- **ফেজ:** ১ (প্ল্যানিং)
- **কী করা হয়েছে (শুধু ডকুমেন্ট, কোড এখনো বদলায়নি):**
  - URL কাঠামো: `/` ওয়েবসাইট · `/login` কাস্টমার (→ `/account`) · `/studio` এডমিন · `/staff` স্টাফ · `/reseller` রিসেলার
  - প্রতিটি প্যানেলের আলাদা লগিন API (`/api/v1/{panel}/auth/...`), `panel:<name>` middleware, `roles.panel` কলাম
  - নতুন রোল: `collector`, `field_staff`
  - কাস্টমার লগিন `customers` টেবিল থেকে (guard `customer`)
  - ফেজ ১ এ যোগ: চার প্যানেলের auth, frontend রাউট পুনর্গঠন, প্রাথমিক ওয়েবসাইট হোম পেজ
  - ফেজ ২ এ রিসেলার প্যানেল, ফেজ ৫ এ কাস্টমার পোর্টাল `/account`, ফেজ ৮ এ স্টাফ অ্যাপ `/staff`
- **পরিবর্তিত ফাইল:** `plan.md`, `architecture.md` (§৪ frontend কাঠামো, §৫ লগিন প্যানেল ও URL ম্যাপ), `UI.md` (§১ অ্যাপ ও লগিন পেজের নিয়ম, §৬.১ Reseller Panel), `database_schema.md` (v0.2), `chat_history.md`
- **টেস্ট:** প্রযোজ্য নয়
- **পরবর্তী কাজ:** Core মডিউল: চার প্যানেলের Auth API, Role/Permission seed, frontend রাউট পুনর্গঠন (`apps/admin` → `apps/studio`, `/studio`), `/login` `/staff` `/reseller` লগিন পেজ, `/` এ ওয়েবসাইট হোম পেজ, তারপর demo mode বন্ধ
- **সমস্যা/নোট:** এখন Admin Panel `/smartisp/` এ আছে। পরের কাজে এটা `/smartisp/studio` এ সরবে।

## 2026-12-19 — প্রজেক্ট F:\web\htdocs\SmartISP365 এ স্থানান্তর ও /smartisp URL
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - প্রজেক্ট `F:\All Projects\Smart ISP 365` থেকে `F:\web\htdocs\SmartISP365` এ কপি (30611 ফাইল, .git সহ); পুরনো ফোল্ডার মুছে ফেলা
  - রুটে নিরাপত্তা `.htaccess`: শুধু `backend/public` খোলা, বাকি সব 403
  - Apache Alias `/smartisp` → `backend/public` (`F:\web\apache\conf\extra\httpd-smartisp.conf`; httpd.conf এর ব্যাকআপ `httpd.conf.bak-smartisp`)
  - `backend/public/.htaccess` এ `RewriteBase /smartisp/`
  - `php artisan install:api`: Sanctum + `personal_access_tokens` টেবিল; API প্রিফিক্স `api/v1`; `GET /api/v1/health`
  - `routes/web.php`: api/sanctum/up/app বাদে সব পাথ React SPA এর index.html দেয়
  - Frontend: build আউটপুট `backend/public/app`, base `/smartisp/app/`, router basename `/smartisp`, `src/config.js` (APP_PATH, API_ORIGIN)
  - `.env`: `APP_URL=http://localhost/smartisp`, `APP_DEBUG=false`
- **পরিবর্তিত ফাইল:** `.htaccess`, `.gitignore`, `backend/public/.htaccess`, `backend/bootstrap/app.php`, `backend/routes/api.php`, `backend/routes/web.php`, `backend/config/sanctum.php`, migration, `frontend/vite.config.js`, `frontend/src/config.js`, `frontend/src/api/client.js`, `frontend/src/App.jsx`, ডক
- **টেস্ট (localhost ও 192.168.0.104):**
  - `/smartisp/` → 200 (Admin Panel), `/smartisp/billing/invoices` → 200 (SPA deep link)
  - `/smartisp/api/v1/health` → 200 JSON
  - `/smartisp/.env` ও `/SmartISP365/backend/.env` → 403
  - `/smartisp` → `/smartisp/` এ redirect
  - 103.154.48.25: একই নেটওয়ার্কের ভেতর থেকে timeout (রাউটারে hairpin NAT নেই)। বাইরে থেকে (মোবাইল ডাটা দিয়ে) যাচাই করতে হবে।
- **পরবর্তী কাজ:** Core মডিউল (Auth API, Role/Permission, Branch/Zone/Area, Settings, Audit log), তারপর frontend লগিনকে আসল API তে যুক্ত করা
- **সমস্যা/নোট:**
  - এখনো `VITE_DEMO_MODE=true` (frontend/.env.local), তাই পাবলিক URL এ যেকোনো মোবাইল/পাসওয়ার্ডে লগিন হয়। এখন ভেতরে কোনো ডাটা নেই, তবে Auth API যুক্ত হওয়ার সাথে সাথে demo mode বন্ধ করতে হবে।
  - `F:\web\htdocs` এর অন্য ফোল্ডারও (dashboard, pmwmcs ইত্যাদি) পাবলিক IP থেকে খোলা যায়

## 2026-12-19 — ডেভ এনভায়রনমেন্ট (XAMPP → F:\web) ও Laravel 12 সেটআপ
- **ফেজ:** ১
- **কী করা হয়েছে:**
  - XAMPP কে `C:\xampp` থেকে `F:\web` এ স্থানান্তর:
    - Apache/MySQL service বন্ধ করে পুরনো রেজিস্ট্রেশন সরানো
    - robocopy দিয়ে কপি (8891 ফাইল, কোনো ব্যর্থতা নেই)
    - `install\install.php` দিয়ে relocate, বাকি `.bat`/`my.ini` এ থেকে যাওয়া C:\xampp path হাতে ঠিক করা
    - F:\web থেকে service আবার রেজিস্টার; Start Menu শর্টকাট আর Windows uninstall এন্ট্রি F:\web এ নির্দেশ করানো
  - Apache2.4 ও mysql service: Automatic start + ব্যর্থ হলে অটো-রিস্টার্ট (10s/30s/60s)
  - User PATH থেকে অস্তিত্বহীন `F:\Lovable\xampp\php` ও `F:\Lovable\xampp\mysql\bin` সরানো; `F:\web\php`, `F:\web\mysql\bin`, composer যোগ
  - Composer 2.11.4 ইনস্টল (installer SHA-384 signature যাচাই করে)
  - `backend/` এ Laravel 12.77 (PHP 8.2 এর কারণে 11 এর বদলে 12; 11 এর সাপোর্ট শেষ, 13 এ PHP 8.3 লাগে)
  - `.env`: MySQL `smartisp` ডাটাবেস (utf8mb4), APP_LOCALE=bn, APP_TIMEZONE=Asia/Dhaka; ডিফল্ট migration চালানো
- **পরিবর্তিত ফাইল:** `backend/*` (নতুন), `config/app.php` (timezone env থেকে), `plan.md`, `architecture.md`, `chat_history.md`
- **টেস্ট:**
  - http://localhost → 200
  - MySQL F:\web\mysql\data থেকে চলছে, আগের ডাটাবেস (polsha, smartvat365, smartvat365_test) অক্ষত
  - `php artisan migrate` সফল, `php artisan about` এ Timezone Asia/Dhaka, Locale bn
- **পরবর্তী কাজ:**
  1. Sanctum + spatie/laravel-permission ইনস্টল
  2. Core মডিউল: Auth API (login/me/logout, 2FA), Role/Permission seed, Branch/Zone/Area, Settings, Audit log
  3. Frontend কে আসল Auth API তে যুক্ত করা
- **সমস্যা/নোট:**
  - `C:\xampp` মোছা এই এনভায়রনমেন্টের সুরক্ষা নিয়মে আটকে গেছে (C:\ এর রুট ফোল্ডার)। মালিককে নিজে মুছতে হবে। ফোল্ডারটা এখন আর কোনো কাজে ব্যবহার হচ্ছে না।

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
