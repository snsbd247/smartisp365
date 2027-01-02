# Smart ISP 365 — Architecture

সর্বশেষ আপডেট: 2026-12-26

---

## ১. ডিপ্লয়মেন্ট মডেল

### মডেল A (সুপারিশকৃত): সব লোকাল সার্ভারে

```
            ইন্টারনেট (কাস্টমার, স্টাফ, পেমেন্ট গেটওয়ে)
                         │
             Cloudflare Tunnel / Public IP (SSL)
                         │
┌────────────────────────▼───────────────────────────┐
│               লোকাল সার্ভার (NOC এ)                 │
│  Website │ Admin Panel │ Customer Portal │ Tech App│
│  Laravel API │ Queue Worker │ Reverb (WebSocket)   │
│  MySQL (অ্যাপ) │ ClickHouse (লগ) │ Redis           │
│  FreeRADIUS │ rsyslog │ NetFlow Collector │ NTP    │
│  Backup Agent (rclone)                             │
└──────┬──────────────────┬──────────────────┬───────┘
   LAN │ API / RADIUS     │ SNMP / Telnet    │ Syslog / NetFlow
 ┌─────▼──────┐    ┌──────▼──────┐           │
 │  MikroTik  │    │ OLT / Switch│ ──────────┘
 └────────────┘    └─────────────┘

 ব্যাকআপ:
 ├─ প্রতি ৩ ঘণ্টায় → Google Drive (৩০ দিন)
 ├─ লোকাল কপি (৭ দিন)
 └─ BTRC লগ → RAID + External HDD/NAS (দৈনিক archive)
```

### মডেল B: অ্যাপ cPanel এ + লোকাল Log Server
- cPanel: অ্যাপ, ওয়েবসাইট, পেমেন্ট
- লোকাল: Log Server, FreeRADIUS, ডিভাইস কানেক্টর
- দুইয়ের মধ্যে HMAC-signed HTTPS API

### মোড সুইচ (`.env`)
| সেটিং | cPanel মোড | লোকাল মোড |
|---|---|---|
| `QUEUE_CONNECTION` | `database` (cron: `queue:work --stop-when-empty`) | `redis` (Supervisor/Horizon) |
| `BROADCAST_CONNECTION` | `null` (frontend polling) | `reverb` |
| `CACHE_STORE` | `database`/`file` | `redis` |
| `APP_REALTIME` | `polling` | `websocket` |
| `LOG_STORE` | `remote` (লোকাল Log Server API) | `clickhouse` |

---

### ডেভেলপমেন্ট এনভায়রনমেন্ট (মালিকের পিসি, Windows)
| টুল | অবস্থান / ভার্সন |
|---|---|
| XAMPP রুট | `F:\web` (C:\xampp থেকে স্থানান্তরিত, 2026-12-19) |
| htdocs | `F:\web\htdocs` |
| PHP | `F:\web\php\php.exe` — 8.2.12 (চালু নেই: `sockets`, `snmp`; ফেজ ৩/৬ এ php.ini তে চালু করতে হবে)। OPcache চালু: ২৫৬MB, ২০০০০ ফাইল, `validate_timestamps=1` + `revalidate_freq=2` (কোড বদলালে ২ সেকেন্ডের মধ্যে ধরে), JIT `disable` |
| PHP 8.3 (শুধু যাচাইয়ের জন্য) | `C:\Users\Administrator\tools\php83\php.exe` — 8.3.38, নিজের php.ini; Apache ও অন্য প্রজেক্ট 8.2 তেই |
| MySQL | `F:\web\mysql` — MariaDB 10.4.32, root পাসওয়ার্ড খালি, ডাটা `F:\web\mysql\data`, `innodb_buffer_pool_size=1G` (`bin\my.ini`) |
| Composer | `C:\Users\Administrator\tools\composer\composer.bat` (2.11) |
| Node.js | v26, npm 11 |
| Service | `Apache2.4`, `mysql` — Windows service, Automatic start, ব্যর্থ হলে অটো-রিস্টার্ট |
| User PATH | `F:\web\php`, `F:\web\mysql\bin`, composer ফোল্ডার |
| **প্রজেক্ট ফোল্ডার** | `F:\web\htdocs\SmartISP365` (আগে `F:\All Projects\Smart ISP 365`) |
| অ্যাক্সেস URL | http://localhost/smartisp · http://192.168.0.104/smartisp (LAN) · http://103.154.48.25/smartisp (পাবলিক) |

### Apache এ কীভাবে চলে
```
http://<host>/smartisp/...
  → Apache Alias (F:\web\apache\conf\extra\httpd-smartisp.conf, httpd.conf এ Include করা)
  → F:\web\htdocs\SmartISP365\backend\public   (.htaccess এ RewriteBase /smartisp/)
  → Laravel index.php
       /smartisp/api/v1/...   → routes/api.php (apiPrefix 'api/v1')
       /smartisp/sanctum/...  → Sanctum
       /smartisp/up           → health
       /smartisp/app/...      → React build এর স্ট্যাটিক ফাইল (backend/public/app)
       বাকি সব (/smartisp, /smartisp/billing/...) → routes/web.php → public/app/index.html (SPA)
```
- **নিরাপত্তা গার্ড:** প্রজেক্ট htdocs এর ভেতরে থাকায় রুটে `.htaccess` আছে। শুধু `backend/public` খোলা, বাকি সব (`.env`, `.git`, সোর্স কোড, ডক) 403।
- **Frontend build:** `cd frontend && npm run build` → `backend/public/app` (base `/smartisp/app/`, router basename `/smartisp`)। এই ফোল্ডার git এ রাখা হয় না।
- **`.env` এ:** `APP_URL=http://localhost/smartisp`, `APP_DEBUG=false` (পাবলিক IP থেকে খোলা যায়, তাই error page এ ভেতরের তথ্য দেখানো চলবে না। ডিবাগ করতে `storage/logs/laravel.log` দেখুন।)
- **পাবলিক IP:** পিসির LAN IP 192.168.0.104। রাউটারে পোর্ট 80 → 192.168.0.104 ফরওয়ার্ড থাকতে হবে। Windows Firewall এ পোর্ট 80 খোলা ("Polsha - Apache HTTP (TCP 80)" রুল)।

- ডেভ মোডে চালাতে (hot reload): `cd backend && php artisan serve` → :8000, আর `cd frontend && npm run dev` → http://localhost:5173 (`/api` প্রক্সি :8000 এ)
- **গতির সেটিং (2026-12-22):** OPcache ও MySQL এর মেমোরি বাড়ানোয় লগিন-চেকের মতো API ০.১৮ → ০.০১৬ সেকেন্ড। আগের কনফিগ: `F:\web\php\php.ini.bak-20261222`, `F:\web\mysql\bin\my.ini.bak-20261222`। php.ini বদলালে Apache, my.ini বদলালে MySQL সার্ভিস রিস্টার্ট লাগে। PHP 8.2 এর Windows সংস্করণে JIT চালু অথচ `jit_buffer_size=0` থাকলে প্রতিটা নতুন ফাইল ক্যাশ হওয়ার সময় `error.log` এ `VirtualProtect() failed [87]` লেখে, তাই JIT বন্ধ। Ubuntu সেটআপ স্ক্রিপ্টেও এই দুটো সেটিং রাখতে হবে।
- **একই MySQL এ অন্য প্রজেক্ট:** এই পিসির MySQL এ অন্য প্রজেক্টের টেস্ট (বারবার টেবিল বানানো/মোছা) চললে এই সাইটের query মাঝে মাঝে ১০০–৩০০ms আটকে যায়।
- **সতর্কতা:** ডেভে MariaDB 10.4, প্রোডাকশনে MySQL 8। MySQL 8-only ফিচার (যেমন functional index, `CHECK` এর কিছু আচরণ) এড়িয়ে চলতে হবে, অথবা দুটোতেই টেস্ট করতে হবে।

### লাইভ সার্ভার (cPanel, smartispapp.com)
- cPanel + CloudLinux, PHP 8.2, MariaDB 10.11। সার্ভারে composer, node, rsync, rclone নেই, তাই প্যাকেজ লোকালে তৈরি হয়ে SSH এ যায়
- কোড ওয়েব ফোল্ডারের বাইরে:

```
~/smartisp/releases/<সময়>/backend   # প্রতিটি সংস্করণ (শেষ ৩টা থাকে)
~/smartisp/current                   # চালু সংস্করণের symlink
~/smartisp/shared/{.env,storage}     # সব সংস্করণে একই, শুধু মালিকের পড়ার অনুমতি
~/public_html                        # index.php, .htaccess, app/ (frontend), favicon
```

- নতুন সংস্করণ বসানো (Git Bash, আগে commit করতে হবে): `DEPLOY_HOST=user@server bash deploy/cpanel/deploy.sh`। এতে migration ও RoleSeeder চলে, cache তৈরি হয়; `.env` ও ডাটা বদলায় না
- frontend এখানে ডোমেইনের গোড়া থেকে চলে (`APP_BASE_PATH=/`); লোকাল build আগের মতো `/smartisp`
- cron প্রতি মিনিটে `schedule:run` চালায়; কিউ এর কাজও শিডিউলার থেকে চলে
- `public_html/.htaccess` এ cPanel এর নিজের PHP ব্লক রেখে দেওয়া হয়; `.env`, `.git` এর মতো ফাইল দেখা যায় না (অ্যাপের 404 পাতা আসে)
- **PHP 8.3 এ যাওয়ার আগে OPcache দেখে নিতে হবে:** 2026-12-28 এ মাপা, `ea-php83` এ OPcache নেই; তাতে প্রতি অনুরোধে সার্ভারের সময় প্রায় ৩৫ থেকে ২৩০ মিলিসেকেন্ড হয় (FPM এ একসাথে ৫টা প্রসেস)। কোড 8.3 এ চলে, আর কোনো extension বাধা নয়
- সীমা: rclone না থাকায় Google Drive ব্যাকআপ এখানে এখনো চলে না; MikroTik/OLT এ এই সার্ভারের IP থেকে ঢোকার পথ লাগবে; BTRC লগ সার্ভার এখানে চলবে না

## ২. লোকাল সার্ভার হার্ডওয়্যার

| অংশ | সর্বনিম্ন | সুপারিশকৃত |
|---|---|---|
| CPU | Core i5 12th Gen / Ryzen 5 | Core i7 / Ryzen 7 / Xeon |
| RAM | 32 GB | 64 GB |
| OS + App + MySQL | 512 GB NVMe | 1 TB NVMe |
| লগ স্টোরেজ | 2× 4 TB HDD (RAID 1) | 2× 8 TB (RAID 1) |
| Archive | External HDD | NAS |
| বিদ্যুৎ | Online UPS ২ ঘণ্টা | UPS + জেনারেটর |
| OS | Ubuntu Server 24.04 LTS | একই |

---

## ৩. টেকনোলজি স্ট্যাক

| স্তর | টেকনোলজি |
|---|---|
| Frontend | React 19, Vite 8, React Router 7, TanStack Query, Ant Design 6, Recharts, React Flow, i18next (বাংলা/English), oxlint |
| Map | Google Maps JS API (বিকল্প: Leaflet + OSM) |
| Backend | Laravel 12 (PHP 8.2+), Sanctum, spatie/laravel-permission, Reverb, Horizon, laravel-excel, dompdf |
| Database | MySQL 8, ClickHouse, Redis |
| MikroTik | RouterOS API — নিজেদের ছোট client (`Network/Services/RouterOs/ApiClient`, plain ও SSL, v6/v7) |
| RADIUS (ঐচ্ছিক) | FreeRADIUS 3, অ্যাপের ডাটাবেসেই `rad*` ও `nas` টেবিল; সীমিত MySQL ইউজার |
| OLT/Switch | SNMP v1/v2c/v3 — নিজেদের ছোট client (`Olt/Services/Snmp/UdpSnmpClient`, PHP এক্সটেনশন লাগে না); SNMP Trap শোনে `devices:traps`; পরে Telnet/SSH (`phpseclib`) |
| লগ | নিজেদের কালেক্টর `logs:listen` (syslog, NetFlow v9/IPFIX), chrony (NTP) |
| Payment | bKash, Nagad, SSLCommerz/aamarPay |
| Notify | BD SMS Gateway, Email (SMTP), Telegram Bot |
| Backup | mysqldump, gzip, AES-256 (openssl), rclone → Google Drive (OAuth) |
| Access | Nginx, Cloudflare Tunnel (cloudflared), Let's Encrypt |
| Process | Supervisor |

---

## ৪. রিপোজিটরি কাঠামো

```
smartisp365/
├── plan.md                  # মাস্টার প্ল্যান ও স্ট্যাটাস
├── architecture.md          # এই ফাইল
├── database_schema.md       # ডাটাবেস ডিজাইন
├── UI.md                    # UI/UX ডিজাইন সিস্টেম ও পেজ লিস্ট
├── development_history.md   # কাজের লগ
├── chat_history.md          # আলোচনা ও সিদ্ধান্তের সারাংশ
├── CLAUDE.md                # কাজের নিয়ম (AI সহকারীর জন্য)
├── backend/                 # Laravel 12 API
├── frontend/                # React (Admin, Portal, Tech App, Hotspot, Website)
├── mobile/                  # কাস্টমারের Android অ্যাপ (Expo, React Native) ✔
└── deploy/
    ├── ubuntu/              # নিজের সার্ভার: setup.sh (একবার), radius.sh (ঐচ্ছিক), deploy.sh, remote.sh ✔ (আসল Ubuntu তে এখনো চালানো হয়নি)
    ├── windows/             # install-scheduler.ps1 (প্রতি মিনিটে schedule:run), install-log-collector.ps1 (BTRC লগ) ✔
    ├── backup/              # ব্যাকআপ চালু করা ও উদ্ধারের নির্দেশনা ✔
    └── cpanel/              # cPanel deploy গাইড
```

### Backend (Laravel) মডিউল কাঠামো
```
backend/app/Modules/
├── Core/          # Auth (2FA সহ), User, Role, Branch, Zone, Area, Setting, AuditLog, Console, Support/Xlsx; অনুমোদন ব্যবস্থা (`ApprovalService`) ✔; লগিন ইতিহাস (`LoginRecorder`), অনলাইন ইউজার ও জোর করে লগআউট (`SecurityController`), জোন/এলাকা সীমা (`UserScope`) ✔
├── Monitoring/    # সার্ভার হেলথ: Probe (মাপ নেয়), HealthMonitor (বিচার করে), DatabaseWatch, ServerMetric; NOC (`NocController`, `noc:sample`) ✔
├── Backup/        # Models, Services (BackupService, RestoreService), Support (Cipher, Database, Drive, BackupKey), Jobs, Console
├── Customer/      # Customer, KYC, CustomerService, Reseller
├── Package/
├── Billing/       # Invoice, Payment, Ledger, ড্যাশবোর্ড, মওকুফ, স্টেটমেন্ট, স্টাফের কালেকশন API, Support/PaymentRules ✔
├── Report/        # রিপোর্ট: Services/ReportService (৯টা রিপোর্ট, টিকেটসহ), ReportController (JSON ও Excel) ✔
├── Payment/       # অনলাইন পেমেন্ট ✔ (ধাপ ৫): Services/Gateways (bKash, Nagad, SSLCommerz, Test), GatewaySettings, OnlinePaymentService, MfsInbox (পার্সোনাল bKash/Nagad ইনবক্স); Console/VerifyOnlinePayments
├── Network/       # MikroTik ✔ (ধাপ ৮): Services/RouterOs (ApiClient, RouterConnector), MikrotikDriver, RouterSync (রাউটারে লেখার একমাত্র পথ), RouterPoller, RouterAudit, VoucherService, RouterScripts, RouterSetup / RouterPull / HotspotPages (ধাপ ১৬), LiveSpeed (এক কানেকশনে এখন কত গতি চলছে — PPPoE হলে `/interface/monitor-traffic`, নাহলে simple queue এর rate); Jobs (`network` কিউ); পরে Radius
├── Olt/           # OLT, ONU ও switch ✔ (ধাপ ৯): Support/OnuProfiles (ব্র্যান্ড অনুযায়ী SNMP ঘর), Services/Snmp, DevicePoller, OnuPoller, OnuReader, OnuLinker, MacTable; Jobs (`network` কিউ)
├── Btrc/          # BTRC লগ ✔ (ধাপ ১০): Services (Collector, FlowParser, SyslogParser, SessionCorrelator, LookupService, ArchiveService, SourceService, NatScript, LogMonitor), Services/Store (Database, ClickHouse), EnsureLogAccess (`btrc` middleware), Console (`logs:*`)
├── Demo/          # ডেমো তথ্য ✔: Services (DemoSeeder, DemoWorld, DemoCleaner, Parts/*), Support (Demo, DemoDevices), Console (demo:seed, demo:clear)
├── Field/         # মাঠের কাজ ✔ (ধাপ ১১): Services/RequestService (আবেদন), WorkOrderService (কাজের একমাত্র পথ), OutageService, FieldView, FieldSettings; Studio, স্টাফ ও ওয়েবসাইটের কন্ট্রোলার
├── Gis/           # ম্যাপ ও ফাইবার ✔ (ধাপ ১২): Services/FiberService (ক্যাবল, কোর, জোড়ার একমাত্র পথ), FiberGraph (রাস্তা ও কারা আক্রান্ত), GisView, Support/GisSettings
├── Support/       # টিকেট ✔ (Models, Services/TicketService·TicketSettings·TicketView, Studio/স্টাফ/রিসেলার কন্ট্রোলার, Console/CheckTickets)
├── Inventory/     # ইনভেন্টরি ✔ (ধাপ ৬): Services/StockService (স্টকের একমাত্র পথ), PurchaseService, SaleService, DeviceService, WarehouseScope; Studio ও স্টাফ কন্ট্রোলার, রিপোর্ট
├── Accounts/      # অ্যাকাউন্টস ✔ (ধাপ ৭): Services/Journal (জার্নালের একমাত্র পথ), AutoPoster (বিল, পেমেন্ট, স্টক ইত্যাদির অটো জার্নাল), MoneyRouter (মাধ্যম → হিসাব), VoucherService, Wallets, DedicatedBilling, AccountReports
├── Hrm/           # কর্মচারী, হাজিরা, ছুটি, বেতন ✔ (ধাপ ১৩): Services/AttendanceService, LeaveService, PayrollService
├── Cms/           # ওয়েবসাইট ✔ (ধাপ ১৪): Support/SiteSettings, SiteContent (সাইটের অংশ ও ঘরের তালিকা), Markdown (নিরাপদ HTML); Services/Seo (title, meta, JSON-LD, sitemap, robots)
├── Integration/   # বাইরের সফটওয়্যারের API ✔ (ধাপ ১৪): ApiClient (টোকেন), AuthenticateApiClient (`api.client`), ExtController, ApiCatalog (ডকস)
├── Portal/        # কাস্টমার পোর্টালের API (হোম, বিল, অভিযোগ, প্যাকেজ বদল ও লাইন সরানোর অনুরোধ, WiFi কোড), নোটিশ ও মুভি/FTP সার্ভার ✔ (ধাপ ৪)
└── Notification/  # Alert, AlertCenter, Telegram (পাঠানো + TelegramBot: কমান্ডের উত্তর) ও দৈনিক সারাংশ; SMS (গেটওয়ে, টেমপ্লেট, কিউ, বাল্ক, লগ), OTP, অটো SMS (CustomerNotifier), বেল (Notify) ✔ (ধাপ ৪); OfficeMail (SMTP) ✔ (ধাপ ১৪); মোবাইল অ্যাপের push (CustomerAppDevice, PushNotifier, Jobs/SendPush, CustomerDeviceController) ✔ (2027-01-02)
```
প্রতি মডিউলে: `Models/`, `Http/Controllers/`, `Http/Requests/`, `Http/Resources/`, `Services/`, `Jobs/`, `Events/`, `Policies/`, `routes.php`, `Database/Migrations/`।

### Frontend (React) কাঠামো
```
frontend/src/
├── main.jsx · App.jsx   # providers (antd, React Query, AuthProvider) + টপ-লেভেল রাউট; প্রতি অ্যাপ আলাদা lazy chunk
├── theme.js             # ডিজাইন টোকেন (UI.md §২)
├── config.js            # APP_PATH, API_ORIGIN, ROUTER_BASENAME
├── auth/
│   ├── panels.js        # চার প্যানেলের api prefix, লগিন পাথ, হোম পাথ
│   ├── AuthContext.jsx  # AuthProvider (সব প্যানেলের সেশন), PanelProvider, useAuth()
│   └── RequireAuth.jsx  # লগিন না থাকলে নিজের প্যানেলের লগিন পেজে
├── apps/
│   ├── studio/     # এডমিন প্যানেল → /studio (StudioApp, menu.jsx, layout/, pages/ — Login, Dashboard, Profile; TwoFactorGate)
│   ├── portal/     # কাস্টমার পোর্টাল → লগিন /login (PortalLogin), পোর্টাল /account (PortalApp)
│   ├── staff/      # স্টাফ অ্যাপ → /staff (StaffApp; pages/ Tasks (আজকের কাজ), TicketView, Search, CustomerView, Collection, MyStock (আমার মাল); components/RowList)
│   ├── reseller/   # রিসেলার প্যানেল → /reseller (ResellerApp)
│   ├── hotspot/    # Hotspot লগিন/ভাউচার কেনা (ফেজ ৩/৫)
│   └── website/    # পাবলিক ওয়েবসাইট → / (WebsiteApp, SitePages; লেখা আসে CMS থেকে)
├── components/     # PanelLayout (Studio ও রিসেলারের সাইডবার ও হেডার) + panel.css (প্যানেলের রঙ ও সাধারণ class), Tiles, Section, table/ (FilterCard, ListTable…),
│                   # LoginPage (চার প্যানেলের একই লগিন পেজ, 2FA ধাপ সহ), MobileShell, ChangePasswordForm,
│                   # ProfileCard, ComingSoon, LanguageSwitch, FullPageSpin, PrintModal (সবসময় লাইট থিম),
│                   # ThemeModeProvider + ThemeToggle (লাইট/ডার্ক; `hooks/useThemeMode`),
│                   # CustomerSearchSelect, tickets/ (টিকেটের শেয়ার্ড অংশ, তিন প্যানেলে একই; `utils/compressImage` আপলোডের আগে ছবি ছোট করে)
├── api/client.js   # axios: /api/v1, withCredentials + XSRF, 419 এ CSRF নিয়ে একবার retry, 401 এ auth-expired ইভেন্ট, 403 `two_factor_setup_required` এ auth-refresh ইভেন্ট
└── i18n/           # bn.js, en.js
```
- **প্যানেলভিত্তিক auth:** প্রতিটি অ্যাপ `<PanelProvider panel="...">` দিয়ে মোড়ানো। `useAuth()` সেই প্যানেলের `/{panel}/auth/me` একবার চেক করে, আর `login`, `verifyTwoFactor`, `logout`, `changePassword` দেয়। একটা প্যানেলে লগিন থাকলে অন্য প্যানেলে আলাদা লগিন লাগে।
- **সেশন শেষ (401):** `api/client.js` একটা ইভেন্ট পাঠায়, AuthContext বর্তমান URL দেখে সেই প্যানেলের ইউজার মুছে দেয়, তখন `RequireAuth` লগিন পেজে নিয়ে যায়। লগিনের পর আগের পেজে ফেরত আসে।
- **2FA বাকি (403):** Studio API `code: two_factor_setup_required` দিলে `api/client.js` `smartisp:auth-refresh` ইভেন্ট পাঠায়, AuthContext `me` আবার আনে, আর `apps/studio/TwoFactorGate.jsx` পুরো পেজে 2FA সেটআপ দেখায়। নিয়ম §১১ এ।
- **নতুন Studio মেনু/পেজ:** `apps/studio/menu.jsx` এ `/studio/...` key দিয়ে এন্ট্রি দিলে রাউট অটো তৈরি হয় (এখনো না বানানো পেজে "পরবর্তী ফেজে তৈরি হবে" দেখায়)। আসল পেজ বানালে `StudioApp.jsx` এর `PAGES` ম্যাপে key → lazy component যোগ করুন। `perm` দিলে অনুমতি ছাড়া মেনু লুকানো থাকে আর সরাসরি URL এ 403 দেখায়।
- **শেয়ার্ড কম্পোনেন্ট:** `DataTable` (সার্ভার পেজিনেশন + ফিল্টার), `FormDrawer` (ফর্ম + সার্ভারের 422 এরর), `PageHeader`, `StatusTag`, `DateText`; `hooks/useCompany` (কোম্পানির নাম/লোগো); `useAuth().can('users.manage')` — array দিলে যেকোনো একটা থাকলেই (`can(['users.view','audit.view'])`)।
- **লাইট/ডার্ক মোড (ধাপ ২):** `StudioApp` ও `ResellerApp` এর `<Routes>` `ThemeModeProvider` দিয়ে মোড়ানো — ভেতরে আলাদা `ConfigProvider` (`theme.js` এর `antdTheme`/`darkTheme` এর উপর `panelTheme`) ও `<AntApp>`, যাতে message/modal ও ডার্ক হয়। পছন্দ ব্রাউজারের localStorage এ (`smartisp.theme`), `<html data-theme>` এ বসে (`index.css` এ ডার্কের নিয়ম)। `PrintModal` সবসময় `lightTheme`। নতুন কোডে রঙ হাতে না লিখে antd token (`theme.useToken()`) ব্যবহার করুন।
- **ডেমো মোড আর নেই** — সব লগিন আসল backend দিয়ে। ডেমো তথ্য আসল ডাটাবেসেই বসে (§৭ থ)।
- **বিল্ড:** `cd frontend && npm run build` → `backend/public/app` (Apache থেকে `/smartisp/...` এ দেখা যায়)।
- **ডেভ সার্ভার:** `cd frontend && npm run dev` → http://localhost:5173 (`/api` ও `/sanctum` প্রক্সি → `127.0.0.1:8000`, তাই `php artisan serve` চালু রাখতে হবে)।
- Windows এ `.env` ফাইল PowerShell দিয়ে লিখলে BOM যোগ হয়, তখন Vite ভেরিয়েবল পড়ে না। BOM ছাড়া UTF-8 এ লিখতে হবে।

### কাস্টমারের মোবাইল অ্যাপ (`mobile/`) ✔ (2027-01-02)
কাস্টমারের জন্য **নেটিভ Android অ্যাপ** — Expo SDK 58, React Native 0.88, `expo-router`, পুরোটাই **JavaScript** (TypeScript নয়)। অনলাইনে তথ্য বদলালে অ্যাপেও সাথে সাথে বদলায়, কারণ অ্যাপ নিজের কোনো ডাটা রাখে না — পোর্টালের `/api/v1/customer/*` API থেকেই সব পড়ে। **অ্যাপের জন্য আলাদা কোনো API বানাতে হয়নি**, শুধু টোকেন লগিন, লাইভ স্পিড ও push ডিভাইসের এন্ডপয়েন্ট যোগ হয়েছে।

```
mobile/
├── app.json              # Expo config: android package com.smartisp365.app, scheme smartisp,
│                         # extra.apiUrl (লাইভ) ও extra.devApiUrl (ডেভ) — API এর ঠিকানা কোডে হার্ডকোড নয়
├── app/                  # expo-router এর ফাইলভিত্তিক রাউট
│   ├── _layout.jsx       # AuthProvider + <Stack.Protected> গার্ড (লগিন না থাকলে login, থাকলে (tabs))
│   ├── login.jsx         # কাস্টমার আইডি/মোবাইল + পাসওয়ার্ড, অথবা SMS কোড দিয়ে লগিন
│   ├── (tabs)/
│   │   ├── _layout.jsx   # নিচের ৫ ট্যাব
│   │   ├── index.jsx     # হোম
│   │   ├── bills.jsx     # বিল ও পেমেন্ট
│   │   ├── usage.jsx     # ব্যবহার
│   │   ├── support.jsx   # সাপোর্ট (টিকেট)
│   │   └── profile.jsx   # প্রোফাইল
│   ├── ticket/[id].jsx   # টিকেটের বিস্তারিত
│   └── service/[id].jsx  # সংযোগের বিস্তারিত: কানেকশন, ONU এর সিগন্যাল, লগিন হিস্ট্রি
└── src/
    ├── api/config.js     # app.json এর extra থেকে বেস URL (dev হলে devApiUrl)
    ├── api/token.js      # টোকেন expo-secure-store এ (পড়া/লেখা/মোছা)
    ├── api/client.js     # get/post/del; Authorization: Bearer, X-Lang হেডার, 401 হলে লগআউট
    ├── api/auth.js       # login / otp / otpLogin / me / logout
    ├── state/AuthContext.jsx  # লগিন অবস্থা, কাস্টমার, ভাষা, লগআউট
    ├── hooks/useApi.js   # যেকোনো এন্ডপয়েন্ট আনা (loading / error / refresh / interval)
    ├── hooks/useLive.js  # প্রতি ৩ সেকেন্ডে লাইভ স্পিড + শেষ ২০টা মান (অ্যাপ পেছনে গেলে বন্ধ)
    ├── components/SpeedGraph.jsx  # লাইভ গ্রাফ — বাড়তি লাইব্রেরি ছাড়া, শুধু View দিয়ে
    ├── i18n/             # index.js, bn.js, en.js — বাংলা ডিফল্ট
    ├── theme.js          # লাইট ও ডার্ক থিম (ফোনের সেটিং অনুযায়ী)
    ├── format.js         # বাংলা অঙ্ক, টাকা, তারিখ, Mbps, বাইট
    ├── push.js           # Expo push টোকেন নেওয়া ও সার্ভারে পাঠানো
    └── components/       # Screen, Card, Button, Field, Loading, Empty, ErrorView, Row, Badge
```

- **স্ক্রিন:** হোম (প্রোফাইল, প্যাকেজ, মেয়াদ, বকেয়া, নোটিশ, **প্রতি ৫ সেকেন্ডে লাইভ স্পিড**) · বিল (ইনভয়েস ও পেমেন্টের তালিকা, অনলাইন পেমেন্ট → `POST customer/pay` এর `url` ফোনের ব্রাউজারে খোলে) · ব্যবহার (৩০ দিনের দৈনিক ডাটা + লাইভ স্পিড) · সাপোর্ট (টিকেটের তালিকা ও নতুন টিকেট; বিস্তারিত স্ক্রিনে timeline, উত্তর, আবার খোলা ও রেটিং) · প্রোফাইল (তথ্য, ভাষা বদল, নোটিফিকেশন চালু, লগআউট)
- **কীভাবে চালাবেন:** `cd mobile && npm install`, তারপর `npx expo start` (ফোনে Expo Go দিয়ে QR, বা `a` চেপে এমুলেটর)। এমুলেটর থেকে এই পিসির Apache এর ঠিকানা `http://10.0.2.2/smartisp/api/v1` — সেটাই `extra.devApiUrl`।

#### APK কীভাবে বানাবেন (Windows, লোকাল বিল্ড)
লাগে **JDK 17** (`C:\Program Files\Microsoft\jdk-17.*`) আর **Android SDK** (`cmdline-tools`, `platform-tools`, `platforms;android-36`, `build-tools;36.0.0`) — NDK Gradle নিজেই নামিয়ে নেয়। `JAVA_HOME`, `ANDROID_HOME`, `ANDROID_SDK_ROOT` সেট থাকতে হবে।

১. `npx expo prebuild --platform android --no-install` — `android/` তৈরি হয়।
২. **প্রজেক্টটা ছোট পথে কপি করুন** (যেমন `C:\mb`): Windows এর ২৬০ অক্ষরের পথসীমার জন্য `F:\web\htdocs\...` থেকে নেটিভ অংশ বিল্ড হয় না। Junction (`mklink /J`) চলবে না — Expo CLI দুই ড্রাইভ মেলাতে পারে না, আসল কপি লাগে। কপির সাথে পুরোনো `android/.gradle`, `build`, `.cxx` গেলে সেগুলো মুছে ফেলুন, না হলে পুরোনো পথ ধরে বিল্ড হয়।
৩. `android/gradle.properties` এ `reactNativeArchitectures=armeabi-v7a,arm64-v8a` (৪টা ABI দরকার নেই)।
৪. `./gradlew assembleRelease` — প্রথমবার `:app:buildCMakeRelWithDebInfo` এ `react-native-gesture-handler` এর codegen অবজেক্ট ফাইলের পথ ২৬০ অক্ষর ছাড়ায় (শুধু relative অংশই ২৫৪)। ninja লম্বা পথ চেনে না, Windows এর `LongPathsEnabled` বা `CMAKE_OBJECT_PATH_MAX` দিয়েও হয় না। সমাধান: `.cxx\RelWithDebInfo\<hash>\<abi>` ফোল্ডারে `mklink /J C:\x1 ...` করে **সেই ছোট ফোল্ডার থেকে ninja চালান**, তারপর নেটিভ টাস্ক বাদ দিয়ে প্যাকেজ করুন:
   ```
   ./gradlew assembleRelease -x ":app:buildCMakeRelWithDebInfo[arm64-v8a]" -x ":app:buildCMakeRelWithDebInfo[armeabi-v7a]"
   ```
   APK: `android/app/build/outputs/apk/release/app-release.apk` (দুই ABI ~৪৫ MB, তিন ABI ~৬৮ MB)।

- **worklets ম্যাক্রো:** `plugins/with-worklets-stable-api.js` (app.json এর `plugins` এ আছে) root `build.gradle` এ `WORKLETS_STABLE_API_TARGET` যোগ করে — expo-modules-core 58.2.4 নিজে এটা দেয় না, অথচ react-native-worklets 0.15 দাবি করে। Groovy → CMake → ninja → cmd প্রতিটি ধাপ একটা ব্যাকস্ল্যাশ খায়, তাই ছয়টা ব্যাকস্ল্যাশ দিতে হয়, নইলে C++ ম্যাক্রোটাকে ভগ্নাংশ সংখ্যা ধরে।
#### Play Store এর জন্য (AAB ও সাইনিং)
Play Store APK নেয় না — **AAB** (`./gradlew bundleRelease` → `app/build/outputs/bundle/release/app-release.aab`) লাগে। ABI: `armeabi-v7a,arm64-v8a,x86_64` (শেষটা Chromebook ও এমুলেটরের জন্য)।

- **সাইনিং:** `plugins/with-release-signing.js` (app.json এর `plugins` এ আছে) release বিল্ডে আসল keystore বসায়। keystore ও পাসওয়ার্ড **repo তে নেই** — বাইরের একটা ফাইলে:
  `<user home>/SmartISP365-release-key/keystore.properties` (`SMARTISP_KEYSTORE_PROPERTIES` env দিয়ে পথ বদলানো যায়), যেখানে `SMARTISP_STORE_FILE`, `SMARTISP_KEY_ALIAS`, `SMARTISP_STORE_PASSWORD`, `SMARTISP_KEY_PASSWORD` থাকে। ফাইলটা না থাকলে বিল্ড ভাঙে না, আগের মতো debug keystore দিয়ে সাইন হয় (শুধু sideload এর জন্য)।
  ⚠️ **keystore হারালে Play Store এ ওই অ্যাপের আর কোনো আপডেট দেওয়া যায় না** — ফোল্ডারটার ব্যাকআপ রাখতে হবে।
- যাচাই: `jarsigner -verify -certs app-release.aab` → `CN=Smart ISP 365` দেখাবে (debug হলে `CN=Android Debug` দেখাত)।
- প্রতিবার Play Store এ নতুন আপলোডে `app.json` এর `version` ও `android.versionCode` বাড়াতে হবে।
- **গোপনীয়তা নীতি:** `mobile/PRIVACY.md` — Play Console এ URL দিতে হয়, তাই ওয়েবসাইটের পেজ হিসেবে (Studio → ওয়েবসাইট → পেজ, slug `privacy` → `https://smartispapp.com/page/privacy`) বসাতে হবে।
- **লাইভ API:** `extra.apiUrl` = `https://smartispapp.com/api/v1`। অন্য সার্ভারে দিতে হলে শুধু `app.json` বদলালেই হয়।
- **স্টোর লিস্টিং এর ছবি:** আইকন 512×512 ও ফিচার গ্রাফিক 1024×500 — `Downloads` এ আছে, repo তে রাখা হয়নি (বিল্ডে লাগে না)।

#### অ্যাপের আইকন
মালিকের আলাদা লোগো ফাইল নেই, তাই ওয়েবসাইটের ব্র্যান্ড রঙেই আঁকা — গাঢ় নীল `#071C35` পটভূমি, সবুজ `#20C875` সিগন্যাল মার্ক (তিনটি চাপ + বিন্দু)।

- ছবিগুলো `mobile/assets/`: `icon.png` (1024, পুরো বর্গ), `android-icon-background.png` (সাদামাটা নেভি), `android-icon-foreground.png` ও `android-icon-monochrome.png` (মার্ক, ক্যানভাসের ৫০% — Android এর ৬৬% safe zone এর ভেতরে), `splash-icon.png`, `favicon.png`। `app.json` এর `android.adaptiveIcon.backgroundColor` = `#071C35`।
- ছবি বদলালে সাধারণ নিয়ম `npx expo prebuild` — কিন্তু সেটা `android/` নতুন করে বানায় বলে `.cxx` ক্যাশ হারায় (তখন পুরো নেটিভ বিল্ড আবার, সাথে উপরের MAX_PATH ঝামেলা)। তাই বিল্ড কপিতে সরাসরি `android/app/src/main/res/mipmap-*/ic_launcher*.webp` (launcher 48dp, adaptive 108dp — mdpi ১×, hdpi ১.৫×, xhdpi ২×, xxhdpi ৩×, xxxhdpi ৪×) আর `drawable-*/splashscreen_logo.png` (288dp) লিখে দিলেই চলে; `values/colors.xml` এর `iconBackground` ও মেলাতে হবে।
- যাচাই: `aapt dump badging app-release.apk` → `application: label='Smart ISP 365' icon='res/…xml'`; APK খুলে ৪৩২px এর তিনটা webp দেখলে adaptive এর তিন স্তরই ঢুকেছে বোঝা যায়।

---

## ৫. API কনভেনশন

- Base: `/api/v1/...`
- Auth: সব প্যানেল একই ডোমেইনে, তাই Sanctum SPA cookie (মোবাইল অ্যাপ হলে Sanctum token)

### লগিন প্যানেল ও URL ম্যাপ
| প্যানেল | Frontend URL | লগিন API | কারা ঢুকতে পারবে | Model / Guard |
|---|---|---|---|---|
| Customer | `/login` → `/account/*` | `POST /api/v1/customer/auth/login` | কাস্টমার (active/suspended; left নয়) | `customers` · guard `customer` |
| Studio (এডমিন) | `/studio` → `/studio/*` | `POST /api/v1/studio/auth/login` | panel = `studio` রোল | `users` · guard `web` |
| Staff | `/staff` → `/staff/*` | `POST /api/v1/staff/auth/login` | panel = `staff` রোল | `users` · guard `web` |
| Reseller | `/reseller` → `/reseller/*` | `POST /api/v1/reseller/auth/login` | panel = `reseller` রোল + `resellers.status = active` | `users` · guard `web` |
| Website | `/` (ডোমেইন ব্রাউজ করলে প্রথমে এটাই আসবে) | — | সবাই | — |

- প্রতিটি প্যানেলের নিজস্ব `me` ও `logout`: `GET /api/v1/{panel}/auth/me`, `POST /api/v1/{panel}/auth/logout`
- প্যানেলের ডাটা API: `/api/v1/studio/...`, `/api/v1/staff/...`, `/api/v1/reseller/...`, `/api/v1/customer/...`। প্রতিটি গ্রুপে middleware `panel:<name>` থাকবে, যা লগিন করা ইউজারের রোলের `panel` মিলিয়ে দেখবে। অন্য প্যানেলের ইউজার এলে 403।
- রোল → প্যানেল ম্যাপ: `roles.panel` কলাম (database_schema.md §১)
- একজন ইউজার একসাথে একটাই প্যানেলের রোল পাবে, যাতে অ্যাক্সেস পরিষ্কার থাকে।
- লগিন rate limit: প্রতি IP + ইউজারনেমে ১ মিনিটে ৫ বার। কাস্টমার OTP: একই নম্বরে ১ মিনিটে ১টা, দিনে সর্বোচ্চ ১০টা; কোড ৫ মিনিট চলে, ৫ বার ভুল হলে বাতিল (ধাপ ৪)।
- লগিন, লগআউট আর ব্যর্থ লগিন সব audit log এ যাবে।
- Studio তে 2FA চালু থাকলে লগিন দুই ধাপে: `login` → `{two_factor_required: true}` → `POST /api/v1/studio/auth/two-factor {code}` (৫ মিনিটের মধ্যে)। 2FA চালু/বন্ধ: `POST studio/auth/two-factor/setup`, `POST .../confirm`, `DELETE studio/auth/two-factor` (পাসওয়ার্ড লাগে)।
- পাসওয়ার্ড পরিবর্তন: `PUT /api/v1/{panel}/auth/password` (`current_password`, `password`, `password_confirmation`)। স্টাফ প্যানেলে কমপক্ষে ৮ অক্ষর (অক্ষর + সংখ্যা), কাস্টমারে কমপক্ষে ৬।
- API এর `Throwable` এরর হ্যান্ডলার `HttpResponseException` (যেমন rate limit এর 429) কে নিজের response সহ ছেড়ে দেয়; না হলে সেটা 500 হয়ে যেত।
- ডেভে সব URL `/smartisp` এর নিচে (যেমন `/smartisp/studio`)। ডোমেইনে অ্যাপ রুটে চলবে: `frontend/vite.config.js` এর `APP_PATH` আর Apache Alias বদলাতে হবে।
- রেসপন্স ফরম্যাট:
  ```json
  { "success": true, "data": {...}, "meta": {"page":1,"per_page":25,"total":7000}, "message": "" }
  ```
- এরর: `{ "success": false, "message": "...", "errors": { "field": ["..."] } }`, HTTP code সঠিক রাখা
- পেজিনেশন: `?page=&per_page=`, ফিল্টার: `?filter[status]=active`, সর্ট: `?sort=-created_at`
- সব লেখার কাজ Audit log এ যাবে
- Branch scoping: ইউজারের branch অনুযায়ী ডাটা অটো ফিল্টার (Global Scope)। Core এর branch/zone/area, users ও audit log এ ফিল্টার কন্ট্রোলারেই করা (`User::seesBranch()`), কারণ `users` এ Global Scope দিলে লগিন নিজেই আটকে যেত। ফেজ ২ থেকে customers ইত্যাদিতে `Core/Support/BranchScope`: ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চ, রিসেলার শুধু নিজের `reseller_id` এর কাস্টমার, বিল ও পেমেন্ট দেখে। অন্যের রেকর্ড চাইলে 404।

### অনুমতি (Permission)
- তালিকা এক জায়গায়: `backend/app/Modules/Core/Support/Permissions.php` (`customers`, `kyc`, `packages`, `billing`, `resellers`, `settings`, `branches`, `users`, `audit`, `backup`, `health` × `view`/`manage`; বিলিংয়ে আলাদা `billing.collect` = শুধু টাকা জমা, `billing.approve` = সীমার বেশি মওকুফ অনুমোদন, ডিফল্ট শুধু এডমিন; এছাড়া `reports.view` (ধাপ ২), `tickets` × `view`/`manage` (ধাপ ৩), `sms.view`, `sms.send`, `portal.manage` (ধাপ ৪), `inventory` × `view`/`manage` (ধাপ ৬), `accounts` × `view`/`manage`/`approve` (ধাপ ৭), `btrc` × `view`/`search`/`manage` (ধাপ ১০))। রাউটে `can:<permission>` middleware। `manage`, `collect` বা `approve` দিলে `view` অটো যোগ হয়।
- **নতুন মডিউলে:** `Permissions::GROUPS` ও `DEFAULTS` এ যোগ → `php artisan db:seed --class=RoleSeeder` → i18n এ `perm.<group>`। Seeder শুধু নতুন অনুমতির ডিফল্ট দেয়, UI থেকে বদলানো অনুমতি নষ্ট করে না।
- `super_admin` সব পারে (`Gate::before`)। রোলের অনুমতি শুধু সুপার এডমিন বদলাতে পারে। রোলের তালিকা স্থির (`Panel::ROLES`)।
- **Privilege escalation আটকানো** (`Services/UserAccess`): নিজের চেয়ে বেশি অনুমতির রোল দেওয়া যায় না, সেই রোলের ইউজারকে বদলানো, মোছা, পাসওয়ার্ড রিসেট বা জোর করে লগআউটও করা যায় না। নিজের রোল, স্ট্যাটাস বা ব্রাঞ্চ নিজে বদলানো যায় না।
- **ইউজারভিত্তিক বাড়তি অনুমতি (ধাপ ২):** শুধু Studio রোলে, spatie direct permission হিসেবে (`users` ফর্মে `permissions`); রোলে যা আছে তা বাদ দিয়ে রাখা হয়; নিজের যা নেই তা দেওয়া যায় না (`UserAccess::canGrant`)। বদলালে audit `permissions_changed`।
- **জোন/এলাকা সীমা (ধাপ ২):** ইউজার ফর্মে `scope_zone_ids`, `scope_area_ids` → `user_scopes`; ব্রাঞ্চের ভেতরে হতে হবে; সীমিত ইউজার শুধু নিজের সীমার ভেতরে দিতে পারে (`UserAccess::withinScope`)। `User::locationScope()` = জোনের সব এলাকা + সরাসরি এলাকা (+ সাব-এলাকা), রিকোয়েস্টে একবার হিসাব। `BranchScope` তখন `area_id` দিয়ে ফিল্টার করে; কাস্টমার বানানো/বদলে এলাকা সীমার বাইরে হলে 422; Excel ইমপোর্ট 403; `customers/options` এ শুধু নিজের জোন/এলাকা। রিসেলার রোলে প্রযোজ্য নয়। বদলালে audit `scopes_changed`।
- পাসওয়ার্ড রিসেট করলে ওই ইউজারের সব সেশন শেষ (Sanctum `AuthenticateSession`)।

### Studio সেটিংস API (`/api/v1/studio/...`)
| API | অনুমতি |
|---|---|
| `GET locations` (পুরো গাছ) · `POST/PUT/DELETE branches, zones, areas` | `branches.view` · `branches.manage` |
| `GET/PUT settings/company` · `POST/DELETE settings/company/logo` | `settings.view` · `settings.manage` |
| `GET users, users/options, roles` · `POST/PUT/DELETE users` · `PUT users/{id}/password` · `DELETE users/{id}/two-factor` | `users.view` · `users.manage` |
| `PUT toggle/{type}/{id}` `{active}` — তালিকার চালু/বন্ধ; ধরন ও অনুমতির তালিকা `ToggleController::TYPES`; এডিট ফর্মের নিয়মগুলোই মানে (মাল থাকা গুদাম, টাকা থাকা হিসাব, OTP টেমপ্লেট বন্ধ হয় না)। ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের জিনিস | ধরন অনুযায়ী |
| `GET trash` (ফিল্টার type, search; meta.types) · `POST trash/{id}/restore` · `DELETE trash/{id}` (একেবারে মোছা) | প্রতি ধরনের নিজের `*.manage` (`Trash::TYPES`); ব্রাঞ্চের ইউজার নিজের ব্রাঞ্চের, জোনে সীমিত ইউজার শুধু নিজের মোছা |
| `POST list-export` `{title, header, rows}` → xlsx (রিসেলারেও) — সারি ব্রাউজারে দেখা তালিকা থেকেই আসে, সর্বোচ্চ ৫০০০; অডিট `list_exported` | যেকোনো ইউজার |
| `PUT users/{id}/status`, `network/routers/{id}/status`, `network/devices/{id}/status` `{active}` — সাথে অন্য কাজও হয় (রিসেলার, সেশন, অ্যালার্ট) | `users.manage` · `network.manage` |
| `PUT roles/{id}/permissions` | শুধু সুপার এডমিন |
| `GET audit-logs, audit-logs/options` · `GET login-activities` (ফিল্টার status, panel, search, from/to) | `audit.view` |
| `GET sessions` (এখন অনলাইন; meta.minutes = সেশনের মেয়াদ) · `DELETE users/{id}/sessions` (জোর করে লগআউট) | `users.view` · `users.manage` |
| `GET my-logins` (নিজের শেষ ১০টা লগিন) | Studio এর যেকোনো ইউজার |
| `GET /api/v1/public/company`, `/public/company/logo` | লগিন ছাড়াই (BTRC লাইসেন্স ও BIN দেখায় না) |

### কাস্টমার, বিলিং ও রিসেলার API (ফেজ ২)
| API | অনুমতি |
|---|---|
| `GET/POST/PUT/DELETE studio/packages` | `packages.view` · `packages.manage` |
| `GET customers, customers/options, customers/{id}, customers/{id}/ledger, customers/export` · `POST customers, customers/{id}/services` · `PUT customers/{id}, …/status, …/portal` · `POST customers/import` | `customers.view` · `customers.manage` |
| `POST customers/{id}/documents` · `PUT customers/{id}/kyc` · `GET customers/{id}/nid` | `kyc.view` · `kyc.manage` |
| `GET billing/invoices, billing/payments, billing/collectors, dashboard, customers/{id}/statement, …/statement/export` · `POST customers/{id}/payments, services/{id}/temp-extend` · `POST customers/{id}/invoices, invoices/{id}/waive, invoices/{id}/cancel, payments/{id}/void` · `GET/PUT billing/settings` | `billing.view` · `billing.collect` · `billing.manage` |
| `GET customer-form` (কোম্পানির সব তথ্য + শর্তাবলি) | `customers.view` |
| `POST billing/share/{invoice\|payment}/{id}` `{via: link\|whatsapp\|sms}` → url, text, whatsapp | `billing.view`; SMS এ `sms.send` ও |
| `GET /api/v1/public/bills/{token}` — পাতা `/b/{token}` (noindex); ঠিকানা ও নোট নেই, মোবাইল ঢাকা | লগিন ছাড়াই |
| `POST services/bulk/extend` · `POST services/bulk/package` (দুটোতেই `preview: true` দিলে শুধু সংখ্যা) | `billing.manage` (প্যাকেজ বদলে `customers.manage` ও) |
| `GET approvals, approvals/count` · `POST approvals/{id}/approve, …/reject` (নোট বাধ্যতামূলক) · `POST approvals/{id}/cancel` (শুধু যিনি চেয়েছেন) | `billing.view`; সিদ্ধান্তে ধরনের অনুমতি (`ApprovalService::TYPES`), নিজের অনুরোধে নয় |
| `GET resellers, resellers/{id}/transactions, resellers/{id}/rates` · `POST resellers/{id}/topup, resellers/{id}/adjust` · `PUT resellers/{id}/rates` | `resellers.view` · `resellers.manage` |
| রিসেলার প্যানেল `/api/v1/reseller/...`: `dashboard`, `customers` (তালিকা, options, দেখা, নতুন, এডিট), `customers/{id}/recharge`, `services/{id}` (ইউজারনেম, পাসওয়ার্ড, MAC), `services/{id}/password`, `transactions`, `commission`, `billing/payments` | রিসেলার রোল, শুধু নিজের কাস্টমার |
| স্টাফ অ্যাপ `/api/v1/staff/...`: `customers?q=` (কমপক্ষে ২ অক্ষর, ৩০টা), `customers/{id}`, `POST customers/{id}/payments`, `payments?date=`, `payments/{id}` | স্টাফ প্যানেল; টাকা নেয় শুধু কালেক্টর ও ফিল্ড স্টাফ, আগের তারিখ নয়; পেমেন্ট তালিকা/রসিদ শুধু নিজের |

- **টাকার নিয়ম (`Billing/Services/BillingService`):** বিল, পেমেন্ট, ডিসকাউন্ট, বাতিল সবই কাস্টমারের row lock নিয়ে একটা transaction এ, আর প্রতিটা লেজারে (`customer_transactions`) যায়। পেমেন্ট পুরোনো বিলে আগে বসে; বিল পুরো শোধ হলে তবেই মেয়াদ বাড়ে; বকেয়ায় বন্ধ থাকলে নতুন মেয়াদ পেমেন্টের দিন থেকে (`renew_from` সেটিং)।
- **মওকুফ (ধাপ ১):** `waiveInvoice` → `invoices.waived` বাড়ে, total/due কমে, লেজারে `adjustment`। একটা বিলে মোট মওকুফ `waiver_approval_above` এর বেশি আর ইউজারের `billing.approve` না থাকলে `ApprovalService::request()` (202); অনুমোদনে `approveWaiver()` একই কাজ করে, তখন বিল বদলে গেলে 409 দিয়ে অনুরোধ অপেক্ষমাণ রাখে।
- **অস্থায়ী মেয়াদ (ধাপ ১):** `tempExtend()` → `temp_extend_until`; `runDaily` এর আগে বন্ধ করে না; বিল শোধে মুছে যায়। বকেয়ায় বন্ধ লাইন চালু হলে (টাকা বা অস্থায়ী মেয়াদ) `renewFromToday()` খোলা বিলের মেয়াদ আজ থেকে করে (নির্দিষ্ট বিলিং তারিখ বা `renew_from` = expiry হলে নয়)।
- **ক্ষতিপূরণ (ধাপ ১):** `shiftExpiry()` — মেয়াদ +N দিন, পরের খোলা বিল (মেয়াদের পরে শুরু) সরে; নির্দিষ্ট বিলিং তারিখে বিলের শেষ তারিখ একই থাকে আর বাড়তি দিনের টাকা মওকুফ হয়। `nextInvoice()` এ তারিখ না মিললে বিল prorated হয়ে বিলিং তারিখে ফেরে।
- **রিসেলারের প্যাকেজ রেট (ধাপ ১):** রেট থাকলে কমিশন = (মাসিক − ডিসকাউন্ট − মওকুফ) − রেট × min(১, মাসিক/প্যাকেজের দাম), আংশিক পেমেন্টে অনুপাতে; মাইনাস হলে রিসেলারের ব্যালেন্স থেকে কাটে।
- **রিসেলার (`Customer/Services/ResellerService`):** আগে টাকা দিয়ে ব্যালেন্স, `credit_limit` পর্যন্ত মাইনাসে যেতে পারে। রিচার্জ পুরো বিল শোধ করে (method `reseller_balance`), কমিশন শুধু মাসিক অংশে, সাথে সাথে ব্যালেন্সে আসে। Studio থেকে পেমেন্ট বাতিল করলে ব্যালেন্স ফেরত যায় ও কমিশন কেটে নেয়। রিসেলারের বানানো কাস্টমারের প্রথম বিল সেদিনই দিতে হয়। lock এর ক্রম: কাস্টমার → রিসেলার।

### ড্যাশবোর্ড ও রিপোর্ট API (ধাপ ২)
| API | অনুমতি |
|---|---|
| `GET dashboard` → `customers` (by_status, new/left_this_month, expiring_3_days, kyc_pending), `billing` (today, month, due, advance, month_billed, month_billed_paid, invoice_status, by_method, months), `expiring` (৭ দিনে, ৮টা), `recent_payments`, `areas`, `resellers`, `tickets` (active, unassigned, overdue, resolved_today — ধাপ ৩), `attention` | Studio; প্রতিটা অংশ নিজের অনুমতিতে (`billing.view` না থাকলে `billing`, `recent_payments` ও এলাকার বকেয়া null; রিসেলার অংশে `resellers.view` + `customers.view`; KYC এ `kyc.view`; টিকেটে `tickets.view`) |
| `GET reports/{report}` · `GET reports/{report}/export` (Excel, `throttle:sensitive`) — report = dues, collection, areas, packages, resellers, customers, churn, expiry, usage, btrc, tickets (ধাপ ৩); `?columns=key,key` দিলে শুধু সেই কলাম (রেসপন্সে `all_columns` এ সব) | `reports.view` |
| `GET/POST studio/reports/templates` · `PUT/DELETE studio/reports/templates/{id}` — সেভ করা রিপোর্ট (নিজের সব + সবার জন্য খোলা; বদলানো/মোছা শুধু নিজেরটা) | `reports.view` |

- **রিপোর্ট (`Report/Services/ReportService::build`):** ফেরত দেয় `{key, title, columns[{key,label,type}], rows, totals, summary[], period}`; কলামের `type` (text/number/money/date/customer/status/method; টিকেটে priority/source/sla) দেখে frontend সাজায় (customer = প্রোফাইলের লিংক)। প্যারামিটার: `from`, `to` (সর্বোচ্চ ৩৬৬ দিন), `branch_id`, `zone_id`, `area_id` (সাব-এলাকাসহ), `reseller_id`, `package_id`, কালেকশনে `group_by` (day/month/collector/method/detail), `method`, `collector_id`, কাস্টমারে `type` (new/left), টিকেটে `group_by` (category/assignee/area/source/detail)। `BranchScope` (ব্রাঞ্চ, রিসেলার, জোন/এলাকা সীমা) সব রিপোর্টে খাটে। স্ক্রিনে ২০০০ সারি (`truncated`, `total_rows`), Excel এ সব; Excel এ audit `report_exported`।
- বিলের মাস = `COALESCE(period_start, DATE(created_at))`; বকেয়ার বয়স = খোলা বিলের `due_date` থেকে আজ পর্যন্ত।
- **লগিন ইতিহাস:** `UserAuthController`/`CustomerAuthController` প্রতিটা ফলাফলে `LoginRecorder::record()`; rate limit (429) এ `AppServiceProvider` এর limiter থেকে `throttled`।

### টিকেট API (ধাপ ৩)
| API | অনুমতি |
|---|---|
| `GET studio/tickets` (ফিল্টার: `status` = active/all/নির্দিষ্ট, `priority`, `category_id`, `customer_id`, `zone_id`, `area_id`, `assigned` = me/none/id, `overdue`, `source`, `search`, `from`, `to`) · `GET studio/tickets/counts` → {active, unassigned, overdue, mine} · `GET studio/tickets/options` → {categories, assignees, moves, sla} · `GET studio/tickets/{id}` · `GET studio/ticket-files/{id}` · `GET studio/ticket-settings` | `tickets.view` |
| `POST studio/tickets` (multipart, `files[]`) · `PUT studio/tickets/{id}` · `POST studio/tickets/{id}/assign` · `/status` {status, note} · `/comments` {body, internal, files[]} · `/rating` {rating, note} | `tickets.manage` |
| `PUT studio/ticket-settings` · `POST/PUT/DELETE studio/ticket-categories` | `settings.manage` |
| `GET staff/tickets` (`?done=1` = শেষ ৭ দিনে শেষ করা) · `GET staff/tickets/{id}` · `POST staff/tickets/{id}/status` (শুধু in_progress/resolved) · `/comments` · `GET staff/ticket-files/{id}` | স্টাফ প্যানেল; শুধু নিজের নামে দেওয়া টিকেট |
| `GET reseller/tickets` · `/options` · `POST reseller/tickets` (customer_id বাধ্যতামূলক) · `GET /{id}` · `POST /{id}/comments` (সবসময় পাবলিক) · `POST /{id}/reopen` {note} · `GET reseller/ticket-files/{id}` | রিসেলার; শুধু নিজের কাস্টমার |

- **`Support/Services/TicketService`:**
  - `create()` কাস্টমার থেকে branch/zone/area/reseller কপি করে। নম্বর = `TK` + ৬ অঙ্কের id। `sla_due_at` = এখন + ধরনের `sla_hours`, না থাকলে অগ্রাধিকারের সময় (`TicketSettings`)
  - `changeStatus()` শুধু `MOVES` এ থাকা ধাপ মানে। সমাধান ও আবার খোলায় নোট বাধ্যতামূলক। আবার খুললে রেটিং মুছে যায় আর SLA নতুন করে শুরু হয়। সমাধান বা বন্ধ হলে অ্যালার্ট মিটে যায়
  - `update()` অগ্রাধিকার বা ধরন বদলালে SLA আবার হিসাব করে, শুরু ধরে `slaStart()` থেকে (খোলার সময়, বা শেষবার আবার খোলার সময়)
  - প্রতিটা বদল `ticket_events` এ লেখা হয়
  - `canAssign()`: চালু স্টাফ (ব্রাঞ্চ মিলতে হবে), বা `tickets.view` থাকা Studio ইউজার যিনি টিকেটটা দেখতে পান
- **দেখার সীমা:**
  - Studio: `BranchScope` (ব্রাঞ্চ, জোন/এলাকা সীমা)
  - স্টাফ: শুধু `assigned_to` = নিজে
  - রিসেলার: শুধু `reseller_id` = নিজে
  - `TicketView::detail($ticket, $office)`: `$office` false হলে (রিসেলার, পরে পোর্টাল) ভেতরের নোট আর কাকে দেওয়ার নোট বাদ যায়
- **ফাইল:** `Crypt::encryptString` করে `storage/app/private/tickets/{id}/{uuid}.bin` এ রাখা হয়। `ServesTicketFiles` খুলে পাঠায়, প্রতিটা প্যানেল নিজের সীমায়। frontend আপলোডের আগে ছবি ছোট করে (`utils/compressImage`, বড় দিক ১৬০০px)

- লোগো থাকে `storage/app/private/company` এ, API দিয়ে দেখানো হয় (Windows এ `storage:link` লাগে না)। SVG নেওয়া হয় না।
- Validation বার্তা বাংলায়: `backend/lang/bn/validation.php`।

### SMS, পোর্টাল ও নোটিফিকেশন API (ধাপ ৪)
| API | অনুমতি |
|---|---|
| `GET studio/sms/logs` (filter: status, template_key, batch_id, customer_id, search, from, to) · `GET studio/sms/summary` (আজ ও এই মাস, অবস্থা ধরে সংখ্যা ও ভাগ; live, driver) · `GET studio/sms/batches` · `GET studio/sms/templates` | `sms.view` |
| `POST studio/sms/preview` ও `POST studio/sms/send` {mode = customers/numbers/customer, body, filter (কাস্টমার তালিকার ফিল্টার + `due`), numbers, customer_id} · `POST studio/sms/batches/{id}/cancel` | `sms.send` |
| `GET/PUT studio/sms-settings` (উত্তরে `dlr_url` — ডেলিভারি রিপোর্টের পুরো ঠিকানা) · `POST studio/sms-settings/test` · `GET studio/sms-settings/balance` · `POST/PUT/DELETE studio/sms-templates` | `settings.manage` |
| `POST sms/dlr/{token}` (প্রোভাইডারের ডেলিভারি রিপোর্ট — একটা, বা `reports[]` এ অনেকগুলো) | লগিন ছাড়া, গোপন টোকেন দিয়ে |
| `PUT studio/telegram/summary` {daily_summary, daily_summary_time, send_now} · `PUT studio/telegram/events` {muted[]} (কোন ধরনের খবর Telegram এ যাবে না) · `PUT studio/telegram/webhook` {enabled, extra_chats} (Telegram এ লেখা কমান্ডের উত্তর চালু/বন্ধ; `throttle:sensitive`) | `health.manage` |
| `POST telegram/{token}` (Telegram থেকে আসা update — বটকে লেখা কমান্ড) | লগিন ছাড়া, গোপন টোকেন দিয়ে (`throttle:device`) |
| `POST studio/customers/{id}/mobile-otp` · `POST studio/customers/{id}/mobile-verify` {code} | `customers.manage` |
| `GET/POST/PUT/DELETE studio/portal-notices` · `POST/PUT/DELETE studio/media-servers` | `portal.manage` (সার্ভার শুধু হেড অফিসের ইউজার) |
| `GET {studio,staff,reseller}/notifications` (meta.unread) · `POST {studio,staff,reseller}/notifications/read` {id?} | নিজের |
| `GET reseller/notices` | রিসেলার |
| `GET customer/auth/options` → {otp} · `POST customer/auth/otp` {login} · `POST customer/auth/otp/login` {login, code} | লগিন ছাড়া (`throttle:login`) |
| `POST customer/login` ও `POST customer/auth/otp/login` এ ঐচ্ছিক `device_name` (সর্বোচ্চ ৬৪ অক্ষর) → সেশনের বদলে Sanctum টোকেন (`data.token`) | মোবাইল অ্যাপ (`throttle:login`) |
| `GET customer/services/{id}/live` → {at, online, up, down, unavailable, onu} | কাস্টমার, শুধু নিজের সার্ভিস |
| `GET customer/services/{id}/connection` · `/device` · `/sessions` | কাস্টমার, শুধু নিজের সার্ভিস |
| `POST customer/devices` {token, platform?, app_version?} · `DELETE customer/devices` {token} | কাস্টমার (`throttle:sensitive`) |
| `GET customer/home` · `invoices`, `invoices/{id}` · `payments`, `payments/{id}` · `ledger` · `vouchers` · `GET customer/requests`, `requests/options` · `POST customer/requests/{package, transfer}`, `requests/{id}/cancel` · `POST customer/alt-mobile` · `GET/POST customer/tickets` · `GET customer/tickets/options`, `tickets/{id}` · `POST customer/tickets/{id}/comments`, `/reopen`, `/rating` · `GET customer/ticket-files/{id}` | কাস্টমার, শুধু নিজের |

- **`SmsService::send($to, $body, $meta, now: false)`:** নম্বর ঠিক করে (8801XXXXXXXXX) লগ বানায় → `SendSms` job (`notifications` কিউ)। `now: true` (OTP) সাথে সাথে পাঠায়। টেস্ট মোডে (`log` ড্রাইভার) status `test`। `meta.log_body` দিলে লগে সেই লেখা থাকে (OTP ঢাকতে)
- **গেটওয়ে:** `Services/Sms/SmsGateway` interface → `LogGateway`, `BulkSmsBdGateway`, `SmsNetBdGateway`, `CustomGateway`, `WhatsAppGateway` (WhatsApp Cloud API — টেমপ্লেট বা সাধারণ text; সবাই `HttpGateway` থেকে)। নতুন প্রোভাইডার = নতুন ক্লাস + `SmsSettings::DRIVERS`
- **ডেলিভারি রিপোর্ট ✔ (2027-01-02):** SMS আসলে ফোনে পৌঁছেছে কি না, দুই পথে জানা যায় —
  - **পুশ (webhook):** `POST /api/v1/sms/dlr/{token}` (`SmsDeliveryController`) — লগিন ছাড়া, গোপন টোকেন দিয়ে। টোকেন `SmsSettings::dlrToken()` (settings group `sms` এর `dlr_token`, প্রথমবার নিজেই তৈরি হয়); পুরো ঠিকানা `GET studio/sms-settings` এর `dlr_url` এ আসে আর সেটিংস → SMS এ কপি করা যায় — সেটাই প্রোভাইডারের প্যানেলে বসাতে হবে। একটা রিপোর্ট বা `reports` অ্যারে নেয়; message id ও status এর বিভিন্ন নাম চেনে। BulkSMSBD এই পথে আসে
  - **জিজ্ঞেস করা (poll):** `Services/Sms/DeliveryReport` interface যে গেটওয়ে বাস্তবায়ন করে (এখন `SmsNetBdGateway` — sms.net.bd এর `report/request/{id}`) তাকে `sms:delivery` কমান্ড (`Notification/Console/CheckDelivery.php`, শিডিউল প্রতি ১৫ মিনিট) জিজ্ঞেস করে — গত ৩ দিনের সর্বোচ্চ ১০০টা `sent` লগ
  - **`Services/SmsDelivery`:** প্রোভাইডারের লেখা অবস্থা → `delivered` / `failed` / `pending` ম্যাপ করে; `apply()` লগে বসায় (`delivered` হলে `delivered_at`, না পৌঁছালে status `failed` ও error এ "ফোনে পৌঁছায়নি: কারণ"), `byMessageId()` খোঁজে, `poll()` জিজ্ঞেস করে। "গেছে" গোনার সময় (সারাংশ, বাল্ক) `sent` ও `delivered` দুটোই ধরা হয়
- **`CustomerNotifier`:** অটো SMS এক জায়গায়। `BillingService` (অটো বিল, পেমেন্ট, লাইন বন্ধ/চালু) ও `TicketService` (অভিযোগ গ্রহণ/সমাধান) ডাকে। টেমপ্লেট বন্ধ, মোবাইল নেই, বা কাস্টমার ছেড়ে গেছে হলে কিছু করে না। `CustomerNotifier::muted(fn)` এর ভেতরে SMS যায় না (Excel ইমপোর্ট)
- **`Notify::user($user, $kind, $title, $body, $link)`:** বেলের নোটিফিকেশন (`PanelNotice`, database channel); যিনি কাজটা করেছেন তাকে পাঠায় না। লিংক প্যানেল অনুযায়ী (Studio/স্টাফ/রিসেলারের টিকেটের পাতা)
- **Telegram বট দুইমুখী ✔ (2027-01-02):** আগে শুধু সার্ভার থেকে বার্তা যেত; এখন বটকে কমান্ড লিখলে উত্তরও আসে (`Services/TelegramBot.php`)।
  - **চালু করা:** সেটিংস → সার্ভার ও অ্যালার্ট এর Telegram কার্ডের "কমান্ডের উত্তর" সুইচ → `PUT studio/telegram/webhook` → `TelegramBot::enable()` ৪৮ অক্ষরের গোপন টোকেন বানিয়ে Telegram এর `setWebhook` ডাকে (`url` = `APP_URL/api/v1/telegram/{secret}`, `secret_token` = একই টোকেন, `allowed_updates` = শুধু `message`)। বন্ধ করলে `deleteWebhook`। টোকেন `settings` এর `notification.telegram_webhook_secret` (encrypted)। Telegram শুধু **https** ঠিকানায় webhook বসায়, তাই লোকালে কাজ করবে না
  - **আসা:** `POST /api/v1/telegram/{token}` (`TelegramWebhookController`, লগিন ছাড়া, `throttle:device`) — URL এর টোকেন **আর** `X-Telegram-Bot-Api-Secret-Token` হেডার দুটোই `hash_equals` দিয়ে মিলতে হয়, না মিললে 404। উত্তর সবসময় 204
  - **কে উত্তর পায়:** `TelegramBot::allowed()` = `telegram_chat_id` + নতুন সেটিং `telegram_extra_chats` (কমা/স্পেস দেওয়া আরও Chat ID)। অচেনা chat, বা `/` দিয়ে শুরু না হওয়া বার্তায় কোনো উত্তর যায় না
  - **কমান্ড (সব শুধু দেখার — কিছু বদলায় না):** `/status` (CPU/RAM, ডিভাইস ও ONU চালু, খোলা অ্যালার্ট), `/alerts` (সর্বশেষ ১০টা খোলা অ্যালার্ট), `/customer <কোড|মোবাইল>` (প্যাকেজ, অবস্থা, বকেয়া, মেয়াদ + নিচের তিন লাইন), `/onu <সিরিয়াল|MAC>` (অবস্থা, সিগন্যাল, পোর্ট, গ্রাহক), `/collection` (আজ, এই মাস, মোট বকেয়া), `/help` (ও অচেনা কমান্ড)
  - **`/customer` এ গতি ও সিগন্যাল ✔ (2027-01-02):** প্যাকেজের লাইনে **স্পিড** (download/upload Mbps) দেখায়; তার নিচে **এখনকার লাইভ স্পিড** রাউটার থেকে — `Network/Services/LiveSpeed::for($service)`, PPPoE হলে অনলাইন interface এর `/interface/monitor-traffic` (`once`), নাহলে গ্রাহকের IP এর simple queue এর `rate`; সাথে অনলাইন/অফলাইন। শেষে ওই গ্রাহকের **ONU এর এখনকার সিগন্যাল** (`onus.rx_power` dBm + OLT সেটিংসের `signal_warn`/`signal_bad` ধরে ভালো/দুর্বল/খারাপ) ও অবস্থা
  - লাইভ স্পিড **কখনো ব্যতিক্রম ছোঁড়ে না**: চালু রাউটার বাছা না থাকলে, লাইন অফলাইন হলে, বা রাউটারে ৫ সেকেন্ডে পৌঁছানো না গেলে `LiveSpeed::for()` `null` ফেরে আর বট চুপচাপ ওই লাইনটা বাদ দেয় (বাকি তথ্য ঠিকই যায়)। ওই গ্রাহকের ONU না থাকলে সিগন্যালের লাইনও বাদ
- **বাল্ক:** `SendSmsBatch` সব প্রাপকের লগ আগেই বানিয়ে রাখে, তারপর প্রতিটার জন্য `SendSms`; শেষ হলে বাল্কের সংখ্যা ঠিক করে আর পাঠানো ইউজারকে বেল। বাতিল করলে বাকি `queued` গুলো failed
- **পোর্টাল:** `panel:customer` গ্রুপে; সব কোয়েরি লগিন করা কাস্টমারের id দিয়ে (BranchScope নয়)। ইনভয়েস/রসিদ Studio এর একই `InvoiceModal`/`ReceiptModal` (`url` prop)। অভিযোগ `TicketService` দিয়েই (source `portal`), `TicketView::detail($ticket, false)` তাই ভেতরের নোট দেখায় না
- **মোবাইল অ্যাপের টোকেন লগিন ✔ (2027-01-02):** ব্রাউজারে আগের মতোই cookie সেশন; কিন্তু লগিনের বডিতে `device_name` (সর্বোচ্চ ৬৪ অক্ষর) থাকলে সেশন তৈরি হয় না, বদলে **Sanctum personal access token** (`portal` ability) বানিয়ে `data.token` এ ফেরত যায় (`POST customer/login` ও `POST customer/auth/otp/login` দুটোতেই)। একই নামের পুরোনো টোকেন থাকলে আগে মুছে যায়, তাই এক ফোনে একটাই টোকেন থাকে।
  - **`EnsurePanel` middleware** (`panel:customer`) এখন প্রথমে সেশন দেখে; না পেলে `Authorization: Bearer` টোকেন দেখে — টোকেনে `portal` ability থাকতে হবে আর কাস্টমারের `canUsePortal()` সত্য হতে হবে, না হলে 401। তাই একই কন্ট্রোলার ও রুট দুই পথেই চলে, কোনো আলাদা "app API" নেই।
  - **টোকেন বাতিল:** `portal_password` বদলালে (কাস্টমার নিজে বা অফিস), বা `portal_enabled` বন্ধ করলে ওই কাস্টমারের **সব টোকেন ও push ডিভাইস মুছে যায়** (`Customer` মডেলে) — তখন ফোন আপনা-আপনি লগআউট হয়ে যায়।
- **লাইভ স্পিড (`GET customer/services/{id}/live`) ✔ (2027-01-02):** উত্তর `{at, online, up|null, down|null}` — ভেতরে `Network/Services/LiveSpeed::for($service)`। অন্য কারও সার্ভিসের id দিলে 404। রাউটার বাছা না থাকলে, লাইন অফলাইন হলে বা রাউটারে পৌঁছানো না গেলেও **200** আসে, শুধু `up`/`down` `null` — অ্যাপ প্রতি ৫ সেকেন্ডে ডাকে বলে এতে কোনো এরর দেখায় না।
- **কাস্টমারের সংযোগ, ডিভাইস ও লগিন হিস্ট্রি ✔ (2027-01-02):** `PortalController` এ তিনটা নতুন endpoint — সবগুলোতে `$this->me($request)->services()->findOrFail($id)`, তাই অন্য কারও id দিলে 404। OLT বা রাউটারে সরাসরি যায় না, শুধু DB এর সর্বশেষ poll করা মান পড়ে।
  - **`GET customer/services/{id}/connection`:** `service()` এর সব তথ্য (প্যাকেজ, অবস্থা, মেয়াদ, ৩০ দিনের `usage`) + `ip`/`mac` (চালু সেশন থাকলে সেখান থেকে, না থাকলে `customer_services` এর মান), `router` (নাম), `area`, `session_started_at`, `uptime_seconds`, `onu` ও `unavailable`
  - **`GET customer/services/{id}/device`:** `Onu::forService($id)` এর `summary()` + `level_label` (ভালো/দুর্বল/খারাপ) ও `olt` (NetworkDevice এর নাম), সাথে শেষ ৭ দিনের `signals` (`at, status, rx_power, olt_rx_power`)। ONU না থাকলে `onu: null`, `unavailable: 'no_onu'`
  - **`GET customer/services/{id}/sessions`:** `network_sessions` থেকে পেজ করা লগিন হিস্ট্রি — `started_at, ended_at, online, seconds, bytes_up, bytes_down, ip, mac`
  - **`live` এ যোগ হয়েছে:** `onu` (এখনকার `rx_power`/`olt_rx_power`/`tx_power`, `level`, `level_label`, `signal_at`) আর `unavailable` — গতি না পাওয়ার কারণ: `no_router` / `offline` / `router_unreachable`। অ্যাপ এই কোড দেখে গ্রাহককে **কেন দেখা যাচ্ছে না** লিখে জানায়
- **Push নোটিফিকেশন (Expo Push) ✔ (2027-01-02):** অ্যাপ চালু হলে Expo থেকে টোকেন নিয়ে `POST customer/devices` এ পাঠায় (`CustomerDeviceController`, `throttle:sensitive`) — টোকেন অবশ্যই `ExponentPushToken[...]` ফরম্যাটের হতে হবে, না হলে 422। একই টোকেন আবার এলে সারি আপডেট হয় (`last_seen_at`)। লগআউটে `DELETE customer/devices`।
  - **`Services/PushNotifier::toCustomer($customer, $title, $body, $data)`** কাস্টমারের সব ডিভাইসের জন্য `Jobs/SendPush` ছাড়ে (কিউ `notifications`, `afterCommit`) → Expo এর `/v2/push/send`। উত্তরে কোনো টোকেনের বিপরীতে `DeviceNotRegistered` এলে সেই সারি মুছে যায় (অ্যাপ আনইনস্টল হলে আপনা-আপনি পরিষ্কার)।
  - **কখন যায়:** `CustomerNotifier::notify()` এখন SMS এর সাথে push ও পাঠায় — `data.type` হয় `bill_created`, `payment_received`, `expiry_reminder`, `service_suspended`, `service_reactivated`, `ticket_created` বা `ticket_resolved`; অ্যাপ এই `type` দেখে ঠিক স্ক্রিনে নিয়ে যায়। `CustomerNotifier::muted(fn)` এর ভেতরে push ও যায় না।
  - **নিরাপত্তা:** push টোকেন কোনো লগে লেখা হয় না (`notification_logs` এ শুধু SMS থাকে)।
- **টেস্টে `Http::fake`:** প্রতিটা fake callback সব রিকোয়েস্টে চলে, শেষ non-null উত্তর জেতে — তাই নিজের URL না হলে `null` ফেরত দিতে হয়

### অনলাইন পেমেন্ট ও পার্সোনাল ইনবক্স API (ধাপ ৫)
| API | অনুমতি |
|---|---|
| `GET public/pay/options` → {gateways [{gateway, label, sandbox}], min, max} · `GET public/quick-pay?code=` → কাস্টমার (নাম ঢাকা), বকেয়া · `POST public/quick-pay` {code, amount, gateway, base} → {url, ref} | লগিন ছাড়া (`throttle:public`, মিনিটে ৬০/IP) |
| `GET public/pay/status/{ref}` → status, amount, gateway, customer (ঢাকা), trx_id, receipt_no, due, error | লগিন ছাড়া (`throttle:pay-status`, মিনিটে ২৪০/IP) |
| `GET/POST pay/callback/{bkash,nagad,sslcommerz,test}/{ref}` (ব্রাউজার ফেরে → যাচাই → `{base}/…/pay/result?ref=` এ redirect) · `POST pay/ipn/sslcommerz` · `GET pay/test/{ref}` (টেস্ট গেটওয়ের পেজ) | গেটওয়ে; CSRF নেই (cross-site POST) |
| `POST mfs/inbox` {from, text, receivedStamp} + হেডার `X-Device-Token` | ফোনের টোকেন (`throttle:device`, মিনিটে ১২০) |
| `POST customer/pay` {amount, gateway, base} → {url, ref} | কাস্টমার (`throttle:sensitive`) |
| `GET studio/online-payments` (filter: search, status, gateway, source, from, to) · `GET studio/online-payments/summary` · `GET studio/mfs/messages` (open, status, wallet, search, from, to) · `GET studio/mfs/summary` · `POST studio/mfs/parse` {text, sender} | `billing.view` |
| `POST studio/online-payments/{id}/verify` · `POST studio/mfs/messages/{id}/approve` {customer_id} · `POST studio/mfs/messages/{id}/reject` {note} | `billing.collect` |
| `GET/PUT studio/payment-settings` (`?base=` দিলে গেটওয়ের প্যানেলে বসানোর ঠিকানা) · `POST studio/payment-settings/test/bkash` · `GET/POST studio/mfs/devices` · `PUT/DELETE studio/mfs/devices/{id}` · `POST studio/mfs/devices/{id}/token` | `settings.manage` |

- **গেটওয়ে:** `PaymentGateway` interface (`start`, `callback`, `verify`) → `StartResult` (redirect URL) / `GatewayResult` (status success/failed/cancelled/pending, amount, trxId, payer, meta)। নতুন গেটওয়ে = নতুন ক্লাস + `GatewaySettings::GATEWAYS/REQUIRED`। গোপন ঘর `GatewaySettings::SECRETS` এনক্রিপ্টেড, API তে কখনো ফেরত যায় না (`secrets_set` এ শুধু কোনগুলো দেওয়া আছে)
- **`OnlinePaymentService::complete()`:** lock করে একবারই জমা; সফল হলে `BillingService::pay(…, method = gateway, reference = TrxID)` আর `payments.gateway_transaction_id`। অঙ্ক না মিললে / TrxID নেই / আগেই আছে → failed + `AlertCenter` সতর্কতা (`payment:review:{ref}`)
- **ফেরার ঠিকানা (`base`):** শুধু অ্যাপের নিজের host বা `SANCTUM_STATEFUL_DOMAINS` এর host; না হলে `APP_URL`। dev এ Vite (`:5173`) থেকেও কাজ করে
- **`MfsInbox`:** `parse()` (bKash/Nagad/Rocket/Upay এর ইংরেজি ও বাংলা SMS) → `match()` (Ref এ ৬ অঙ্কের কাস্টমার আইডি, তারপর প্রেরকের মোবাইল) → `receive()` (একই wallet+TrxID হলে duplicate; অফিসিয়াল প্রেরক না হলে note এ সন্দেহ; `mfs_auto_approve` চালু, Ref মিলেছে ও অফিসিয়াল প্রেরক হলে নিজে জমা) → `approve()` / `reject()`
- **টেস্ট গেটওয়ে:** শুধু `config('services.payment.test_gateway')` (`.env` এ `PAYMENT_TEST_GATEWAY`) true হলে তালিকায় আসে; আসল সার্ভারে false রাখতে হবে

### ইনভেন্টরি API (ধাপ ৬)
| API | অনুমতি |
|---|---|
| `GET studio/inventory/options` (প্রোডাক্ট, গুদাম, সাপ্লায়ার, টেকনিশিয়ান) · `summary` · `categories` · `products` · `warehouses` · `stock` · `movements` · `serials` · `purchases`, `purchases/{id}` · `vendors`, `vendors/{id}/ledger` · `sales`, `sales/{id}` · `devices` · `reports/{stock,purchases,sales,technicians}` (+ `/export` Excel) · `GET studio/customers/{id}/inventory` (প্রোফাইলের ট্যাব) | `inventory.view` |
| `POST/PUT/DELETE studio/inventory/categories, products` · `POST/PUT warehouses, vendors` · `POST vendors/{id}/payments` | `inventory.manage` |
| `POST studio/inventory/stock/{opening, transfer, damage, adjust, install}` · `POST purchases`, `PUT purchases/{id}`, `POST purchases/{id}/{receive, cancel}` · `POST sales`, `POST sales/{id}/cancel` · `PUT devices/{id}`, `POST devices/{id}/{return, lost}` · `POST studio/customers/{id}/devices` (আগের ডিভাইস, স্টক ছোঁয় না) | `inventory.manage` |
| `GET staff/inventory` (নিজের হাতের মাল ও সাম্প্রতিক) · `POST staff/inventory/install` | স্টাফ, শুধু নিজের গুদাম |

- **লাইন (`items`):** {product_id, quantity, unit_price/unit_cost} বা সিরিয়ালের প্রোডাক্টে `serial_ids` (গুদাম থেকে বের করতে) / `serials` [{serial, mac}] (নতুন ঢোকাতে); সিরিয়াল দিলে পরিমাণ = সিরিয়ালের সংখ্যা
- **`StockService`:** `add()` / `remove()` / `transfer()` ছাড়া কোথাও `stock_balances` বদলানো যাবে না — এখানেই lock, গড় খরচ, সিরিয়ালের অবস্থা, মুভমেন্ট ও কম স্টকের অ্যালার্ট (`stock:low:{product}`) হয়। স্টকের চেয়ে বেশি বের করলে 422
- **`WarehouseScope`:** ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের গুদাম (ও সেই ব্রাঞ্চের টেকনিশিয়ানের হাতের মাল) দেখে ও ব্যবহার করে

### অ্যাকাউন্টস API (ধাপ ৭)
| API | অনুমতি |
|---|---|
| `GET studio/money-accounts` (শুধু নাম, টাকার ফর্মে) | Studio |
| `GET studio/accounts/{summary, options, chart, settings, vouchers, wallets, settlements, vendors, vendor-bills, journal}` · `money/{id}/counts` · `wallets/{user}/statement` · `dedicated/{clients, preview, invoices/{id}}` · `reports/{pl,balance,cashflow,months,trial,ledger,daybook,vat,vat91,ait}` (+ `/export` Excel) | `accounts.view` |
| `POST/PUT/DELETE studio/accounts/chart` · `POST/PUT money`, `money/{id}/counts` · `POST vouchers`, `vouchers/{id}/{cancel, attachment}` · `POST wallets/{user}/receive`, `settlements/{id}/{approve, reject}` · ভেন্ডরের `bills`, `monthly`, `payments`, বাতিল · `dedicated/*` (ক্লায়েন্ট, লিংক, বিল, `generate`, `challan`, পেমেন্ট) | `accounts.manage` |
| `PUT studio/accounts/settings` | `accounts.approve` |
| `GET studio/customers/{id}/settlement` (শেষ হিসাব) · `POST studio/customers/{id}/refund` | `billing.view` · `accounts.manage` |
| `GET staff/wallet`, `staff/wallet/statement` · `POST staff/wallet/settlements`, `settlements/{id}/cancel` | স্টাফ, শুধু নিজের |

- **নিয়ম:** `Services/Journal` ছাড়া কোথাও `journal_*` টেবিলে লেখা যাবে না; নতুন টাকার লেনদেন বানালে `AutoPoster` এ তার জার্নাল যোগ করতে হবে

---

### মাঠের কাজ, সমস্যার খবর ও NOC API (ধাপ ১১)
| API | অনুমতি |
|---|---|
| `GET studio/field/counts` · `field/settings` · `connection-requests` · `work-orders` (`options`, `report`) · `work-order-photos/{id}` | `field.view` |
| `POST/PUT studio/connection-requests`, `/{id}/schedule·approve·reject·reopen·finish`; `studio/work-orders`, `/{id}/assign·note·photos·complete·cancel·reopen` | `field.manage` (approve এ `customers.manage` ও) |
| `PUT studio/field/settings` | `settings.manage` |
| `GET studio/outages`, `outages/map` (চলমান সমস্যার আক্রান্ত কাস্টমারের বিন্দু) · `POST outages/preview`, `outages`, `/{id}/resolve` · `PUT outages/{id}` (খোলা নোটিশের লেখা ও সময়) | `outages.view` · `outages.manage` (SMS এ `sms.send` ও) |
| `GET studio/noc` | `network.view`; যেটার অনুমতি নেই সেটা null |
| `staff/work-orders`, `/{id}/checkin·otp·failed·photos·note·materials·complete` · `staff/connection-requests` | নিজের নামে দেওয়া কাজ, নিজের জমা দেওয়া আবেদন |
| `GET public/connection-options` · `POST public/connection-requests` | লগিন ছাড়া; rate limit, বট ফাঁদ, একই নম্বরে একটাই খোলা আবেদন |

### ম্যাপ ও ফাইবার API (ধাপ ১২)
| API | অনুমতি |
|---|---|
| `GET studio/gis/map · nodes/{id} · cables(/{id}) · splitters · settings` | `gis.view` (কাস্টমারের পিন ও নাম `customers.view` থাকলে) |
| `GET studio/gis/trace/{service}` · `impact?type=node·cable·core·splitter·pon&id=&port=` | `gis.view` + `customers.view` |
| `POST/PUT/DELETE studio/gis/nodes, cables, splitters` · `nodes/{id}/splices·through·splitters` · `cables/{id}/split` · `cores/{id}` · `DELETE splices/{id}` | `gis.manage` |
| `PUT studio/gis/customers/{id}/location` · `PUT studio/gis/settings` | `customers.manage` · `settings.manage` |
| `GET/POST staff/gis/nodes` · `GET staff/gis/trace/{service}` · `PUT staff/customers/{id}/location` | টেকনিশিয়ান ও ফিল্ড স্টাফ (রাস্তা সব স্টাফ দেখে) |

### HRM API (ধাপ ১৩)
- `GET/POST/DELETE studio/hrm/employees/{id}/photo`: `hrm.view` · `hrm.manage`; JPG/PNG/WebP, ৩ MB; private ডিস্কে, প্রতিবার নতুন নাম

| API | অনুমতি |
|---|---|
| `GET studio/hrm/options · employees(/{id}) · attendance(/month) · holidays · leaves` | `hrm.view` (বেতনের ঘর `payroll.view` থাকলে) |
| `POST/PUT/DELETE studio/hrm/employees · attendance(/import) · holidays · leaves(/{id}/approve·reject·cancel)` | `hrm.manage`; `PUT setup` এ `settings.manage` ও |
| `GET studio/hrm/payroll(/{id}) · advances · adjustments · employees/{id}/statement` | `payroll.view` |
| `POST studio/hrm/payroll · adjustments · advances` | `payroll.manage` |
| `POST studio/hrm/payroll/{id}/approve·pay` · `payslips/{id}/unpay` | `payroll.approve` (ব্রাঞ্চের ইউজার নয়) |
| `GET {studio·staff}/me/hr(/statement)` · `POST punch·leaves` | লগিন করা কর্মচারী, শুধু নিজেরটা |

### ওয়েবসাইট, বাইরের API ও ইমেইল (ধাপ ১৪)
| API | অনুমতি |
|---|---|
| `GET public/site · site/coverage · site/posts · site/{page·post}/{slug} · site/images/{file}` · `POST public/contact` | সবাই (rate limit সহ) |
| `studio/cms/*` (pages, banners, faqs, messages, images, preview, settings) | দেখা `cms.view`, বদলানো `cms.manage` |
| `studio/api-clients` · `studio/mail(/test)` | `settings.manage` (টোকেন: সব ব্রাঞ্চের ইউজার) |
| `GET studio/reports/executive` | `reports.view` |
| `ext/me · packages · customers(/{code})(/invoices) · payments · connection-requests` | টোকেন (`Authorization: Bearer`), টোকেনের নিজের ক্ষমতা; মিনিটে ১২০টা |

- **টোকেন:** ডাটাবেসে শুধু SHA-256; তৈরির সময় একবারই দেখায়। IP সীমা ও মেয়াদ দেওয়া যায়। পড়ার বাইরে শুধু সংযোগের আবেদন পাঠানো যায়; NID বা পাসওয়ার্ড যায় না
- **সাইটের লেখা:** কোন অংশে কোন ঘর আছে তা `Cms/Support/SiteContent::SCHEMA` তে; শুরুর লেখা `frontend/src/components/site/defaults.js` এ। ডাটাবেসে শুধু মালিকের বদলানো ঘর থাকে; Studio এর ফর্ম schema থেকে নিজে তৈরি হয়। নতুন ঘর যোগ করতে schema, `defaults.js` ও i18n `cms.f.*` তিন জায়গায় দিতে হয়। সাইটের কম্পোনেন্ট `apps/website/` এ, ডিজাইন `website.css` এ (সব class `w-` দিয়ে শুরু)
- **SEO:** `routes/web.php` এর সব পাতায় `Cms/Services/Seo` সার্ভারেই title, meta ও লেখা বসায়; লগিন প্যানেল `noindex`; অজানা ঠিকানায় 404। `robots.txt` ও `sitemap.xml` Laravel থেকে, তাই `public/robots.txt` রাখা যাবে না
- **লেখা:** Markdown; ভেতরের HTML ট্যাগ লেখা হিসেবে দেখায়, চলে না
- **ইমেইল:** `AlertCenter` ও `DailySummary` Telegram আর ইমেইলের যেটা চালু সেখানে পাঠায় (`SendOfficeMail` কিউ জব)
- **Windows Apache:** `bootstrap/app.php` এ `apache2handler` হলে `putenv` বন্ধ। Apache এক প্রসেসে অনেক অনুরোধ চালায় বলে `.env` এর মান হারিয়ে মাঝে মাঝে ৫০০ আসত। **ডেভে `config:cache` চালাবেন না:** তখন টেস্টও আসল ডাটাবেসে চলবে
- `storage/{path}` রুট বন্ধ (`filesystems.disks.local.serve = false`); ব্যক্তিগত ফাইল শুধু অনুমতি যাচাই করা API দিয়ে যায়

---

## ৫ক. ভাষা আলাদা রাখা (English এ বাংলা নয়, বাংলায় ইংরেজি নয়)

কোড, ডাটাবেস, SMS ও লগ আগের মতো বাংলায় থাকে; অনুবাদ হয় শুধু ব্রাউজারে পাঠানোর সময়।

- ব্রাউজার প্রতি অনুরোধে `X-Lang: bn|en` পাঠায় (`api/client.js`)। হেডার না থাকলে (বাইরের API, রাউটার, SMS অ্যাপ) উত্তর একটুও বদলায় না
- `Core/Http/Middleware/Localize`: JSON উত্তরের বার্তা, লেবেল ও আমাদের দেওয়া নাম অনুবাদ করে। মানুষের লেখা (নাম, ঠিকানা, নোট, প্যাকেজের নাম, SMS এর লেখা) `VERBATIM` তালিকায়, ছোঁয়া হয় না
- `Core/Support/Translator`: `Translator::for('en')->text()`; আগে হুবহু, তারপর `{0}` থাকা ছাঁচ, তারপর টুকরো ধরে। `BanglaScript` ইংরেজি শব্দ বাংলা অক্ষরে লেখে ("SMS এর" → "এসএমএসের")
- তালিকা: `lang/en/text.php` (বাংলা বার্তা → ইংরেজি), `lang/en/names.php` (সিস্টেমের নাম: হিসাবের খাত, ছুটির ধরন ইত্যাদি), `lang/bn/words.php` (ইংরেজি শব্দ → বাংলা অক্ষর), `lang/bn/validation.php` (ঘরের নাম)
- **নতুন বাংলা বার্তা লিখলে `lang/en/text.php` এ তার ইংরেজি যোগ করতে হবে**; না করলে `TranslationTest` ফেল করে। নতুন API তে মানুষের লেখা ঘর থাকলে তার key `VERBATIM` এ আছে কি না দেখুন
- তারিখের জায়গায় `{from}` `{to}` আর কাগজের নম্বরের জায়গায় `{docno}` লিখলে ছাঁচটা শুধু তারিখ বা নম্বরেই মেলে, মানুষের লেখার সাথে গুলিয়ে যায় না
- Excel (`Xlsx`) ও যাচাইয়ের বার্তাও একই ভাষায়
- **সংখ্যা:** বাংলায় ০-৯ দেখায় `SISP Bangla Digits` ফন্ট (`frontend/src/fonts/`, শুধু 0-9 এর ছবি); ভেতরের লেখা ASCII থাকে, তাই কপি, হিসাব ও Excel ঠিক থাকে। CSS এ ফন্টের নাম সোজা না লিখে `var(--font)` বা `var(--st-num)`
- ভাষা বদলালে React Query এর জমা তথ্য মুছে নতুন ভাষায় আবার আনা হয় (`App.jsx`), পেজ রিলোড লাগে না

---

## ৬. ডিভাইস ইন্টিগ্রেশন লেয়ার

```
Service (যেমন CustomerSuspendService)
   └─> NetworkGateway (interface)
         ├─ MikrotikDriver   (RouterOS API: PPPoE/Hotspot/Queue/Address-list)
         ├─ RadiusDriver     (radcheck/radreply আপডেট + CoA/Disconnect)
         └─ OltDriver (interface)
               ├─ VsolDriver
               ├─ BdcomDriver
               ├─ CdataDriver
               ├─ HuaweiDriver
               └─ ZteDriver
```
- সব ডিভাইস কমান্ড **Queue Job** হিসেবে চলবে (`network` queue), retry ও ফেইল হলে লগে থাকবে
- ডিভাইস ক্রেডেনশিয়াল DB তে Laravel `encrypted` cast দিয়ে সংরক্ষিত
- MikroTik firewall এ শুধু সার্ভারের IP কে API পোর্টে অনুমতি
- আলাদা API user, সীমিত permission

---

## ৭. মূল ডাটা ফ্লো

### ক) অটো বিলিং ও সাসপেন্ড
```
billing:run (প্রতি ঘণ্টার ৫ মিনিটে) ✔
   → মেয়াদ শেষের invoice_days_before (৫) দিন আগে → invoices + লেজার
   → expiry + grace পার হলে, বিল বাকি থাকলে → customer_services.status = suspended (suspend_reason = due)
       → [ফেজ ৩] SuspendServiceJob → MikroTik/RADIUS এ disable বা "unpaid" profile/address-list
       → [ফেজ ৫] SMS নোটিফিকেশন
   → একজনে ত্রুটি হলে তাকে বাদ দিয়ে বাকিরা চলে; ত্রুটির আইডি অ্যালার্ট billing:run এ
পেমেন্টে বিল শোধ হলে → মেয়াদ বাড়ে, বকেয়ার কারণে বন্ধ থাকলে আবার active
```

### খ) অনলাইন পেমেন্ট → রিকানেক্ট (ধাপ ৫ ✔; রাউটার ধাপ ৮, জার্নাল ধাপ ৭)
```
পোর্টাল /account/pay বা Quick Pay /pay → POST customer/pay | public/quick-pay
   → payment_gateway_transactions (initiated, ref) → গেটওয়ের পেজ (bKash/Nagad/SSLCommerz)
   → pay/callback/{gw}/{ref} (ব্রাউজার) বা pay/ipn/sslcommerz → গেটওয়েতে যাচাই (execute / verify / validation)
   → OnlinePaymentService::complete → BillingService::pay → payments (verified) → বিলে বসে → নতুন expiry
   → পেমেন্টের SMS (CustomerNotifier) → redirect /…/pay/result?ref= (৩ মিনিট পর্যন্ত অবস্থা দেখে)
   → (ধাপ ৮) ReconnectServiceJob → MikroTik/RADIUS enable · (ধাপ ৭) Journal entry
ব্যাকআপ পথ: payments:verify প্রতি ৫ মিনিটে initiated গুলো গেটওয়েতে যাচাই; ২৪ ঘণ্টা পর expired
পার্সোনাল নম্বর: Android ফোন (SMS forwarder) → POST mfs/inbox → MfsInbox (পড়া, মেলানো) → অফিসের অনুমোদন → BillingService::pay
```

### গ) Hotspot ভাউচার কেনা
```
Hotspot লগিন পেজ (?router=&login=) বা ওয়েবসাইট → /hotspot: প্যাকেজ, নাম, মোবাইল → পেমেন্ট সফল
   → VoucherService::sellOnline: ভাউচার + কাস্টমার (ওই মোবাইলের আগের আইডি, না থাকলে নতুন, status = hotspot)
   → Hotspot user তৈরি (MikroTik/RADIUS) → ফলাফলের পেজে ও SMS এ কোড, আইডি, পাসওয়ার্ড
   → [এখনই কানেক্ট করুন] = রাউটারের লগিন পেজ#code=... → কোড নিজে বসে লগিন
```
- পেমেন্ট সফল না হলে কাস্টমার তৈরি হয় না। আগের আইডিতে যোগ হলে `pay/status` এর `account.code` ফাঁকা থাকে; আইডি শুধু SMS এ যায়
- `login` ঠিকানা শুধু private IP এর `/login` হলে নেওয়া হয়, যাতে কোড বাইরের সাইটে না যায়
- `hotspot` স্ট্যাটাসের কাস্টমার মাসিক গোনা, রিপোর্ট, বাল্ক SMS ও ডিফল্ট তালিকায় আসে না (`Customer::NOT_MONTHLY`, `CustomerQuery`); খুঁজলে বা স্ট্যাটাস বাছলে আসে

### গ২) পোর্টালের লগিন ও অনুরোধ (ধাপ ১৫)
- **লগিন:** আইডি = কাস্টমার আইডি (`2` লিখলেও `000002`), পাসওয়ার্ড = মোবাইল নম্বর, যতক্ষণ `portal_password` ফাঁকা; নিজে বা অফিস দিলে সেটাই চলে। মোবাইল নম্বর আইডি হিসেবে চলে শুধু SMS কোডের লগিনে
- **PPPoE:** ইউজারনেম না দিলে কাস্টমার আইডি (দ্বিতীয় লাইন `000123-2`), পাসওয়ার্ড মোবাইল নম্বর; চালু লাইনে কিছু বদলায় না
```
অনুরোধ (service_requests, pending) → Studio /service-requests
  package:  অনুমোদন → প্যাকেজ বদল → completed; নতুন দাম পরের বিল থেকে
  transfer: অনুমোদন (চার্জ থাকলে আলাদা বিল) → ওয়ার্ক অর্ডার "shifting" → কাজ শেষ → ঠিকানা, এলাকা ও ম্যাপ বদল → completed
```
- API: `GET studio/service-requests`, `/{id}` (`field.view`) · `POST /{id}/{approve, reschedule, reject}` (প্যাকেজ `customers.manage`, লাইন সরানো `field.manage`)

### ঘ) BTRC লগ Lookup
```
ইনপুট: Public IP + Port + সময়
 0. রেফারেন্স, কারণ ও 2FA কোড
 1. nat_plans (নির্দিষ্ট পোর্ট) অথবা NAT লগ → private IP
 2. network_sessions / ip_assignments → username/MAC (সেই সময়ে)
 3. MySQL customers → নাম, NID, ঠিকানা, মোবাইল
 4. log_lookups এ audit রেকর্ড → PDF/Excel রিপোর্ট
```

### ঙ) ব্যাকআপ (প্রতি ৩ ঘণ্টা: 00,03,06,09,12,15,18,21)
```
backup:run --due (প্রতি ৫ মিনিটে দেখে; এই ঘরের ব্যাকআপ না হয়ে থাকলে চলে, তাই পিসি বন্ধ থাকলেও চালু হলে পুষিয়ে নেয়)
1. mysqldump → gzip → AES-256-CBC → ফাইল; সব stream এ, এনক্রিপ্ট না করা dump ডিস্কে পড়ে না
2. ফাইল: .env + storage/app/{private,public} → zip → encrypt। ৭ দিনে একবার সব, মাঝে শুধু বদলানো; কিছু না বদলালে বাদ
3. SHA-256 → backups টেবিল
4. rclone → gdrive:SmartISP365-Backup/YYYY-MM/DD/HH-MM-SS_*.enc, তারপর দুই পাশের MD5 মেলানো
   না গেলে লোকাল কপি থাকে, পরের রানে আবার চেষ্টা
5. মেয়াদ: Drive ৩০ দিন; লোকাল ৭ দিন (Drive এ না গিয়ে থাকলে ৩০ দিন)
   শেষ ব্যাকআপ ব্যর্থ হলে কিছু মোছে না; শেষ ২৪টা ডাটাবেস ব্যাকআপ সবসময় থাকে; দরকারি full ফাইল-ব্যাকআপ থাকে
6. ব্যর্থ হলে Telegram
সাপ্তাহিক backup:restore-test: শেষ ব্যাকআপ (Drive থেকে) <db>_restore_test এ খুলে গোনে, তারপর মুছে দেয়
```
- **Encryption ফরম্যাট:** `openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -md sha256` এর সাথে হুবহু এক, তাই অ্যাপ ছাড়াই খোলা যায়।
- **Key:** Studio থেকে সুপার এডমিন একবার তৈরি করেন (পাসওয়ার্ড দিয়ে)। `settings.backup.encryption_key` এ এনক্রিপ্টেড। Key না থাকলে ব্যাকআপ চলে না। বদলানোর সুযোগ নেই, যাতে সব ব্যাকআপ একই key তে খোলে।
- **যা dump এ ডাটা ছাড়া যায়:** `cache`, `cache_locks`, `sessions` (চলতি ব্যাকআপের lock রিস্টোর হলে পরেরটা আটকে যেত)।
- **রিস্টোর শুধু কমান্ড লাইনে** (`backup:restore`); ওয়েবে রাখা হয়নি। চলতি ডাটাবেসে করলে নাম টাইপ করতে হয় আর আগে একটা নিরাপত্তা কপি নেয়।
- **Drive scope** `drive.file`: অ্যাপ শুধু নিজের বানানো ফাইল দেখতে পায়। সংযোগের তথ্য `storage/app/rclone.conf` (git এ নেই, ওয়েব থেকে বন্ধ)।
- RADIUS এর টেবিল অ্যাপের ডাটাবেসেই, তাই ব্যাকআপে নিজেই থাকে।
- **API** (`/api/v1/studio/backups`): `GET /`, `GET status` (`backup.view`); `POST /`, `GET {id}/download` (`backup.manage`); `POST key`, `POST key/reveal` (সুপার এডমিন + পাসওয়ার্ড)।

### চ) সার্ভার হেলথ ও অ্যালার্ট
```
health:check (প্রতি ৫ মিনিট) → Probe মাপে → HealthMonitor বিচার করে → server_metrics
   → AlertCenter::raise()/resolve() → alerts → flush() → Telegram (এক বার্তায় সব নতুন খবর)
```
| চেক | সতর্কতা / জরুরি | কতবার পরপর |
|---|---|---|
| CPU | ৯০% / — | ৩ |
| RAM | ৯০% / ৯৭% | ৩ |
| ডিস্ক (অ্যাপ, ডাটাবেস, ব্যাকআপ যেখানে) | ৮০% / ৯০% | ১ |
| ওয়েব সার্ভার (`/up`) | — / সাড়া নেই | ২ |
| ডাটাবেস সংযোগ | ৮০% / ৯৫% | ১ |
| ইন্টারনেট | — / নেই | ২ |
| ঘড়ি (NTP) | ২ সে. / ৬০ সে. | ২ |
| আটকে থাকা queue | ৩০ মিনিট / — | ১ |
| ব্যর্থ কাজ (২৪ ঘণ্টা) | ১টি / — | ১ |
| ব্যাকআপ | — / ৪ ঘণ্টার বেশি পুরোনো | ১ |

সীমা `backend/config/monitoring.php` এ।
- **নতুন মডিউল থেকে অ্যালার্ট:** `AlertCenter::raise($key, $type, $severity, $message)`, ঠিক হলে `resolve($key)`। একই `key` এর একটাই খোলা অ্যালার্ট থাকে। রাউটার/OLT (ফেজ ৩, ৬) ও BTRC লগ (ফেজ ৪) এটাই ব্যবহার করবে। `health:check` প্রতি ৫ মিনিটে `flush()` করে।
- **বার্তা কখন যায়:** নতুন হলে, বেশি খারাপ হলে, ঠিক হলে; জরুরি অ্যালার্ট "দেখেছি" না চাপা পর্যন্ত ২৪ ঘণ্টা পরপর। নেট না থাকলে পরে যায়।
- **ডাটাবেস বন্ধ হলে** cache ও সেটিংসও পড়া যায় না। তখন `schedule:run` এর এরর থেকে `DatabaseWatch` ধরে; Telegram এর তথ্য নেয় `storage/app/telegram.enc` (এনক্রিপ্টেড) থেকে, অবস্থা রাখে `storage/framework/database-down.json` এ। ডাটাবেস ফিরলে `alerts` এ লেখা হয়।
- **সার্ভার বন্ধ হলে** নিজে জানাতে পারে না; চালু হওয়ার পর কতক্ষণ বন্ধ ছিল জানায়। সাথে সাথে জানতে বাইরের কোনো সার্ভিস (যেমন UptimeRobot) দিয়ে `/up` দেখতে হবে।
- **API:** `GET studio/health`, `GET studio/alerts`, `GET studio/alerts/active` (`health.view`); `POST studio/alerts/{id}/acknowledge`, `GET|PUT studio/telegram`, `POST studio/telegram/test`, `PUT studio/telegram/webhook` (`health.manage`); বটকে লেখা কমান্ডের জন্য `POST telegram/{token}` (লগিন ছাড়া, গোপন টোকেন — §৫ দেখুন)

### ছ) অনুমোদন (ধাপ ১, পরে অ্যাকাউন্টসেও)
```
কাজ সীমার বেশি → ApprovalService::request(type, amount, reason, payload, ref, customer) → approval_requests (pending) + audit
   → বিলিং → অনুমোদন পেজ (মেনুতে সংখ্যা: যে ধরনে সিদ্ধান্ত দিতে পারেন, নিজেরটা বাদে)
   → approve: row lock → TYPES[type].handler (যেমন BillingService::approveWaiver) → approved + audit
        handler 409 দিলে (যেমন বিল বদলে গেছে) সব ফেরত, অনুরোধ pending থাকে
   → reject (নোট বাধ্যতামূলক) / cancel (যিনি চেয়েছেন)
```
- নতুন ধরন যোগ: `ApprovalService::TYPES` এ `['permission' => ..., 'handler' => [Class, 'method']]`, i18n এ `approval.types.<type>`। ব্রাঞ্চ ইউজার শুধু নিজের ব্রাঞ্চের অনুরোধ দেখে।

### জ) টিকেট (ধাপ ৩)
```
টিকেট তৈরি (Studio / রিসেলার / পোর্টাল) → sla_due_at = এখন + সময় (ধরন বা অগ্রাধিকার) → event created
   → অ্যাসাইন (মাঠের স্টাফ / অফিস) → স্টাফ অ্যাপ "আজকের কাজ" → কাজ শুরু (in_progress) → কাজ শেষ (resolved, নোট বাধ্যতামূলক)
   → রেটিং (অফিস বসায়, বা পোর্টালে কাস্টমার নিজে) → auto_close_days পরে tickets:check নিজে বন্ধ করে (closed)
tickets:check (প্রতি ৫ মিনিট): চলমান টিকেটের sla_due_at পার → sla_breached_at + event
   → AlertCenter::raise("ticket.sla.{id}", বেশি/জরুরি = CRITICAL, বাকি WARNING) → বেল + Telegram
   → সমাধান/বন্ধ হলে, বা নতুন সময় এখনো বাকি থাকলে resolve
আবার খোলা (Studio / রিসেলার / পোর্টাল, নোট বাধ্যতামূলক) → রেটিং মুছে যায়, SLA সেই মুহূর্ত থেকে নতুন করে
খবর: কাস্টমার/রিসেলার কিছু করলে → যাকে দেওয়া তার বেল; অফিস কিছু করলে → রিসেলারের বেল; কাস্টমারকে SMS (টেমপ্লেট চালু থাকলে)
```

### ঝ) SMS ও নোটিফিকেশন (ধাপ ৪)
```
অটো বিল / পেমেন্ট / লাইন বন্ধ-চালু / টিকেট → CustomerNotifier → টেমপ্লেট + চলক → SmsService::send
   → notification_logs (queued) → SendSms (notifications কিউ) → গেটওয়ে → sent / failed (টেস্ট মোডে test)
ডেলিভারি রিপোর্ট: প্রোভাইডার → POST sms/dlr/{token} (পুশ)  অথবা  sms:delivery (প্রতি ১৫ মিনিট, গত ৩ দিনের সর্বোচ্চ ১০০টা sent) → প্রোভাইডারকে জিজ্ঞেস
   → SmsDelivery::apply → delivered (+ delivered_at) / failed ("ফোনে পৌঁছায়নি: কারণ") / pending (অপেক্ষা)
sms:reminders (রোজ 10:00): মেয়াদ শেষ হবে expiry_reminder_days (৩) দিনের মধ্যে, আর এই মেয়াদের রিমাইন্ডার যায়নি → SMS → expiry_reminded_for = মেয়াদের দিন
বাল্ক: preview (কতজন, নমুনা) → send → sms_batches + সব লগ queued → SendSmsBatch → প্রতিটা SendSms → done → পাঠানো ইউজারের বেল
OTP: পোর্টাল/প্রোফাইল → OtpService::send (মিনিটে ১টা, দিনে ১০টা) → hash রাখা, কোড সাথে সাথে SMS (লগে ঢাকা) → verify (৫ মিনিট, ৫ বার)
telegram:daily-summary (প্রতি ১৫ মিনিট): চালু + Telegram সেট + সময় পার + আজ যায়নি → সারাংশ পাঠায় → daily_summary_sent = আজ
```

### ঞ) ইনভেন্টরি (ধাপ ৬)
```
কেনা: PO (ordered) → মাল গ্রহণ (পুরো বা কিছু; সিরিয়াল/MAC) → StockService::add (গড় খরচ) + সাপ্লায়ার লেজারে পাওনা → পেমেন্ট → পাওনা কমে
      "বাকি মাল আসবে না" → যতটুকু এসেছে ততটুকুই পাওনা; কিছুই না এলে cancelled
টেকনিশিয়ান: অফিস → মাল দেওয়া (issue) → টেকনিশিয়ানের গুদাম → কাস্টমারের লাইনে খরচ (install; Studio বা স্টাফ অ্যাপ) → ডিভাইস হলে customer_devices
বিক্রি: স্টক থেকে বের → নগদ (paid) + বাকি (due) → বাকি থাকলে BillingService::manualInvoice (product) → কাস্টমার লেজার; ডিভাইস হলে customer_devices (sold)
       বাতিল: স্টক ফেরত + বিল বাতিল (বিলে টাকা জমা থাকলে বাতিল করা যায় না)
ভাড়া: customer_devices.ownership = rent → BillingService প্রতি মাসের বিলে rent লাইন
ফেরত: ডিভাইস → গুদামে (নষ্ট হলে ঢুকে সাথে সাথে damage) → জামানত ফেরতের চিহ্ন; হারালে lost
```

### ট) অ্যাকাউন্টস (ধাপ ৭)
```
অটো জার্নাল: বিল, পেমেন্ট, মওকুফ, রিসেলার, পারচেজ, স্টক, বিক্রি, জামানত, ভেন্ডর → লেনদেন commit এর পর AutoPoster → Journal (source unique, তাই একবারই)
             accounts:sync (১০ মিনিটে) বাদ পড়া এন্ট্রি তোলে; আটকে থাকলে অ্যালার্ট
নগদ: স্টাফ অ্যাপে নেওয়া → স্টাফের হাতে নগদ → অফিসে জমার খবর (pending) → অফিস গুনে গ্রহণ → অফিসের হিসাব
     Studio তে নেওয়া → মাধ্যম অনুযায়ী হিসাব (MoneyRouter) বা ফর্মে বাছা হিসাব
খরচ/জার্নাল: সীমার বেশি + accounts.approve নেই → pending → বিলিং → অনুমোদন → হিসাবে ওঠে
বাতিল: উল্টো এন্ট্রি; পুরোনোটা থাকে। হিসাব বন্ধের তারিখের ভেতরে হাতে লেখা যায় না, অটো এন্ট্রি পরের খোলা দিনে
মাস শেষে: accounts:monthly (১ তারিখ) → ডেডিকেটেড ক্লায়েন্টের ও মাসিক ভেন্ডরের আগের মাসের বিল
```

### ট২) মূসক / VAT (মডিউল `Accounts/`)
ভ্যাটের হার ও হিসাবের ধরন সেটিংস → বিলিং নিয়ম এ (`Billing/Support/BillingSettings::DEFAULTS`): `vat_percent` (লাইভে ১৫) ও `vat_mode` — `exclusive` (ডিফল্ট: ভ্যাট = (subtotal − discount) × হার, মোট টাকা বাড়ে) বা `inclusive` (দামের ভেতরেই ভ্যাট — `BillingService::exVat()` আইটেমের দাম ও ডিসকাউন্ট থেকে ভ্যাট আলাদা করে, মোট অপরিবর্তিত)। নতুন বিলেই কেবল কাজ করে; ডেডিকেটেড ক্লায়েন্টের নিজস্ব `vat_percent` আলাদা।
সেটিংস → কোম্পানি তে **BIN** দেওয়া থাকলেই পুরো মূসক ব্যবস্থা চালু; না থাকলে সব মূসক endpoint 409 + "BIN লাগে" বার্তা (`Support/Mushak.php` → `enabled()`, `bin()`, `seller()`)।
```
৬.৩ কর চালানপত্র: বিল তৈরির সাথে সাথেই চালান নম্বর বসে (BillingService ও DedicatedBilling → MushakService::issueQuietly)
                  নম্বর = অর্থবছর + ক্রম, যেমন 2627-00001; invoices ও dedicated_invoices দুই টেবিলের সর্বোচ্চ ধরে +১ (lockForUpdate, idempotent)
                  বিল বাতিল হলেও নম্বর থাকে (সিরিজে ফাঁক নয়) — চালানে ও পুস্তকে "বাতিল" দেখায়
                  পুরোনো বিলে: artisan mushak:backfill {--from=} {--limit=}
                  ছক: MushakView::challan() → frontend components/mushak/Challan63.jsx (বিল ও ডেডিকেটেড বিল দুটোতেই একই ছক)
৬.২ বিক্রয় হিসাব পুস্তক: MushakReports::sales('YYYY-MM') — মাসের সব বিল (সাধারণ + ডেডিকেটেড), ওপেনিং বিল বাদ
৬.১ ক্রয় হিসাব পুস্তক: MushakReports::purchases() — ভেন্ডর বিলের vat_amount = রেয়াতযোগ্য ভ্যাট; সরবরাহকারীর BIN ও চালান নম্বর সারিতে
৯.১ দাখিলপত্র: MushakReports::ret() — বিক্রয় ভ্যাট − ক্রয়ে রেয়াত = প্রদেয়; ঋণাত্মক হলে ০, বাকিটা পরের মাসে জের
API: GET /api/v1/studio/accounts/mushak/{sales|purchases|return}?month=YYYY-MM (can:accounts.view)
     GET|POST /api/v1/studio/billing/invoices/{invoice}/challan · GET /api/v1/studio/accounts/dedicated/invoices/{invoice}/challan
স্ক্রিন: হিসাব → মূসক (/studio/accounts/mushak) — তিন ট্যাব, মাস বাছাই, A4 প্রিন্ট → ব্রাউজারের Save as PDF
```

### ঠ) MikroTik (ধাপ ৮)
```
লেখা: কানেকশন/প্যাকেজ/স্ট্যাটাস বদল → RouterSync::listen → sync_status = pending → SyncRouter জব (network কিউ)
      → MikrotikDriver শুধু আলাদা ঘর বদলায় → synced / failed (কারণসহ)। "শুধু দেখা" রাউটারে লেখা হয় না (skipped)
প্রথমবার নেওয়া: রাউটারের পুরোনো ইউজারের লাইন কাটে না, হাতে দেওয়া ফিক্সড IP/MAC মোছে না (router_state এ আমাদের লেখা আলাদা রাখা হয়)
পড়া: network:poll → PollRouter → RouterPoller → network_sessions, service_usage_daily, is_online; ২ বার না পেলে অ্যালার্ট
সরাসরি (কিউ ছাড়া) শুধু ছোট পড়া: সংযোগ পরীক্ষা, interface, লাইভ গতি, অডিট
ইন্টারফেস গ্রাফ: প্রতি পোলে RouterTraffic::sample → router_interfaces (এখনকার গতি) + router_traffic_samples step=60
          → network:traffic-roll (রোজ 02:20) ৬০→৩০০→৩৬০০ জোড়া লাগায় (গড়/সর্বোচ্চ/সর্বনিম্ন আলাদা) ও মেয়াদ শেষ মোছে
          → GET graph-interfaces (তালিকা), GET graph/{interface}?from&to (সময় অনুযায়ী ধাপ বাছে), PUT graph/{interface}/watch
          গ্রাফের তথ্য আনতে না পারলে বাকি পোলিং থামে না (আলাদা try/catch + report)
রাউটারে আমাদের জিনিসের চিহ্ন: profile `sisp-<package>`, comment `sisp:<service id> <code>`, তালিকা `sisp-unpaid` / `sisp-blocked`
Firewall rule নিজে থেকে বসে না; স্ক্রিপ্ট দেখানো হয়, এডমিন চালান
টেস্ট: FakeRouter (মেমোরিতে), router-simulator.php (TCP: `php tests/Support/router-simulator.php 18728 data.json`)
```

**Hotspot সেটআপ ও Public IP ছাড়া রাউটার (ধাপ ১৬)**
```
Studio → POST studio/network/routers/{id}/hotspot-setup {wan, port, network}
       → RouterSetup::install (পুরো .rsc) + command (এক লাইন: /tool fetch …/router/setup/{token}, /import, ফাইল মোছা) + remove
রাউটার → GET router/setup/{token} (৬০ মিনিট, cache এ encrypted) → যাচাই (STOP হলে কিছু বদলায় না) → ব্যাকআপ → IP, DHCP, NAT, walled garden, Hotspot
       → GET router/hotspot/{id}/{file} (লগিন পেজের ফাইল, HotspotPages)
link = pull: রাউটারের scheduler ১০ সেকেন্ডে → POST router/pull {key, ack, on, u, …} → RouterPull
       উত্তর শুধু তথ্যের সারি: a|id|code|profile|rate|uptime|bytes|server বা d|id|code (এক বারে ২০টা); পরের বার ack = a12,d13,e14
       মিনিটে একবার কারা চালু ও কত কোড আছে (u); কম থাকলে (রাউটার রিসেট) সব আবার পাঠানো হয়
       সাথে ইন্টারফেসের কাউন্টার (if = নাম,ধরন,rx,tx,বন্ধ,চালু;… সর্বোচ্চ ৪০টা) → RouterTraffic::store, তাই pull রাউটারেও RX/TX গ্রাফ
```
- উত্তরে কোনো কমান্ড থাকে না, তাই সার্ভার থেকে রাউটারে যা খুশি চালানো যায় না। `pull_key` রাউটারের নিজের, ডাটাবেসে encrypted ও খোঁজার জন্য hash; limiter `router` (মিনিটে ২৪০)
- pull রাউটারে শুধু Hotspot ভাউচার; `RouterConnector` সেখানে সংযোগই করে না, PPPoE/DHCP কানেকশন skipped
- pull রাউটারের ইন্টারফেস গ্রাফে লিংক স্পিড (`speed_mbps`) ও comment থাকে না — রাউটার শুধু কাউন্টার পাঠায়; গতি হিসাব ও ধাপ জোড়া পোলিংয়ের মতোই
- আমাদের বসানো সবকিছুর নাম বা comment `sisp-hotspot`: আবার চালালে দুবার বসে না, আলাদা মোছা যায়
- রাউটারের `/tool fetch` HTTPS সার্টিফিকেট যাচাই করে না (RouterOS এ CA আগে থেকে থাকে না)
- লগিন পেজ `Network/Resources/hotspot/`: বাইরের কোনো ফাইল লাগে না; CHAP এর md5 নিজের ভেতরে; লিংকে `#code=` থাকলে নিজে লগিন

**FreeRADIUS (ফেজ ৩ এর বাকি; ঐচ্ছিক)**
```
routers.auth = local | radius (শুধু PPPoE ও Hotspot; DHCP/Static সব সময় API দিয়ে)
SyncRouter → MikrotikDriver::radius() → RadiusStore (radcheck, radreply) → রাউটারের একই নামের ইউজার মোছা
  আগে দেখা হয়: রাউটারে RADIUS চালু কি না, আর মোছার আগে সার্ভার সাড়া দেয় কি না (RadiusServer, Status-Server); না হলে failed, লাইন যেমন ছিল থাকে
বন্ধ = Auth-Type Reject + লাইন কাটা; "বিল বকেয়া" = sisp-unpaid তালিকা + 512k; গতি বদল = লাইন কেটে আবার কানেক্ট
radius:sync (প্রতি মিনিট): radacct → SessionCorrelator → network_sessions; সার্ভার বন্ধ হলে অ্যালার্ট radius:down; ৩০ দিনের পুরোনো সারি মোছা
রাউটার যোগ/বদল → `nas` → radius.sh এর cron FreeRADIUS restart করে (nas শুধু চালুর সময় পড়া হয়)
```
- **পাসওয়ার্ড:** PPPoE NT hash এ (তাই CHAP চলে না, MS-CHAP/PAP চলে); Hotspot ও ভাউচার খোলা, কারণ Hotspot CHAP এ আসল পাসওয়ার্ড লাগে; `nas.secret` ও খোলা (FreeRADIUS নিজে পড়ে)। এই টেবিল শুধু অ্যাপ ও `smartisp_radius` ইউজার পড়তে পারে। লগিনের চেষ্টার পাসওয়ার্ড রাখা হয় না
- **.env:** `RADIUS_STATUS_SECRET` (radius.sh বসায়)। না থাকলে Studio তে RADIUS বাছা যায় না
- **IP–MAC binding (`network.arp_lock`):** Static কানেকশনের IP ও MAC `/ip/arp` এ স্থির সারি। এমন সারি ডিভাইস বন্ধ থাকলেও "complete" দেখায়, তাই এগুলোর অনলাইন ঠিক হয় queue এর কাউন্টার শেষ কয়েক মিনিটে (কমপক্ষে ৫) বেড়েছে কি না দেখে

### ড) OLT, ONU ও switch (ধাপ ৯)
```
devices:traps (ঐচ্ছিক, UDP 1162) → চেনা ডিভাইসের trap এলে সাথে সাথে ↓
devices:poll → PollDevice জব (network কিউ) → DevicePoller (সংযোগ, পোর্ট) → OnuPoller → OnuReader (প্রোফাইল অনুযায়ী পড়ে) → OnuLinker
নতুন ব্র্যান্ড: OnuProfiles এ এক এন্ট্রি (index এর ধরন, প্রতি তথ্যের OID, গুণ/যোগ, নম্বরের মানে); কোডের আর কোথাও বদল লাগে না
সরাসরি (কিউ ছাড়া) শুধু ছোট পড়া: পরীক্ষা, এক ONU মাপা, পোর্টের লাইভ গতি, MAC, probe, walk, ping
লেখা একটাই: ONU রিবুট (RebootOnu জব, write_community লাগে)
অ্যালার্ট: device:offline (২ বার না পেলে) · pon:down · onu:signal (প্রতি OLT এ একটা) · port:down (নজরে রাখা) · onu:reboot
টেস্ট: FakeSnmp (মেমোরিতে), snmp-simulator.php (UDP: `php tests/Support/snmp-simulator.php 16101 data.json live`)
```

**ONU authorize / deregister / VLAN — OLT এর কমান্ড লাইন (2027-01-02)**
```
কেন SNMP নয়: পড়া (পোর্ট, ONU, সিগন্যাল) SNMP তেই হয়, কিন্তু নতুন ONU বসানো (authorize),
  সরানো (deregister) ও VLAN/profile বসানো প্রায় কোনো OLT এ SNMP দিয়ে লেখা যায় না —
  নির্মাতারা এগুলো শুধু কমান্ড লাইনে (CLI) রাখে। তাই লেখার এই কাজগুলোর জন্য আলাদা CLI স্তর।
কেন Telnet: বাংলাদেশে ব্যবহৃত EPON/GPON OLT গুলোতে (VSOL, BDCOM, C-Data) বেশিরভাগ সময়
  শুধু Telnet খোলা থাকে; SSH এর জন্য নতুন লাইব্রেরি লাগত। তাই সাধারণ সকেটে Telnet
  (`Services/Cli/TelnetClient`) — নতুন কোনো dependency নেই, Telnet এর IAC আলোচনায়
  সবসময় "পারব না" বলা হয়, তাই OLT সাধারণ লাইন মোডেই কথা বলে।

স্তর:
  Support/OnuCommands   → ব্র্যান্ডভিত্তিক কমান্ড টেমপ্লেট: vsol/cdata (EPON ও GPON),
                          bdcom EPON, bdcom GPON, huawei (GPON/EPON), zte GPON, custom (খালি)।
                          ঘর: {slot} {pon} {onu} {sn} {mac} {name} {vlan} {profile} {pon_if}
  Services/Cli/         → TelnetClient (সকেট), CliSession (interface), CliConnector (ডিভাইসের
                          তথ্য দিয়ে সংযোগ; টেস্টে নকল বসানো যায়), CliException
  Services/OnuCli       → লগিন (user → password, দরকার হলে enable পাসওয়ার্ড) → কমান্ড পাঠানো
                          → OLT যা লিখেছে তা (transcript, শেষ ৪০০০ অক্ষর) ফেরত
                          check()   = OLT নিষ্ক্রিয় / লগিন নেই / কমান্ড বসানো নেই / ঘর বাকি
                          rejected() = OLT কমান্ড নেয়নি বুঝতে (`% …`, invalid input ইত্যাদি)
  Jobs/RunOnuCommand    → queue `network`, $tries = 1, ১০ মিনিটের পুরোনো অনুরোধ বাতিল;
                          ফল ১ ঘণ্টা cache এ (`olt.cli.{device_id}`);
                          ব্যর্থ হলে অ্যালার্ট `onu_command_failed` (AlertCenter এর `olt` ভাগ,
                          NOC এর NETWORK_ALERTS এও আছে)

নিরাপত্তা:
  - Telnet লগিন `network_devices.cli` এ encrypted array ({host, port, user, password, enable});
    মডেলে $hidden, API তে পাসওয়ার্ড কখনো ফেরত যায় না (শুধু host/port/user/has_password/has_enable)
  - OnuCommands::safe() — প্রতিটা ঘর থেকে `[^A-Za-z0-9 ._:/-]` বাদ, ৬৪ অক্ষরে কাটা
    (একটা ঘরে অন্য কমান্ড লিখে পাঠানো ঠেকাতে)
  - পাঠানোর আগে preview: `preview=true` দিলে কোনো সংযোগ হয় না, শুধু কমান্ডগুলো দেখায়
  - কমান্ড সবসময় Queue Job এ (HTTP অনুরোধ OLT এর জন্য বসে থাকে না), throttle:sensitive
  - permission: পাঠাতে `network.manage`, শুধু ফল দেখতে `network.view`; অডিট `onu_command`
  - কমান্ডগুলো নির্মাতার ডক থেকে নেওয়া, আসল OLT তে যাচাই হয়নি — তাই প্রতি OLT এ নিজের
    কমান্ড বসানো যায় (`network_devices.cli_commands`) এবং পাঠানোর আগে preview দেখা যায়

API (Studio):
  GET  network/device-commands                  → ব্র্যান্ডের নমুনা কমান্ড ও কোন কাজে কোন ঘর
  POST network/devices/{device}/onu-command     → action (authorize / deregister / vlan) + ঘর
                                                  + ঐচ্ছিক onu_id; preview=true হলে শুধু দেখায়
  GET  network/devices/{device}/onu-command     → শেষবারের ফল: commands, transcript, error
  ডিভাইসের response এ নতুন: can_command, cli (পাসওয়ার্ড ছাড়া), cli_commands

টেস্ট: FakeCli (`tests/Support/FakeCli.php`) — সকেটের বদলে মেমোরিতে; `tests/Feature/OltCliTest.php`
```

### ঢ) মাঠের কাজ (ধাপ ১১)
```
আবেদন: new → survey → approved (কাস্টমার তৈরি) → installing → completed | rejected
কাজ:   open → in_progress ("পৌঁছেছি") → completed | cancelled; "করা যায়নি" হলে আবার open, failed_visits +1
সার্ভে শেষ → আবেদনে ফল; লাইন বসানো শেষ → আবেদন completed; মেরামত শেষ → টিকেট resolved (সেটিংস)
মালামাল: DeviceService::install (কর্মীর হাতের গুদাম → কাস্টমার), work_order_id সহ
OTP: আসল SMS চালু ও সেটিংসে থাকলেই লাগে; কারণ লিখে বাদ দেওয়া যায় (অফিস দেখে)
সমস্যার খবর: কাস্টমারের তালিকা খোলার সময় জমা হয় → পোর্টাল হোমে দেখায় → BulkSms (ইচ্ছা হলে)
জায়গা: Core/Support/Location (এলাকা→জোন→ব্রাঞ্চ মেলানো, ব্রাঞ্চ একটাই হলে সেটাই, দূরত্ব)
```

### ণ) ফাইবারের রাস্তা (ধাপ ১২)
```
FiberGraph: সব জোড়া মেমোরিতে → svc থেকে PON পর্যন্ত হেঁটে যাওয়া; end = pon | open (মাঝে জোড়া নেই) | loop | none
হিসাবের সিগন্যাল = PON এর আলো − (ফাইবার ০.৩৫ dB/কিমি + জোড়া ০.১ dB + স্প্লিটার ৩.৭–২০.৫ dB); সেটিংস থেকে বদলায়
কারা আক্রান্ত = যাদের রাস্তা জিনিসটার উপর দিয়ে যায় → Outage scope_type=map
অবস্থা: রাউটারের অনলাইন আগে, না থাকলে ONU এর status
ক্যাবল ভাগ: নতুন কোরগুলো একই নম্বরে জোড়া থাকে, তাই কারও লাইন কাটে না
```

### ত) বেতন (ধাপ ১৩)
1. `PayrollService::build(month)` সব ব্রাঞ্চের কর্মচারীর খসড়া বানায়; আবার চাপলে একই খসড়া নতুন করে হিসাব হয়। হিসাবে কিছু ওঠে না।
2. `approve`: ব্রাঞ্চ ধরে জার্নাল (`payroll:{run}:{branch}`): বেতন খরচ ↑, "বেতন দেওয়া বাকি" ↑, "কর্মচারীর অগ্রিম" ↓। কর্মচারীরা খবর পান।
3. `pay`: বাছা টাকার হিসাব থেকে (`payslip:{id}:{pay_no}`); `unpay` উল্টো এন্ট্রি করে, আবার দিলে `pay_no` বাড়ে।
4. `cancel`: কাউকে টাকা দেওয়া না হলে পুরো তালিকা উল্টো হয়, অগ্রিম আগের জায়গায় ফেরে, একই মাসে নতুন তালিকা করা যায়।
- কর্মচারীর স্টেটমেন্ট আলাদা টেবিল থেকে নয়, জার্নাল লাইনের পক্ষ `employee` থেকে।
- হাজিরা (`AttendanceService`): দিনের প্রথম সময় ঢোকা, শেষ সময় বের হওয়া; হাতে ঠিক করা দিন মেশিনের ফাইলে বদলায় না। API: `/studio/hrm/*`, নিজের জন্য `/{studio|staff}/me/hr`।

---

### ত২) রিসাইকেল বিন (`Core/Services/Trash.php`)
- `Trash::listen()` `TYPES` এর মডেলের `deleted` ইভেন্ট ধরে মোছার আগের মান এনক্রিপ্ট করে `trash_items` এ রাখে; নতুন ধরন যোগ করতে শুধু `TYPES` এ একটা লাইন
- মোছার আগে unique মান খালি করলে (ইউজারনেম, মোবাইল, কোড) বা সাথে অন্য কিছু মুছলে কন্ট্রোলার transaction এর শুরুতে `Trash::put($row, $with)` ডাকে
- ফেরত আনা: মান আবার বসে; নাম বা নম্বর অন্য কেউ নিয়ে নিলে ইউজারনেম ও IP ফাঁকা থাকে, বাকিগুলোয় কারণসহ আটকায়। কানেকশন ফিরলে রাউটারে আবার পাঠানো হয়
- বিল, পেমেন্ট, ভাউচার মোছা যায় না, তাই বিনে নেই

### ত৩) বিলের লিংক (`Billing/Services/BillLink.php`)
- টোকেন = `i|p` + আইডি (base36) + `-` + HMAC-SHA256 (`APP_KEY`) এর ১৬ অক্ষর; ডাটাবেসে কিছু রাখা হয় না। `APP_KEY` বদলালে পুরোনো লিংক অচল

### থ) ডেমো তথ্য (মডিউল `Demo/`)
```
php artisan demo:seed [--months=6] [--password=]
  শেষ id গুলো লেখা (settings `demo.manifest`) → DemoWorld: পুরোনো তারিখ থেকে আজ পর্যন্ত ঘড়ি ধরে Parts/* এর কাজ
  → আসল সার্ভিস দিয়ে বিল, পেমেন্ট, রিসেলার, স্টক, বেতন, টিকেট, আবেদন …; তাই সব হিসাব মেলে → শেষ id আবার লেখা
  মাঝপথে ভুল হলে নিজেই মুছে আগের অবস্থায় ফেরে; একজনও আসল কাস্টমার থাকলে চলে না
php artisan demo:clear [--force]
  মাঝের সব সারি + ডেমো কাস্টমার/ডিভাইসের নামে পরে হওয়া সারি ও জার্নাল + ফাইল মোছা, সেটিংস ফেরত
```
- **নিজের তথ্য থাকে:** ডেমোর পরে যোগ করা কাস্টমার, বিল ইত্যাদি মোছা হয় না; সেগুলো কোনো ডেমো প্যাকেজ, এলাকা, প্রোডাক্ট, রাউটার ব্যবহার করলে ওই জিনিসও থেকে যায়। মোছার আগে সংখ্যা দেখিয়ে জিজ্ঞেস করে
- **বাইরে কিছু যায় না:** ডেমো ডিভাইসের IP `192.0.2.x`, মোবাইল `01300000xxx`, ইমেইল `@example.com`। `RouterConnector` ও `SnmpConnector` এই IP তে সংযোগ করে না, poller শুধু "এইমাত্র দেখা" লেখে (`DemoDevices`), `SmsService` এই নম্বরে আসল SMS পাঠায় না, অ্যালার্ট Telegram/ইমেইলে যায় না
- **নতুন টেবিল বা মডিউল হলে** `Parts/` এ তথ্য যোগ করতে হবে; `DemoTest` ফাঁকা টেবিল ধরে ফেলে। অন্য টেবিলের id রাখা nullable কলাম যেটার মালিক গেলে সারিও যাবে, তা `DemoCleaner::OWNED` এ
- ব্যাকআপের তালিকা ও সার্ভার হেলথে ডেমো নেই, কারণ সেগুলো আসল সার্ভারের অবস্থা দেখায়
- `AutoPoster::holding()`: ডেমোতে জার্নাল আলাদা commit না করে একসাথে লেখা

## ৮. BTRC লগ সিস্টেম (ধাপ ১০ ✔, মডিউল `Btrc/`)

```
MikroTik ── syslog UDP 5140 ──┐
OLT/Switch ── syslog ─────────┤→ php artisan logs:listen (Collector) → LogStore (MySQL বা ClickHouse)
MikroTik ── IPFIX UDP 2055 ───┘        └ PPPoE/Hotspot/DHCP এর লগ → SessionCorrelator → network_sessions
```
- **কালেক্টর:** একটাই PHP প্রসেস (`Services/Collector`); rsyslog বা goflow2 লাগে না। Windows এ `deploy/windows/install-log-collector.ps1`, Ubuntu তে Supervisor। শুরুতে বন্ধ; Studio → BTRC লগ → লগ সোর্স → সেটিংস থেকে চালু
- তালিকায় নেই এমন IP এর লগ নেওয়া হয় না, তবে "অচেনা IP" তে দেখায়। ডিভাইসের ঘড়ি ভুল হলে সময় সার্ভারের সাথে মেলানো হয়
- **স্টোর:** `LogStore` interface → `DatabaseStore` (ডিফল্ট), `ClickHouseStore`। নতুন স্টোরে গেলে পুরোনো দিনের আর্কাইভ ফাইল থাকে
- **রাউটারের সেটিংস:** `ConfigureLogSource` কিউ জব শুধু "নিয়ন্ত্রণ" মোডের রাউটারে লেখে (নাম `sisplog`)। **NAT Port Block এর firewall নিয়ম কখনো নিজে পাঠানো হয় না**, শুধু স্ক্রিপ্ট
- **খোঁজা (`LookupService`):** ১) সেই সময় চালু NAT Port Block → private IP; ২) না হলে NAT লগ; ৩) না হলে IP সরাসরি কারও কাছে ছিল কি না → `network_sessions`/`ip_assignments` → কাস্টমার
- **নিরাপত্তা:** `btrc` middleware (শুধু সব ব্রাঞ্চের ইউজার), `btrc:unlock` (খোঁজার আগে আবার 2FA কোড, ১৫ মিনিট; না থাকলে 423 `errors.unlock`), রেফারেন্স ও কারণ বাধ্যতামূলক, ফল `log_lookups` এ encrypted। NID দেখতে `kyc.view` ও লাগে
- **আর্কাইভ:** রোজ 00:20 এ আগের দিনের তিনটা `.csv.gz` (session, nat, syslog) → SHA-256 → আগের দিনের সাথে চেইন → read-only → ইচ্ছা হলে অন্য ডিস্ক/NAS এ কপি। ডাটাবেসে `hot_days` (৯০), ফাইল `archive_days` (৩৬৫)
- **অ্যালার্ট (`btrc_log`):** কালেক্টর বন্ধ, NAT লগ ১০ মিনিট নেই, লগ হারানো, আর্কাইভ বা কপি হয়নি, ফাইল বদলেছে, ডিস্কে জায়গা কম

| API (`studio/btrc/`) | অনুমতি |
|---|---|
| `sources · storage · archives · month · settings · nat-plans(/{id}/blocks)` | `btrc.view` |
| `unlock · lookups` · (2FA কোডের পর) `lookup/ip · lookup/customer · lookups/{id}(/export) · syslog` | `btrc.search` |
| `POST/PUT/DELETE sources · nat-plans(/{id}/activate·stop·script) · settings · archives/verify · archives/{id}/download` | `btrc.manage` |

---

## ৯. Scheduler তালিকা

OS থেকে প্রতি মিনিটে `php artisan schedule:run` চলে (Windows: `deploy/windows/install-scheduler.ps1`, Linux: cron)। তালিকা `backend/routes/console.php` এ। Queue ও এখান থেকেই চলে (`queue:work --stop-when-empty`), তাই কাজ শুরু হতে ১ মিনিট পর্যন্ত লাগতে পারে; ফেজ ৩ এর আগে আলাদা worker লাগবে। SMS এর worker আলাদা (`--queue=notifications`), যাতে লম্বা ব্যাকআপের পেছনে SMS আটকে না থাকে। `DB_QUEUE_RETRY_AFTER` ৩ ঘণ্টা, যাতে লম্বা কাজ দুবার না চলে।

| কাজ | সময় |
|---|---|
| Backup to Google Drive | প্রতি ৩ ঘণ্টা (00,03,…,21) |
| Backup retention cleanup | প্রতি ব্যাকআপের পর |
| Backup restore test | সাপ্তাহিক (শুক্রবার 04:00) |
| Generate invoices + check expiry / suspend (`billing:run`) ✔ | প্রতি ঘণ্টার ৫ মিনিটে |
| মেয়াদ শেষের রিমাইন্ডার SMS (`sms:reminders`) ✔ | দৈনিক 10:00 |
| SMS ফোনে পৌঁছেছে কি না (`sms:delivery`) ✔ | প্রতি ১৫ মিনিট |
| রেফারেলের পাওনা পুরস্কার বিলে বসানো (`referrals:apply`) ✔ | দৈনিক 01:20 |
| অনলাইন পেমেন্ট যাচাই ও ২৪ ঘণ্টা পর মেয়াদ শেষ (`payments:verify`) ✔ | প্রতি ৫ মিনিট |
| বাদ পড়া জার্নাল তোলা (`accounts:sync`) ✔ | প্রতি ১০ মিনিট |
| ডেডিকেটেড ও মাসিক ভেন্ডর বিল (`accounts:monthly`) ✔ | দৈনিক 01:30 (মাসের বিল একবারই হয়) |
| রাউটার: অনলাইন তালিকা, স্বাস্থ্য, ব্যবহার, ভাউচারের মেয়াদ (`network:poll`) ✔ | প্রতি মিনিটে চলে, সেটিংস অনুযায়ী ২ ও ৫ মিনিট পরপর পড়ে |
| RADIUS এর হিসাব থেকে সেশন, সার্ভার চালু কি না (`radius:sync`) ✔ | প্রতি মিনিট |
| ইন্টারফেস গ্রাফ জোড়া লাগানো ও পুরোনো মোছা (`network:traffic-roll`) ✔ | দৈনিক 02:20 |
| রাউটারের queue worker (`network`) ✔ | প্রতি মিনিট |
| OLT ও switch: সংযোগ, পোর্ট, ONU ও সিগন্যাল (`devices:poll`) ✔ | প্রতি মিনিটে চলে, সেটিংস অনুযায়ী ৫ ও ১৫ মিনিট পরপর পড়ে |
| পুরোনো সিগন্যাল ও সরানো ONU মোছা (`devices:prune`) ✔ | দৈনিক 02:40 |
| BTRC লগ আসছে কি না ও ডিস্কের জায়গা (`logs:check`) ✔ | প্রতি ৫ মিনিট |
| আগের দিনের লগের আর্কাইভ, hash ও মেয়াদ শেষ মোছা (`logs:archive`) ✔ | দৈনিক 00:20 |
| আর্কাইভের সব ফাইল যাচাই (`logs:verify`) ✔ | সাপ্তাহিক (শনিবার 05:00) |
| Server health check | প্রতি ৫ মিনিট |
| টিকেটের SLA অ্যালার্ট + সমাধান হওয়া টিকেট নিজে বন্ধ (`tickets:check`) ✔ | প্রতি ৫ মিনিট |
| NOC গ্রাফের মাপ (`noc:sample`) ✔ | প্রতি ৫ মিনিট; ৩০ দিন থাকে |
| রিসাইকেল বিনের ৯০ দিনের পুরোনো জিনিস বাদ (`trash:prune`) ✔ | দৈনিক 03:10 |
| মালিকের দৈনিক সারাংশ Telegram এ (`telegram:daily-summary`; সেটিংসের সময় পার হলে দিনে একবার, ডিফল্ট 21:00) ✔ | প্রতি ১৫ মিনিট |
| SMS এর queue worker (`queue:work --queue=notifications --stop-when-empty`) ✔ | প্রতি মিনিট |

## ১০. Queue তালিকা
`default`, `network`, `billing`, `payments`, `notifications`, `logs`, `backup` (এখন চালু: `network` — রাউটার ✔, `notifications` — SMS ও মোবাইল অ্যাপের push ✔, `backup`, `default`)

---

## ১১. নিরাপত্তা

- 2FA (TOTP) — **ডিফল্টে বাধ্যতামূলক নয়**, যে চায় সে Studio → প্রোফাইল → "দুই ধাপের যাচাই" থেকে নিজে চালু করে ✔
  - নিয়ম `config/auth.php` → `two_factor`: `mandatory` (`.env` এ `TWO_FACTOR_MANDATORY`, **ডিফল্ট false**) ও `roles` (Super Admin, Admin, Accountant, Log Officer) — `mandatory=true` দিলেই কেবল ওই রোলে বাধ্যতামূলক হয়
  - `User::requiresTwoFactor()` / `needsTwoFactorSetup()`; 2FA চালু না থাকলে `EnsurePanel` Studio এর `api/v1/studio/auth/*` ছাড়া সব রিকোয়েস্টে 403 `code: two_factor_setup_required` দেয়
  - এই রোল 2FA বন্ধ করতে পারে না (409); `UserResource` এ `two_factor_mandatory`
  - রিকভারি: অন্য এডমিন ইউজার পেজ থেকে রিসেট, অথবা সার্ভারে `php artisan user:reset-two-factor <মোবাইল/ইমেইল>` (নিশ্চিত করতে হয়, audit log এ `two_factor_reset`)
- Rate limiting (login, OTP, payment, public API) — `public` মিনিটে ৬০/IP (একই NAT এর পেছনে অনেক কাস্টমার), `pay-status` ২৪০, `device` ১২০, `sensitive` ১০
- OTP (ধাপ ৪): ৬ অঙ্ক, ডাটাবেসে শুধু HMAC hash, ৫ মিনিট, ৫ বার ভুল হলে বাতিল, নতুন কোড চাইলে আগেরটা বাতিল; SMS লগে কোড ঢাকা (******); পোর্টালে নম্বর ঢেকে দেখায়
- SMS প্রোভাইডারের API key এনক্রিপ্টেড; নিজের URL শুধু http/https
- ডিভাইস ক্রেডেনশিয়াল, NID, ব্যাকআপ — encrypted
- Audit log — সব write অপারেশন, লগ সার্চ, রিস্টোর
- Role-based + branch-based অ্যাক্সেস
- অনলাইন পেমেন্ট (ধাপ ৫): callback/IPN এর কথা বিশ্বাস না করে সবসময় গেটওয়ের API তে আবার যাচাই (bKash execute/query, Nagad verify, SSLCommerz validation API); অঙ্ক ও TrxID মেলানো, একই TrxID দুবার নয়; গেটওয়ের গোপন তথ্য এনক্রিপ্টেড; ফেরার ঠিকানা শুধু নিজের host
- পার্সোনাল ইনবক্সের ফোন: আলাদা টোকেন (sha256 রাখা, একবারই দেখায়, audit log এ ঢাকা); অফিসিয়াল প্রেরক ছাড়া SMS "সন্দেহজনক"; শুরুতে সব হাতে অনুমোদন
- ⚠ এখন HTTP তে public IP দিয়ে চলে — টোকেন ও পেমেন্টের তথ্য এনক্রিপ্ট না হয়ে যায়; আসল পেমেন্টের আগে ডোমেইন ও HTTPS (ধাপ ১৪ এর আগেই দরকার হলে আগে)
- **পুরো কোম্পানির সেটিংস** (API টোকেন, পেমেন্ট গেটওয়ে, SMS ইনবক্সের ফোন) বদলাতে অনুমতির সাথে `User::seesWholeCompany()` লাগে; নতুন এমন সেটিংসেও এটা দিতে হবে
- **পোর্টালের সেশন:** `Customer::setPortalPassword()` দিয়েই পাসওয়ার্ড বদলাতে হবে; `EnsurePanel` সেশনের `portal_mark` মিলিয়ে পুরোনো লগিন শেষ করে। স্টাফ ও Studio তে একই কাজ Sanctum `AuthenticateSession` করে
- `APP_ENV=production` এ sandbox গেটওয়ে `GatewaySettings::available()` এ আসে না; গেটওয়ে অঙ্ক না জানালে পেমেন্ট যাচাইয়ের অপেক্ষায় থাকে
- ব্যাকআপ encryption key সার্ভারের বাইরে নিরাপদে সংরক্ষণ
