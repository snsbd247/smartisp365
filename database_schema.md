# Smart ISP 365 — Database Schema

সর্বশেষ আপডেট: 2027-01-01 · ভার্সন: v3.4 (Core, Backup, অ্যালার্ট এবং ✔ চিহ্নিত টেবিলের migration হয়েছে; বাকিগুলো খসড়া, যে ধাপে বানানো হবে তখন চূড়ান্ত হবে)

---

## ০. কনভেনশন

- ডাটাবেস: `smartisp` (অ্যাপ ও FreeRADIUS এর টেবিল, MySQL 8, utf8mb4), `smartisp_logs` (ClickHouse)
- প্রাইমারি কী: `id BIGINT UNSIGNED AUTO_INCREMENT`
- সব টেবিলে `created_at`, `updated_at`; প্রয়োজনমতো `deleted_at` (soft delete) — নিচে **[SD]** চিহ্ন
- টাকা: `DECIMAL(12,2)`
- Enum: VARCHAR + PHP Enum (DB enum নয়, যাতে পরিবর্তন সহজ হয়)
- এনক্রিপ্টেড ফিল্ড: **[ENC]** (Laravel `encrypted` cast, TEXT কলাম)
- Branch-scoped টেবিলে `branch_id` (Global Scope দিয়ে ফিল্টার)
- `created_by`, `updated_by` → `users.id` (যেখানে দরকার)

---

## ১. Core

### users [SD]
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| branch_id | bigint null | null = সব branch |
| name | varchar(100) | |
| email | varchar(150) unique null | |
| mobile | varchar(20) unique | |
| password | varchar(255) | |
| two_factor_secret | text null [ENC] | TOTP |
| two_factor_enabled | bool | |
| employee_id | bigint null | → employees |
| status | varchar(20) | active / inactive |
| last_login_at, last_login_ip | | |

### roles / permissions / model_has_roles / model_has_permissions / role_has_permissions
spatie/laravel-permission এর স্ট্যান্ডার্ড টেবিল।
**অতিরিক্ত কলাম:** `roles.panel` varchar(20) — `studio` / `staff` / `reseller` (কোন লগিন প্যানেলে ঢুকতে পারবে)

| রোল | panel |
|---|---|
| `super_admin`, `admin`, `manager`, `accountant`, `support`, `log_officer` | studio |
| `technician`, `collector`, `field_staff` | staff |
| `reseller` | reseller |

**অনুমতি** (`permissions.name`): `settings.view`, `settings.manage`, `branches.view`, `branches.manage`, `users.view`, `users.manage`, `audit.view`।
ডিফল্ট: admin = সব · manager = settings.view, branches.*, users.view · accountant ও support = branches.view। পরে Studio থেকে বদলানো যায়।

ইউজার মুছলে (soft delete) `mobile` ও `email` null হয়ে যায়, যাতে একই নম্বর আবার ব্যবহার করা যায়; আগের মান audit_logs এ থাকে।

কাস্টমাররা `users` টেবিলে নয়, `customers` টেবিল থেকে লগিন করে (guard `customer`)।

### branches (POP)
id, code, name, address, lat, lng, phone, status

### zones
id, branch_id, name, status

### areas
id, zone_id, parent_id (null = মূল এলাকা, অন্যথা সাব-এলাকা; এক স্তরই), name, is_coverage (website কভারেজে দেখাবে), status

### settings
id, group (company/billing/sms/payment/backup/btrc/...), key, value (json), is_encrypted
unique(group, key)
`company` গ্রুপের key: name, tagline, phone, hotline, email, whatsapp, address, website_url, facebook_url, btrc_license, bin, logo_path, form_terms (কাস্টমার ফর্মের শর্তাবলি, প্রতি লাইনে একটা; পাবলিক API তে যায় না)
`billing` গ্রুপের key: `Billing/Support/BillingSettings::DEFAULTS` এ (auto_invoice, invoice_days_before, auto_suspend, new_connection_days, first_bill, renew_from, vat_percent, vat_mode (exclusive/inclusive), waiver_approval_above, temp_extend_max_days)
`tickets` গ্রুপের key (ধাপ ৩): `Support/Services/TicketSettings::DEFAULTS` এ — sla_urgent ২, sla_high ৬, sla_medium ২৪, sla_low ৭২ (ঘণ্টা), auto_close_days ৩ (০ = নিজে বন্ধ হবে না)
`website` গ্রুপের key (ধাপ ১৪): `Cms/Support/SiteSettings::DEFAULTS` এ — content (সাইটের সব লেখা, ছবি ও রং: `{ভাষা: {অংশ: {ঘর: মান}}}`, শুধু বদলানো ঘর; ঘরের তালিকা `Cms/Support/SiteContent::SCHEMA`), seo_title, seo_description, google_verification, contact_form, coverage_note, coverage_spots
`referral` গ্রুপের key: `Customer/Support/ReferralSettings::DEFAULTS` এ — enabled, reward_amount, reward_referred
`upsell` গ্রুপের key: `Package/Support/UpsellSettings::DEFAULTS` এ — enabled, min_months (৩), max_offers (২), allow_due, note (পোর্টালে প্যাকেজ আপগ্রেডের অফার)
`mail` গ্রুপের key (ধাপ ১৪): `Notification/Services/OfficeMail::DEFAULTS` এ — enabled, host, port, encryption, username, from_address, from_name, alert_to; পাসওয়ার্ড এনক্রিপ্টেড

### trash_items (রিসাইকেল বিন)
id, type (`Trash::TYPES`: customer, service, package …), model_id, label, branch_id null, data [ENC] json (`[{model, attributes}]` মোছার আগের মান; প্রথমটা মূল, বাকিগুলো সাথে মোছা), deleted_by null → users, created_at · unique (type, model_id)
- শুধু Studio তে লগিন থাকা ইউজারের মোছা এখানে আসে; ৯০ দিন পর `trash:prune` বাদ দেয়

### audit_logs
id, user_id, action (created/updated/deleted/login/restore/log_search...), auditable_type, auditable_id, old_values (json), new_values (json), ip, user_agent, created_at
index(auditable_type, auditable_id), index(user_id, created_at)

### approval_requests ✔
id, type varchar(30) (এখন `bill_waiver`; পরে payment_void / expense / fund_transfer ...), ref_type, ref_id, customer_id null (FK, null on delete), branch_id null, amount decimal(12,2), payload (json — অনুমোদন হলে যা করা হবে), reason varchar(500), status (pending / approved / rejected / cancelled), requested_by, decided_by (users, null on delete), decided_at, decision_note varchar(500), timestamps
index(status, type), index(ref_type, ref_id)
- কোন ধরনে কোন অনুমতি আর অনুমোদনে কী হবে: `Core/Services/ApprovalService::TYPES`

### login_activities ✔
id, panel varchar(10) (studio / staff / reseller / portal), user_id null (FK, null on delete), customer_id null (FK, null on delete), login varchar(150) null (যা লেখা হয়েছিল), ip varchar(45), user_agent varchar(255), status varchar(20) (success / failed / denied / two_factor_failed / throttled), created_at (updated_at নেই)
index(user_id, created_at), index(status, created_at), index(created_at)
- লেখে `Core/Services/LoginRecorder` (লেখা না গেলেও লগিন আটকায় না); `throttled` এ ইউজার জানা থাকে না
- অনলাইন ইউজার: Laravel এর `sessions` টেবিল (SESSION_DRIVER=database, `last_activity` সেশনের মেয়াদের ভেতরে) থেকে; জোর করে লগআউট = সেই ইউজারের সব session মুছে ফেলা + `remember_token` বদল + Sanctum টোকেন মোছা

### user_scopes ✔
id, user_id (FK, cascade), scope_type varchar(10) (zone / area), scope_id
unique(user_id, scope_type, scope_id)
- থাকলে ইউজার শুধু এই জোন/এলাকার (সাব-এলাকাসহ) কাস্টমার, বিল ও পেমেন্ট দেখে (`User::locationScope()`, `BranchScope`); না থাকলে আগের মতো ব্রাঞ্চ অনুযায়ী
- ইউজারভিত্তিক বাড়তি অনুমতি আলাদা টেবিলে নয়: spatie এর `model_has_permissions`

---

## ২. Backup

### backups ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| type | varchar(20) | database / files |
| is_full | boolean | files: false = আগেরবারের পর বদলানো ফাইল শুধু |
| trigger | varchar(20) | scheduled / manual |
| file_name | varchar(255) | `HH-MM-SS_db.sql.gz.enc`, `HH-MM-SS_files-full.zip.enc`, `HH-MM-SS_files.zip.enc` |
| size_bytes | bigint null | |
| sha256 | char(64) null | এনক্রিপ্টেড ফাইলের |
| key_fingerprint | varchar(12) null | কোন key দিয়ে তৈরি (key নিজে নয়) |
| local_path | varchar(500) null | `BACKUP_PATH` এর সাপেক্ষে |
| drive_path | varchar(500) null | null = এখনো Drive এ যায়নি |
| status | varchar(20) | running / success / failed / deleted |
| error, upload_error | text null | upload_error থাকলে লোকাল কপি ঠিক আছে |
| created_by | bigint null | users.id, Studio থেকে চালালে |
| started_at, finished_at | datetime | |
| remote_deleted_at | datetime null | ৩০ দিন পর অটো ডিলিট |
| local_deleted_at | datetime null | ৭ দিন পর |

Index: (type, status, started_at)

### backup_restore_tests ✔
id, backup_id, status (success / failed), duration_sec, tables_count, rows_checked, error, tested_at

সেটিং (`settings`): `backup.encryption_key` (encrypted), `notification.telegram_bot_token` (encrypted), `notification.telegram_chat_id`, `notification.telegram_webhook_secret` (encrypted — বটকে লেখা কমান্ডের webhook টোকেন; ফাঁকা মানে বন্ধ), `notification.telegram_extra_chats` (কমা/স্পেস দেওয়া আরও Chat ID, যারা বটের উত্তর পাবে)। সময়সূচি ও মেয়াদ `backend/config/backup.php` এ।

## ২ক. অ্যালার্ট ও সার্ভার হেলথ

### alerts ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| key | varchar(150) | একই সমস্যার একটাই খোলা অ্যালার্ট, যেমন `server:disk:F:`, `backup:failed:database`; পরে `router:5:offline` |
| type | varchar(40) | disk / memory / cpu / web / database / server_down / backup_failed / ...; পরে offline / low_signal / los / log_stopped |
| severity | varchar(20) | warning / critical |
| message | text | |
| status | varchar(20) | open / acknowledged / resolved |
| opened_at, last_seen_at | datetime | |
| acknowledged_by, acknowledged_at | null | users.id |
| resolved_at | datetime null | ১৮০ দিন পর মোছা হয় |
| notified_at, resolve_notified_at | datetime null | Telegram এ কখন গেছে |
| escalated_at | datetime null | গুরুতর অ্যালার্ট খোলা থাকায় কখন SMS গেছে (একবারই) |

Index: (key, status), (status, opened_at)

### server_metrics ✔
id, checked_at (index), cpu_percent, memory_percent, results (json: সব চেকের ফল)। প্রতি ৫ মিনিটে একটা, ৭ দিন থাকে।

---

## ৩. Customer & Package

### packages [SD] ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| name | varchar(100) | |
| connection_type | varchar(20) | pppoe / hotspot / dhcp / static |
| download_kbps, upload_kbps | int | |
| burst_config | json null | burst limit/threshold/time |
| features | json null | ওয়েবসাইটের কার্ডের সুবিধার তালিকা; খালি হলে সাইটের সাধারণ তালিকা |
| is_popular, show_on_home | boolean | "জনপ্রিয়" চিহ্ন; হোম পেজে দেখাবে কি না |
| price | decimal | |
| validity | smallint default 1 | কত একক |
| validity_unit | varchar(10) | month / day / hour |
| data_limit_mb | int null | hotspot এর জন্য |
| mikrotik_profile | varchar(100) null | |
| radius_group | varchar(100) null | |
| is_public | bool | ওয়েবসাইটে দেখাবে |
| status | varchar(20) | |

### resellers [SD] ✔
id, user_id, branch_id, name, mobile, balance (decimal), commission_type (percent/fixed), commission_value, credit_limit, status
- `balance` শুধু `ResellerService` বদলায় (প্রতিটা বদল `reseller_transactions` এ)। `credit_limit` পর্যন্ত মাইনাসে যেতে পারে।
- কমিশন শুধু মাসিক বিলের অংশে: percent = শতাংশ, fixed = প্রতি বিলে নির্দিষ্ট টাকা।

### reseller_transactions ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| reseller_id | bigint | restrict on delete (রিসেলার soft delete হয়) |
| type | varchar(20) | topup / recharge / commission / refund / adjustment |
| payment_id, customer_id | bigint null | রিচার্জ, কমিশন ও ফেরতের জন্য |
| debit, credit | decimal(12,2) | debit = ব্যালেন্স কমে, credit = বাড়ে |
| balance_after | decimal(12,2) | |
| method, reference | varchar null | topup এর মাধ্যম ও TrxID |
| note | varchar null | adjustment এ কারণ বাধ্যতামূলক |
| created_by | bigint null | |
| created_at | datetime | |
Index: (reseller_id, id), (reseller_id, type, created_at)

### customers [SD] ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| code | varchar(20) unique | কাস্টমার আইডি |
| branch_id, zone_id, area_id | bigint | |
| reseller_id | bigint null | |
| name | varchar(150) | |
| father_name | varchar(150) null | |
| mobile | varchar(20) index | |
| alt_mobile, email | | |
| nid_number | varchar(30) null [ENC] | + `nid_hash` (সার্চের জন্য) |
| nid_hash | char(64) null index | |
| dob | date null | |
| address | text | |
| lat, lng | decimal(10,7) null | GPS |
| kyc_status | varchar(20) | pending / verified / rejected |
| mobile_verified_at | datetime null | OTP দিয়ে যাচাই (ধাপ ৪); Studio তে মোবাইল বদলালে null হয় |
| status | varchar(20) | active / suspended / left / free / pending / hotspot (শুধু অনলাইনে WiFi কোড কেনে; `Customer::NOT_MONTHLY`, মাসিক গোনা ও রিপোর্টে আসে না, লাইন নিলে নিজে বদলে যায়) |
| balance | decimal(12,2) default 0, index | + = বকেয়া, − = অগ্রিম; শুধু `BillingService` বদলায় |
| connection_date | date | |
| left_at | date null index | কবে বন্ধ (left) হয়েছে; ফিরলে null। পুরোনোদের জন্য শেষ পরিবর্তনের দিন বসানো |
| referrer | varchar(150) null | |
| portal_password | varchar(255) null | কাস্টমার পোর্টাল (`/login`), hashed |
| portal_enabled | bool default true | পোর্টাল লগিন চালু/বন্ধ |
| portal_last_login_at | datetime null | |
| remember_token | varchar(100) null | |
| notes | text null | |

### customer_documents ✔
id, customer_id, type (nid_front / nid_back / photo / agreement / other), name, path, mime, size, uploaded_by, timestamps
- ফাইল `storage/app/private` এ `Crypt` দিয়ে এনক্রিপ্ট করা থাকে, API দিয়ে দেখানো হয়

### customer_services [SD] ✔
একজন কাস্টমারের একাধিক কানেকশন থাকতে পারে।
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| customer_id | bigint | |
| package_id | bigint | |
| router_id | bigint null | |
| connection_type | varchar(20) | pppoe / hotspot / dhcp / static |
| username | varchar(100) null unique | PPPoE/Hotspot |
| password | text null [ENC] | |
| ip_address | varchar(45) null | static/binding |
| mac_address | varchar(17) null | |
| onu_id | bigint null | → onus |
| splitter_port_id | bigint null | → splitter_ports |
| monthly_fee | decimal null | null হলে package price |
| discount | decimal default 0 | |
| billing_day | tinyint null | |
| expiry_at | datetime null | null = মেয়াদ নেই (ফ্রি) |
| grace_days | tinyint default 0 | |
| status | varchar(20) | active / suspended / disabled |
| suspend_reason | varchar(50) null | due / manual / ... |
| temp_extend_until | datetime null | অস্থায়ী মেয়াদ (ধাপ ১): এর আগে বকেয়ায় বন্ধ হয় না; বিল দিলে null, না দিলে আবার বন্ধ |
| expiry_reminded_for | date null | কোন মেয়াদের রিমাইন্ডার SMS গেছে (ধাপ ৪); মেয়াদ বদলালে আবার যায় |
| expiry_reminded_offsets | varchar(60) null | ওই মেয়াদে কোন কোন দিনের রিমাইন্ডার গেছে, যেমন `2027-01-07:7,3` (সিরিজ রিমাইন্ডার) |
| last_synced_at | datetime null | রাউটারের সাথে সিঙ্ক |

### customer_transactions (ledger) ✔
id, customer_id, type (invoice / payment / adjustment / refund), ref_type, ref_id, debit, credit, balance_after, note, created_by, created_at
- debit = বকেয়া বাড়ে (বিল), credit = কমে (পেমেন্ট, ডিসকাউন্ট, বাতিল)। মোছা বা বদলানো হয় না, উল্টো এন্ট্রি দিয়ে ঠিক করা হয়

### reseller_package_rates ✔
id, reseller_id (cascade), package_id (cascade), rate decimal(12,2), timestamps, unique(reseller_id, package_id)
- রেট থাকলে কমিশন % এর বদলে রিসেলার প্রতি মেয়াদে এই দাম দেয় (কাস্টমারের মাসিক বিল প্যাকেজের দামের চেয়ে কম হলে একই অনুপাতে কম); না থাকলে আগের মতো কমিশন

### customer_services এ নেটওয়ার্কের কলাম ✔ (ধাপ ৮)
- `sync_status` (pending / synced / failed / skipped, null = রাউটার নেই), `sync_error`, `router_state` json (আমরা রাউটারে কোন নামে কী লিখেছি: type, key, ip, mac, profile, router_id)
- `is_online`, `last_online_at`, `last_ip`, `last_mac`

### referrals ✔ (রেফারেল)
id, referrer_customer_id (যে এনেছে), referred_customer_id (যে এসেছে, unique), code varchar(16), reward_amount decimal(10,2), status (pending / earned / applied / cancelled), earned_at, applied_at, invoice_id (যে বিলে ছাড় বসেছে), timestamps, index(referrer_customer_id, status)
- `customers.referral_code` varchar(16) unique — কাস্টমারের নিজের কোড (`R` + ৭ অক্ষর), প্রথমবার দরকার হলে তৈরি হয়
- নতুন কাস্টমার প্রথম টাকা দিলে pending → earned; `referrals:apply` (রোজ ০১:২০) পাওনাগুলো খোলা বিলে ছাড় হিসেবে বসায় → applied
- settings `referral.enabled`, `referral.reward_amount` (যে এনেছে তার ছাড়), `referral.reward_referred` (নতুন কাস্টমারের ছাড়)

### customer_services এ নতুন কলাম (খসড়া)
- ধাপ ৭ (ডেডিকেটেড ক্লায়েন্ট): `billing_mode` (prepaid / postpaid), `bandwidth_mbps`, `rate_per_mbps`, `vat_percent`, `ait_percent`

---

## ৪. Billing

### invoices ✔
| কলাম | টাইপ |
|---|---|
| id, number (unique) | |
| customer_id, customer_service_id | |
| period_start, period_end | date |
| subtotal, discount, vat, total, paid, due | decimal |
| waived | decimal default 0 — মওকুফ (ধাপ ১); total = subtotal − discount + vat − waived |
| status | unpaid / partial / paid / cancelled |
| due_date | date |
| generated_by | auto / manual |
| challan_no | varchar(20) null, index — মূসক-৬.৩ কর চালানপত্রের নম্বর (`2627-00001`, অর্থবছর + ক্রম); কোম্পানির BIN থাকলে বিল তৈরির সাথেই বসে |
| challan_at | timestamp null — চালান ইস্যুর সময় |
| paid_at | datetime null |
| previous_expiry_at | datetime null — পেমেন্ট বাতিল হলে মেয়াদ ফেরানোর জন্য |
| note, created_by | |

### invoice_items ✔
id, invoice_id, description, qty, unit_price, amount, item_type (monthly / otc / prorated / previous_due / other)

### payments ✔
| কলাম | টাইপ |
|---|---|
| id, receipt_no (unique) | |
| customer_id | |
| amount | decimal |
| unallocated | decimal — কোনো বিলে বসেনি (অগ্রিম) |
| method | cash / bkash / nagad / bank (হাতে); অনলাইনে bkash / nagad / sslcommerz / test; ইনবক্স থেকে bkash / nagad / rocket / upay (string 20) |
| reference | varchar(100) null — TrxID, চেক নম্বর |
| gateway_transaction_id | bigint null — অনলাইন পেমেন্ট হলে (ধাপ ৫); API তে `online` |
| collected_by | bigint null (user) |
| status | verified / void (gateway: pending / failed) |
| paid_at | datetime |
| note | |
| voided_by, voided_at, void_reason | বাতিলের তথ্য |

### payment_allocations ✔
id, payment_id, invoice_id, amount

### payment_gateway_transactions ✔ (ধাপ ৫)
| কলাম | বিবরণ |
|---|---|
| ref | varchar(30) unique — আমাদের নম্বর (OP + yymmdd + ৬ অক্ষর); bKash merchantInvoiceNumber, Nagad orderId, SSLCommerz tran_id |
| gateway | varchar(20) — bkash / nagad / sslcommerz / test |
| sandbox | bool — স্যান্ডবক্সের টাকা আসল নয় |
| purpose | varchar(20) — bill / hotspot (ভাউচার, কাস্টমার ছাড়া; তথ্য `meta.hotspot` এ) |
| source | varchar(20) — portal / quick_pay / hotspot |
| customer_id | FK null (null on delete) |
| amount | decimal(12,2) |
| status | initiated / success / failed / cancelled / expired |
| gateway_payment_id | varchar(100) null, index — bKash paymentID, Nagad paymentRefId, SSLCommerz sessionkey |
| gateway_trx_id | varchar(100) null — আসল TrxID / bank_tran_id; unique (gateway, gateway_trx_id) |
| payer | varchar(40) null — কোন নম্বর/কার্ড থেকে |
| payment_id | FK null — সফল হলে তৈরি হওয়া পেমেন্ট |
| error | varchar(500) null |
| meta | json null — গেটওয়ের শেষ উত্তরের দরকারি অংশ (গোপন কিছু নয়) |
| ip | varchar(45) null |
| checks, checked_at | কতবার গেটওয়েতে যাচাই হলো, শেষ কখন |
| completed_at | datetime null |
- index (status, created_at), (customer_id, id)
- `payments:verify` প্রতি ৫ মিনিটে initiated গুলো যাচাই করে; ২৪ ঘণ্টা পর expired
- খসড়ার তুলনায়: `merchant_invoice_no` → `ref`; `mobile` → `payer`; request/response payload এর বদলে `meta` (গোপন কিছু রাখা হয় না); `verified_at` → `completed_at`; `sandbox`, `source`, `gateway_payment_id`, `payment_id`, `error`, `ip`, `checks`, `checked_at` নতুন; status এ `expired`

### বিল মওকুফ ✔ (ধাপ ১)
- `invoices.waived` এ জমা হয়, `total` ও `due` কমে; লেজারে `adjustment` এন্ট্রি (credit); সীমার বেশি হলে `approval_requests` দিয়ে
- "সমন্বয়" আলাদা কিছু নয়: বাড়াতে আলাদা বিল, কমাতে মওকুফ
- খসড়া (ধাপ ৬): `invoice_items.item_type` এ `product` (পরের বিলে যোগ করা প্রোডাক্ট)

### coupons ✔ (কুপন)
id, code varchar(24) unique, type (fixed / percent), value decimal(10,2), max_uses (০ = সীমাহীন), used_count, starts_at, expires_at, status (active / inactive), note varchar(255), created_by, timestamps
- `usable()` স্কোপ: active + তারিখের ভেতরে + ব্যবহারের সীমা বাকি আছে
- ব্যবহার হয়ে যাওয়া কুপন মোছা যায় না, শুধু `inactive` হয়

### coupon_redemptions ✔
id, coupon_id (cascade), customer_id (cascade), invoice_id, amount decimal(10,2), created_at, unique(coupon_id, customer_id)
- এক কুপন এক কাস্টমারে একবারই; ছাড় বিলের `waived` এ বসে (ledger এ `adjustment` credit)

### mfs_devices ✔ (ধাপ ৫)
id, name varchar(100), number varchar(20) null (এই ফোনের পার্সোনাল নম্বর, দেখানোর জন্য), token_hash char(64) unique (sha256; টোকেন শুধু তৈরির সময় একবার দেখায়), token_hint varchar(8), last_seen_at datetime null, is_active bool, created_by (users, null on delete), timestamps
- পার্সোনাল নম্বরের SMS যে Android ফোন থেকে আসে; একটা ফোনে একাধিক wallet থাকতে পারে, তাই wallet কলাম নেই (SMS থেকেই বোঝা যায়)

### mfs_inbox_messages ✔ (ধাপ ৫)
id, mfs_device_id (null on delete), wallet varchar(10) null (bkash / nagad / rocket / upay), sender varchar(50) null, raw_text text, received_at datetime, kind varchar(12) null (received / cash_in), trx_id varchar(40) null, amount decimal null, from_number varchar(20) null, reference varchar(100) null, customer_id null, match_by varchar(12) null (reference / mobile / manual), payment_id null, status (new / matched / approved / rejected / duplicate / ignored), note varchar(500) null (বাতিলের কারণ বা সন্দেহের কথা), handled_by (users), handled_at, timestamps
- unique (wallet, trx_id) — একই SMS দুবার এলে একটাই থাকে; index (status, id)
- খসড়ার তুলনায়: `kind`, `match_by`, `note` নতুন; status এ `ignored` (টাকা আসার SMS নয়); trx_id একা unique নয়, wallet সহ

---

## ৫. Hotspot ✔ (ধাপ ৮)

### hotspot_vouchers ✔
id, code (unique), package_id, router_id, batch_id null (null = অনলাইনে কেনা), sale_id null, price, status (unused / sold / active / expired / disabled), activated_at (প্রথম লগিন), expires_at, mac_address, sync_status, sync_error
index(status, expires_at), (sync_status, router_id)

### hotspot_voucher_batches ✔
id, package_id, router_id, quantity, prefix, price, note, created_by

### hotspot_voucher_sales ✔
id, customer_id null ও new_customer bool (অনলাইনে কিনলে; এই কেনাতেই আইডি তৈরি হলে true), sale_no (HV-YYMM-0001), branch_id, quantity, amount, method, money_account_id, buyer_name, buyer_mobile, gateway_transaction_id (unique, অনলাইনে কেনা), date, note, created_by

---

## ৬. Network

### routers [SD] ✔ (ধাপ ৮)
id, branch_id null (null = সব ব্রাঞ্চ), name, link (api = সার্ভার ঢোকে / pull = রাউটার নিজে আসে), pull_key [ENC] null, pull_hash null unique (sha256), host null, api_port, use_ssl, username null, password [ENC] null (pull এ এই তিনটা ফাঁকা), mode (monitor / control), auth (local / radius), radius_secret [ENC] null, is_active, ppp_base_profile, hotspot_server, dhcp_server, lan_interface null, hotspot_setup json null (শেষ দেওয়া wan, port, network), notes
অবস্থা: status (unknown / online / offline), identity, model, ros_version, serial, cpu_load, memory_free, memory_total, uptime, online_count, fail_count, last_error, last_seen_at, last_checked_at, usage_at

### network_sessions ✔
id, router_id, customer_service_id null, hotspot_voucher_id null, type, name, ip, mac, session_key, started_at, last_seen_at, ended_at (null = এখন অনলাইন), bytes_up, bytes_down, counter_up, counter_down
index(router_id, ended_at), (customer_service_id, started_at), (ip, started_at), (name)

### service_usage_daily ✔
id, customer_service_id, date, bytes_up, bytes_down — unique(customer_service_id, date)

### ip_pools ✔
id, router_id null, name, cidr, type (pppoe / dhcp / static / public / nat), gateway, notes

### ip_assignments ✔ (হিস্টোরি — BTRC এর জন্যও)
id, customer_service_id, ip_address, mac_address, source (static / dhcp / pppoe / hotspot), assigned_from, assigned_to (null = চলমান)
index(ip_address, assigned_from)

### router_interfaces ✔ (migration `2027_01_02_100000`)
রাউটারের প্রতিটা ইন্টারফেস ও তার এখনকার গতি। `RouterTraffic::sample()` প্রতি পোলে `/interface/print` থেকে লেখে; কাস্টমারের dynamic `<pppoe-…>` বাদ।
id, router_id, name, type, comment, enabled, running, speed_mbps null (লিংক স্পিড, `/interface/ethernet/print`), watch (গ্রাফের ইতিহাস রাখা হবে কি না; ether/bridge/vlan/wlan/bonding এ নিজে থেকেই চালু), rx_byte, tx_byte (শেষ কাউন্টার), in_bps, out_bps (শেষ হিসাব করা গতি), counted_at, changed_at (running বদলানোর সময়), seen_at — unique(router_id, name), timestamps নেই

### router_traffic_samples ✔ (migration `2027_01_02_100000`)
ইন্টারফেস গ্রাফের ইতিহাস, RRD ধাঁচে তিন ধাপে। `network:traffic-roll` রোজ ২:২০ এ ছোট ধাপ থেকে বড় ধাপ বানায় ও পুরোনো মোছে।
id, router_interface_id, step (60 / 300 / 3600 সেকেন্ড), at (ধাপের শুরু), in_avg, out_avg, in_max, out_max, in_min, out_min (সব bps) — unique(router_interface_id, step, at), index(step, at), timestamps নেই
কত দিন থাকে: settings `network.graph_minute_days` (৩), `graph_five_days` (৪৫), `graph_hour_days` (৭৩০)। গড় ছাড়াও max/min আলাদা রাখা হয়, না হলে পুরোনো দিনের চূড়া হারিয়ে যেত।
সবচেয়ে সূক্ষ্ম বিন্দুর দূরত্ব আসলে `network.poll_minutes` (ডিফল্ট ২); প্রতি মিনিটে বিন্দু চাইলে ওটা ১ করতে হবে।

### nat_plans (নির্দিষ্ট পোর্টের NAT) → §১৫

### network_devices (switch ও অন্যান্য)
id, branch_id, type (switch / server / ap / other), name, host, snmp_version, snmp_community [ENC], model, status, last_seen_at

### device_alerts
আলাদা টেবিল লাগবে না; §২ক এর `alerts` ব্যবহার হবে।

### FreeRADIUS এর টেবিল ✔ (migration `2026_12_28_100000`, অ্যাপের ডাটাবেসেই)
ঘরের নাম FreeRADIUS 3.2 এর নিজের; শুধু `auth = radius` রাউটারে ব্যবহার হয়, `RadiusStore` লেখে।
- `radcheck`, `radreply`: username, attribute, op, value · `radusergroup`: username, groupname (প্যাকেজের `radius_group`), priority · `radgroupcheck`, `radgroupreply`: এডমিন চাইলে হাতে
- `nas`: রাউটার (shortname `sisp-<id>`, secret খোলা) · `radpostauth`: লগিনের ফল (pass সব সময় খালি)
- `radacct`: accounting + নিজেদের ঘর `sync_state` (0 নতুন, 1 শুরু তোলা, 2 শেষও); ৩০ দিন থাকে, আসল রেকর্ড `network_sessions` এ

---

## ৭. OLT / ONU

### network_devices [SD] ✔ (ধাপ ৯)
OLT, switch ও অন্য SNMP ডিভাইস এক টেবিলে।
id, type (olt / switch / other), branch_id null, name, host, snmp_port, snmp_version (1 / 2c / 3), community [ENC], write_community [ENC] null (শুধু ONU রিবুটে), snmp_v3 [ENC] json null (user, auth, auth_key, priv, priv_key, write), profile null (OLT এর ব্র্যান্ড, `OnuProfiles`), profile_custom json null (নিজে বসানো OID), is_active, notes, status (unknown / online / offline), sys_name, sys_descr, uptime_seconds, onu_total, onu_online, fail_count, last_error, onu_error, last_seen_at, last_checked_at, last_trap_at (ডিভাইস শেষ কবে নিজে খবর পাঠিয়েছে), ports_at, onu_at, cli [ENC] text null, cli_commands json null
- `cli` [ENC]: OLT এর কমান্ড লাইনের (Telnet) লগিন — `{host, port, user, password, enable}`; মডেলে `encrypted:array` ও `$hidden`, API তে পাসওয়ার্ড যায় না (শুধু host/port/user/has_password/has_enable)। `host` খালি হলে ডিভাইসের নিজের IP, `port` খালি হলে ২৩
- `cli_commands`: এই OLT এর জন্য বদলানো কমান্ড — `{authorize: [...], deregister: [...], vlan: [...]}`; খালি থাকলে ব্র্যান্ডের ডিফল্ট টেমপ্লেট (`Support/OnuCommands`) চলে
- `NetworkDevice::cliReady()` — ডিভাইস সক্রিয় ও Telnet লগিন বসানো আছে কি না

### network_ports ✔ (ধাপ ৯)
id, network_device_id, if_index, name, alias, admin_up, oper_up, speed_mbps, watch (বন্ধ হলে অ্যালার্ট), in_octets, out_octets, in_bps, out_bps, counted_at, changed_at
unique(network_device_id, if_index)

### onus ✔ (ধাপ ৯)
id, network_device_id, ident (সিরিয়াল বা MAC; না থাকলে SNMP index), snmp_index, port, onu_no, serial, mac, name (OLT এ লেখা), model, customer_service_id null, inventory_serial_id null, link_source (inventory / name / manual / none), status (online / offline / los / dying_gasp / unknown), status_since, rx_power, olt_rx_power, tx_power, temperature, distance_m, signal_at, last_online_at, logged_at, logged_rx, removed_at (OLT এ আর নেই; ৩০ দিন পর মোছে)
unique(network_device_id, ident)
- `link_source = none`: হাতে সরানো, নিজে থেকে আর মেলানো হয় না

### onu_signals ✔ (ধাপ ৯)
id, onu_id, at, status, rx_power, olt_rx_power
- ঘণ্টায় একবার, অবস্থা বদলালে, বা সিগন্যাল ১ dB বদলালে লেখা হয়; `olt.history_days` (৯০) দিন পর মোছে
- MySQL এ রাখা হয়েছে; ClickHouse এলে (ধাপ ১০) দরকার হলে সরানো যাবে

---

## ৮. GIS / Fiber Topology

### map_nodes [SD] ✔ (ধাপ ১২)
branch_id null (ফাঁকা = সব ব্রাঞ্চ দেখে), type (pop / olt / joint_box / splitter / pole / other), name, lat, lng, address, notes, network_device_id null (OLT হলে; এক OLT এক জায়গায়), created_by

### fiber_cables [SD] ✔ (ধাপ ১২)
branch_id, name, core_count (১–২৮৮), from_node_id, to_node_id, path json (শুধু মাঝের বাঁক `[[lat,lng],…]`; দুই মাথা জায়গা থেকে আসে), length_m null (ফাঁকা = ম্যাপ মেপে), status (active / cut / planned), notes, created_by

### fiber_cores ✔ (ধাপ ১২)
fiber_cable_id, number, status (ok / reserved / broken), note · unique(fiber_cable_id, number) · রঙ নম্বর থেকেই (TIA-598), "ব্যবহারে" জোড়া থেকেই

### splitters ✔ (ধাপ ১২)
map_node_id, name, ratio (2 / 4 / 8 / 16 / 32 / 64), notes

### splices ✔ / splice_ends ✔ (ধাপ ১২)
splices: map_node_id, note, created_by · splice_ends: splice_id, map_node_id, end_key · unique(map_node_id, end_key)
`end_key`: `core:ID`, `pon:PORT`, `sin:SPLITTER`, `sout:SPLITTER:PORT`, `svc:CUSTOMER_SERVICE`। এক জোড়া = ঠিক দুই মাথা; কাস্টমার পুরো ম্যাপে এক জায়গাতেই।

**লাইনের রাস্তা** = `svc` → জোড়া → `sout` → `sin` → `core` → ক্যাবলের অন্য মাথা → … → `pon` (`Gis/Services/FiberGraph`)

---

## ৯. Support / Field

### ticket_categories ✔
id, system_key null unique (ধাপ ৪: `package_change` = পোর্টালের প্যাকেজ বদলের অনুরোধ; এমন ধরন মোছা যায় না), name, priority (এই ধরনের নতুন টিকেটের অগ্রাধিকার), sla_hours null (null = অগ্রাধিকারের সময়, সেটিংস থেকে), is_active, sort, timestamps
- শুরুর ৭টা ধরন migration এ আসে:
  - high: ইন্টারনেট নেই
  - medium: স্পিড কম, বারবার লাইন কেটে যায়, রাউটার / ONU সমস্যা, অন্যান্য
  - low: বিল ও পেমেন্ট, শিফটিং / নতুন সংযোগ
- যে ধরনের টিকেট আছে তা মোছা যায় না, শুধু বন্ধ করা যায়

### tickets ✔ [SD]
id, number unique (TK000123, তৈরির পর id থেকে), branch_id, zone_id, area_id, reseller_id, customer_id null, customer_service_id null, category_id null, subject, description null, priority (low / medium / high / urgent), status (open / in_progress / resolved / closed), source (phone / office / staff / reseller / portal), assigned_to null (users), assigned_at, created_by null (users), sla_due_at, sla_breached_at, resolved_at, closed_at, rating null (১–৫), rating_note, rated_at, timestamps
index: (status, sla_due_at), (assigned_to, status), (customer_id, created_at), created_at
- branch_id, zone_id, area_id ও reseller_id কাস্টমার থাকলে তার থেকে কপি হয়; `BranchScope` এগুলো দিয়েই ফিল্টার করে
- sla_breached_at = সময় পার হয়েছে আর অ্যালার্ট গেছে
- আবার খুললে resolved_at, closed_at ও rating মুছে যায় (ইতিহাসে থাকে); sla_due_at খোলার মুহূর্ত থেকে নতুন করে বসে, sla_breached_at null হয়
- টিকেট মোছা হয় না; closed শেষ অবস্থা

### ticket_comments ✔
id, ticket_id (cascade), user_id null, customer_id null, body null (শুধু ছবি দিলে খালি), is_internal (default true = শুধু অফিস; false = রিসেলার/কাস্টমারও দেখে), timestamps
index: (ticket_id, id)

### ticket_attachments ✔
id, ticket_id (cascade), comment_id null (null = টিকেট খোলার সময়ের ফাইল), name, path, mime, size, uploaded_by null (users), created_at
- ফাইল এনক্রিপ্ট করে রাখা হয় `storage/app/private/tickets/{ticket_id}/{uuid}.bin` এ; দেখানো হয় API দিয়ে
- jpg/png/webp/pdf, একটায় সর্বোচ্চ ৮ MB, একবারে ৫টা

### ticket_events ✔
id, ticket_id (cascade), user_id null, customer_id null, type (created / status / assigned / priority / category / rated / sla_breached), old_value, new_value, note (≤১০০০), created_at
index: (ticket_id, id)
- স্ট্যাটাস বদলের নোট এখানে থাকে (সমাধান ও আবার খোলায় বাধ্যতামূলক)

### connection_requests ✔ (ধাপ ১১)
number (CR000123), branch/zone/area/reseller_id, name, mobile, alt_mobile, address, lat, lng, package_id, source (website / phone / office / staff), status (new / survey / approved / installing / completed / rejected), note, survey json (feasible, cable_m, point, note, by, at), reject_reason, customer_id (অনুমোদনের পর), created_by, ip, approved_at, closed_at

### work_orders ✔ (ধাপ ১১)
number (WO000123), branch/zone/area/reseller_id, type (survey / installation / repair / shifting / pickup / other), title, description, is_urgent, status (open / in_progress / completed / cancelled), connection_request_id, ticket_id, customer_id, contact_name, contact_mobile, address, lat, lng, assigned_to, scheduled_at, checkin_at/lat/lng/accuracy/distance (মিটার), failed_visits, result json, completion_note, completed_at/by, otp_verified_at, otp_skip (OTP ছাড়া শেষ হলে কারণ), created_by

### work_order_photos ✔ (ধাপ ১১)
work_order_id, name, path (এনক্রিপ্টেড ফাইল), mime, size, uploaded_by, created_at

### service_requests ✔ (ধাপ ১৫)
পোর্টাল থেকে কাস্টমারের অনুরোধ। number (SR000123), branch/zone/area/reseller_id, customer_id, customer_service_id, type (package / transfer), status (pending / approved / completed / rejected / cancelled), note (কাস্টমারের), from_package_id, to_package_id, old_fee, new_fee, old_address, new_address, new_zone_id, new_area_id, lat, lng, preferred_date, charge, invoice_id, work_order_id, reply (অফিসের কথা, কাস্টমার দেখে), decided_by, decided_at, closed_at, ip
index(status, id), (customer_service_id, type, status)

### field_events ✔ (ধাপ ১১)
subject_type (request / order / service), subject_id, type (created / status / assigned / scheduled / checkin / failed / surveyed / photo / note), user_id, old_value, new_value, note, created_at

### outages ✔ / outage_customers ✔ (ধাপ ১১)
branch_id, kind (fault / planned), title, message, scope_type (branch / zone / area / router / device / pon / map), scope json, scope_label, starts_at, expected_at, resolved_at, resolution, affected, created_by, resolved_by · কাস্টমারের তালিকা খোলার সময়ই `outage_customers` এ লেখা হয়

### noc_samples ✔ (ধাপ ১১)
branch_id (null = সব মিলিয়ে), at, online, offline, in_bps, out_bps — ৫ মিনিট পরপর, ৩০ দিন থাকে

---

## ১০. Notification ও পোর্টাল (ধাপ ৪)

### sms_templates ✔
id, key null unique, name, body, is_active, timestamps
- key থাকলে অটো SMS: `bill_created`, `payment_received`, `expiry_reminder`, `service_suspended`, `service_reactivated`, `ticket_created`, `ticket_resolved`, `otp`, `bill_link`, `receipt_link`, `hotspot_code` (migration এ আসে; টিকেটের দুটো শুরুতে বন্ধ); key null = নিজের বানানো, বাল্কে ব্যবহারের জন্য
- লেখায় চলক: {name} {code} {due} {expiry} {package} {amount} {invoice} {receipt} {due_date} {days} {ticket} {otp} {company} {hotline}; `hotspot_code` এ {wifi_code} {package} {user_id} {password}
- অটো টেমপ্লেট মোছা যায় না; `otp` বন্ধ করা যায় না

### sms_batches ✔
id, filters (json — কাস্টমার তালিকার ফিল্টার, বা নম্বরের তালিকা), body, total, sent, failed, status (queued / sending / done / cancelled), created_by null, finished_at, timestamps

### notification_logs ✔
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint | |
| channel | varchar(10) | sms (পরে email) |
| customer_id | bigint null | nullOnDelete |
| batch_id | bigint null | → sms_batches |
| to | varchar(20) | 8801XXXXXXXXX |
| template_key | varchar(40) null | |
| body | text | OTP এর কোড `******` দিয়ে ঢাকা |
| parts | tinyint | কয় ভাগ (বাংলা ৭০/৬৭, ইংরেজি ১৬০/১৫৩) |
| status | varchar(10) | queued / sent / delivered (প্রোভাইডারের রিপোর্টে ফোনে পৌঁছেছে) / failed / test (টেস্ট মোড, আসলে যায়নি) |
| provider, provider_message_id | varchar null | |
| error | varchar(500) null | |
| created_by | bigint null | |
| sent_at, delivered_at | timestamp null | delivered_at প্রোভাইডারের ডেলিভারি রিপোর্ট পেলে বসে ✔ (2027-01-02) |
index: (status, id), (customer_id, id), (batch_id, status), created_at
- SMS প্রোভাইডারের তথ্য `settings` এ (group `sms`: driver, sender_id, custom_url, custom_method, custom_success, expiry_reminder_days, dlr_token (ডেলিভারি রিপোর্টের গোপন টোকেন, প্রথমবার নিজেই তৈরি হয়); `api_key` এনক্রিপ্টেড)

### otp_codes ✔
id, mobile (8801...), purpose (login / verify), customer_id null (cascade), code_hash (HMAC-SHA256, APP_KEY দিয়ে), attempts, expires_at **datetime**, used_at, ip, created_at
index: (mobile, purpose, id)
- ৫ মিনিট চলে, ৫ বার ভুল হলে বাতিল; নতুন কোড চাইলে আগেরগুলো used হয়ে যায়
- `expires_at` ইচ্ছা করে `timestamp` নয়: MariaDB (explicit_defaults_for_timestamp=0) প্রথম NOT NULL timestamp কলামে ON UPDATE বসিয়ে দেয় (migration `230100` এ ঠিক করা)

### portal_notices ✔
id, title, body null, type (notice / marquee), panel (portal / reseller / both), branch_id null, zone_id null, area_id null (সব null = সবাই; জোন/এলাকা দিলে ব্রাঞ্চ নিজে বসে), starts_at null, ends_at null, is_active, created_by null, timestamps

### media_servers ✔
id, name, url, type (movie / ftp / live_tv / other), note null, sort, is_active, on_website (ওয়েবসাইটের উপরের পট্টি ও ফুটারে দেখাবে; শুরুতে বন্ধ), timestamps
- পুরো কোম্পানির জন্য একটাই তালিকা (ব্রাঞ্চ নেই), তাই শুধু হেড অফিসের ইউজার বদলাতে পারেন

### notifications ✔ (Laravel স্ট্যান্ডার্ড)
id uuid, type, notifiable (morph — users), data (json: kind, title, body, link), read_at, timestamps
- প্রতিটা ইউজারের নিজের নোটিফিকেশন (বেল); তৈরি হয় `Notify::user()` দিয়ে, যিনি কাজটা করেছেন তাকে বাদ দিয়ে

---

## ১১. Accounts ✔ (ধাপ ৭)

### accounts ✔ (হিসাবের খাত)
id, code (unique), name, type (asset / liability / equity / income / expense), subtype (cash / current / fixed / long / operating / other / contra / direct), system_key (unique, null), is_active, note
- `system_key` থাকলে অটো জার্নাল ওই খাত খোঁজে; মোছা যায় না

### money_accounts ✔ (ক্যাশ, ব্যাংক, মোবাইল, গেটওয়ে)
id, account_id (unique → accounts), name, type (cash / bank / mobile / gateway), bank_name, account_number, branch_id null (null = সব ব্রাঞ্চ), methods json (কোন মাধ্যমের টাকা এখানে আসে), opening_balance, opening_date, is_active, note
- এক মাধ্যম এক ব্রাঞ্চে একটা হিসাবে; আগে নিজের ব্রাঞ্চের, না থাকলে সবার

### journal_entries ✔
id, entry_no (unique), date, source (unique — একই কাজের দুটো এন্ট্রি হয় না), type, narration, branch_id, created_by null (null = নিজে থেকে)

### journal_lines ✔
id, journal_entry_id, account_id, date (এন্ট্রি থেকে কপি), branch_id, debit, credit, party_type (user / customer / reseller / vendor / dedicated), party_id
(শর্ত: প্রতিটি entry তে Σdebit = Σcredit)
- স্টাফের হাতের নগদ আলাদা টেবিলে নয়: "স্টাফের হাতে নগদ" খাতের party_type = user এর যোগফল

### vouchers ✔
id, voucher_no (unique), type (expense / income / transfer / journal / refund), date, amount, account_id, money_account_id, to_money_account_id, wallet_user_id (স্টাফের হাতের টাকা থেকে খরচ), fee, lines json (হাতে জার্নাল), customer_id (refund), payee, reference, note, attachment, attachment_name, status (pending / approved / rejected / cancelled), branch_id, created_by, decided_by, decided_at, decision_note

### settlements ✔ (স্টাফের অফিসে জমা)
id, settlement_no (unique), user_id, date, amount, money_account_id, status (pending / approved / rejected / cancelled), note, branch_id, created_by, decided_by, decided_at, decision_note

### cash_counts ✔ (গুনে মেলানো)
id, money_account_id, date, system_balance, counted, difference (+ বেশি, − কম), voucher_id null, note, created_by

### vendor_bills ✔
id, vendor_id, account_id, bill_no, date, month, amount, note, status (active / cancelled), cancel_reason, is_auto, created_by, vat_amount (ভ্যাটসহ `amount` এর ভেতরের রেয়াতযোগ্য ভ্যাট, ডিফল্ট ০), supplier_challan_no (সরবরাহকারীর চালান নম্বর)
- পাওনা থাকে `vendors.balance` ও `vendor_transactions` এ (§১২)

### dedicated_clients ✔
id, name, contact_person, mobile, email, address, bin, branch_id, vat_rate (ডিফল্ট ৫), vat_included, ait_rate, due_days (ডিফল্ট ১৫), status (active / closed), balance (+ = আমরা পাব), note

### dedicated_links ✔
id, dedicated_client_id, name, mbps null (null = মাসে নির্দিষ্ট), rate, start_date, end_date (এই দিনসহ), note

### dedicated_invoices ✔ / dedicated_invoice_items ✔
- invoices: id, number (unique), dedicated_client_id, period_start, period_end, subtotal, discount, vat_rate, vat, total, paid (AIT সহ), due, status (unpaid / partial / paid / cancelled), issue_date, due_date, challan_no (unique, মূসক-৬.৩), challan_at, note, cancel_reason, generated_by, created_by
- items: id, dedicated_invoice_id, dedicated_link_id, description, mbps, rate, days (পুরো মাস হলে null), amount

### dedicated_payments ✔
id, receipt_no (unique), dedicated_client_id, date, amount, ait, method, money_account_id, reference, note, status (valid / void), void_reason, created_by

### অন্য টেবিলে যোগ হওয়া কলাম ✔
- `payments`, `reseller_transactions`, `product_sales`, `vendor_payments`: `money_account_id` (null = মাধ্যম দেখে)
- `product_sales.cancelled_at` · `vendor_payments.status`, `void_reason`
- `vendors.monthly_bill`, `monthly_account_id` (প্রতি মাসে নিজে থেকে বিল)
- `customer_devices.deposit_source` (cash / bill / old), `refund_to` (cash / balance / forfeit), `refund_account_id`

---

## ১২. Inventory ✔ (ধাপ ৬)

### product_categories ✔
id, name (unique), timestamps

### products [SD] ✔
id, category_id null, name, sku (unique, null), unit (pcs / meter / box / roll), track_serial, device_type (onu / router / other, null), purchase_price (শেষ কেনা দাম), avg_cost (গড় খরচ), sale_price, min_stock (০ = অ্যালার্ট বন্ধ), is_active, note
- `avg_cost`: মাল এলে ওজনযুক্ত গড় — (আগের পরিমাণ × আগের গড় + নতুন পরিমাণ × নতুন দাম) ÷ মোট; বিক্রির লাভ এখান থেকে
- স্টকে মাল থাকলে মোছা যায় না; স্টক বা সিরিয়াল থাকলে `track_serial` বদলানো যায় না; সিরিয়ালের প্রোডাক্টের একক শুধু পিস

### warehouses ✔
id, name, type (store / technician), branch_id null, user_id (unique, null), address, is_active
- টেকনিশিয়ানের হাতের মালও একটা গুদাম (`type = technician`, `user_id`); প্রথমবার মাল দিলে নিজে তৈরি হয়

### stock_balances ✔
id, product_id, warehouse_id, quantity (decimal 12,2) · unique(product_id, warehouse_id)

### inventory_serials ✔
id, product_id, serial, mac null, status (in_stock / installed / sold / damaged), warehouse_id null (এখন কোথায়), customer_id null, purchase_order_id null, unit_cost, note · unique(product_id, serial)

### stock_movements ✔
id, product_id, warehouse_id, type, quantity (+ এলো, − গেল), balance_after, unit_cost, ref_type, ref_id, batch (একসাথে করা কাজের চিহ্ন), counterpart_warehouse_id null, customer_id null, inventory_serial_id null, ticket_id null, note, created_by
- type: opening / purchase / sale / sale_cancel / issue (টেকনিশিয়ানকে) / return (টেকনিশিয়ানের থেকে) / transfer / install / customer_return / damage / adjustment
- সিরিয়ালের প্রোডাক্টে প্রতিটা সিরিয়ালের আলাদা সারি

### vendors ✔
id, name, mobile, address, bin (সরবরাহকারীর BIN, মূসক-৬.১ এ লাগে), type (equipment / bandwidth / service / other), opening_balance, balance (+ = আমরা দেব), is_active, note

### purchase_orders ✔
id, po_no (PO-2612-000001), vendor_id, warehouse_id, date, status (ordered / partial / received / cancelled), total, received_total (যতটুকু এসেছে তার দাম = সাপ্লায়ারের পাওনা), vendor_bill_no, supplier_challan_no (সরবরাহকারীর চালান নম্বর), vat_amount (মালের দামের ভেতরের ভ্যাট), note, created_by

### purchase_order_items ✔
id, purchase_order_id, product_id, quantity, unit_price, received_qty, amount

### vendor_payments ✔
id, vendor_id, purchase_order_id null, date, amount, method (cash / bank / bkash / nagad), reference, note, created_by

### vendor_transactions ✔ (সাপ্লায়ার লেজার)
id, vendor_id, date, type (opening / purchase / payment / adjustment), ref_type, ref_id, debit (আমরা দিলাম), credit (মাল এলো), balance_after, note, created_by

### product_sales ✔
id, sale_no (SL-2612-000001), customer_id null, buyer_name, buyer_mobile (কাস্টমার না হলে), warehouse_id, date, subtotal, discount, total, paid (নগদ), due (কাস্টমারের বিলে), method, invoice_id null, cost_total, status (completed / cancelled), note, cancel_reason, created_by
- বাকি টাকা `invoices` এ আলাদা বিল হয় (`invoice_items.type = product`); নগদ অংশ শুধু এখানে, কাস্টমারের পেমেন্টে নয়

### product_sale_items ✔
id, product_sale_id, product_id, inventory_serial_id null, quantity, unit_price, cost_price, amount

### customer_devices ✔
id, customer_id, customer_service_id null, product_id, inventory_serial_id null, ownership (free / rent / sold), deposit, monthly_rent, status (installed / returned / lost), installed_at, installed_by, returned_at, deposit_refunded, product_sale_id null, note
- `ownership = rent` হলে `BillingService` প্রতি মাসের বিলে ভাড়া যোগ করে (`invoice_items.type = rent`); জামানত চাইলে বিলে (`type = deposit`)
- `onus` এর সাথে সিরিয়াল বা MAC মিলিয়ে লাইভ সিগন্যাল ✔ (ধাপ ৯, `onus.inventory_serial_id`)

---

## ১৩. HRM

মডিউল `Hrm` (migration `2026_12_24_600000`)।

### departments · designations
id, name unique

### employees [SD]
id, code unique (EMP-001, নিজে তৈরি), user_id null unique (লগিন), branch_id, department_id, designation_id, name, mobile, nid_number [ENC], address, emergency_contact, join_date, left_date, status (active / left), basic_salary, salary_items json (`[{name, type: earning/deduction, calc: fixed/percent, amount}]`), collection_percent, connection_bonus, bank_account [ENC], device_user_id unique (হাজিরা মেশিনের নম্বর), note, photo null (`storage/app/private/hrm/photos` এ ফাইলের নাম)
- `users.employee_id` ব্যবহার হয় না; সম্পর্ক `employees.user_id` থেকে

### attendances
id, employee_id, date, check_in, check_out, status (present / late / absent / leave), source (device / gps / manual / leave), lat, lng, distance (অফিস থেকে মিটার), out_lat, out_lng, leave_request_id, note, updated_by
unique(employee_id, date) · সারি না থাকলে হিসাবের সময় সাপ্তাহিক ছুটি / সরকারি ছুটি / অনুপস্থিত ধরা হয়

### leave_types · leave_requests · hrm_holidays
leave_types: id, name unique, days_per_year (0 = সীমা নেই), is_paid, is_active
leave_requests: id, employee_id, leave_type_id, from_date, to_date, days (কাজের দিন), reason, status (pending / approved / rejected / cancelled), created_by, decided_by, decided_at, decision_note
hrm_holidays: id, date unique, name

### employee_advances
id, employee_id, date, amount, monthly (মাসে কত কাটবে), recovered, status (open / closed / cancelled), money_account_id, note, created_by

### salary_adjustments
id, employee_id, month (YYYY-MM), type (bonus / cut), amount, note, created_by

### payroll_runs · payslips
payroll_runs: id, month, status (draft / approved / paid / cancelled), created_by, approved_by, approved_at
payslips: id, payroll_run_id, employee_id, branch_id, gross, commission, deductions, advance_recovery, net, breakdown json (দিন, লাইন, কোন অগ্রিম থেকে কত), status (due / paid), money_account_id, paid_on, paid_by, pay_no · unique(payroll_run_id, employee_id)

- হিসাবের নতুন খাত: `staff_advance` (কর্মচারীর অগ্রিম), `salary_payable` (বেতন দেওয়া বাকি); জার্নাল লাইনের পক্ষ `employee`

---

## ১৪. Website CMS

ধাপ ১৪ ✔ (migration `2026_12_26_100000`)

### cms_pages ✔
type (page/post), slug, title, excerpt, body (Markdown), image, seo_title, seo_description, in_menu, sort, status (draft/published), published_at, created_by
unique(type, slug), index(type, status, published_at)। ব্লগ/নোটিশ আলাদা টেবিলে নয়, `type = post`

### cms_banners ✔
title, subtitle, image, link_url, sort, is_active

### cms_faqs ✔
question, answer, sort, is_active

### contact_messages ✔
name, mobile, email, message, status (new/done), ip, handled_by, handled_at

### api_clients ✔ (বাইরের সফটওয়্যারের টোকেন)
name, token_hash (SHA-256, unique), token_hint (শেষ ৪ অক্ষর), abilities (json), allowed_ips (json, খালি = যেকোনো), is_active, expires_on, last_used_at, last_used_ip, created_by

---

## ১৫. BTRC লগ (MySQL, migration `2026_12_27_100000`) ✔

### log_sources (যে ডিভাইস লগ পাঠায়; রাউটার ও OLT/switch যোগ করলে নিজেই আসে)
id, router_id unique null, network_device_id unique null, name, ip unique (এই ঠিকানার লগই নেওয়া হয়), is_active, expects_nat, syslog_at, nat_at, syslog_count, nat_count, config_status (pending/done/failed), config_error, config_at, timestamps

### nat_logs (store = database হলে)
id, started_at, ended_at null, log_source_id, proto, src_ip, src_port, nat_ip, nat_port, dst_ip, dst_port — IPv4 সংখ্যা হিসেবে; index(nat_ip, nat_port, started_at), (src_ip, started_at), (started_at)

### syslogs (store = database হলে)
id, logged_at, log_source_id, severity (০–৭), topics, message(1000); index(log_source_id, logged_at), (logged_at)

- `nat_logs` ও `syslogs` এর ডাটা প্রতি ৩ ঘণ্টার ব্যাকআপে যায় না (শুধু কাঠামো); এদের কপি দৈনিক আর্কাইভ ফাইলে
- কে কখন কোন IP তে ছিল তা আলাদা টেবিলে নয়: `network_sessions` (PPPoE, Hotspot, DHCP) ও `ip_assignments` (Static) থেকে

### nat_plans (নির্দিষ্ট পোর্টের NAT)
id, router_id null, name, private_from, private_to, public_from, public_to, port_from, port_to, ports_per_user, out_interface null, active_from null (null = খসড়া), active_to null, timestamps
- প্রতি কাস্টমারের আলাদা সারি নেই; IP ও পোর্ট থেকে হিসাব করে বের হয় (`NatPlan::blockOf`, `locate`)

### log_lookups (কে কী খুঁজেছে; মোছা বা বদলানো যায় না)
id, user_id null, kind (ip/customer), params json, reference_no, reason, result [ENC], matches, customer_id null, created_at

### log_archives (দৈনিক ফাইল ও hash চেইন)
id, date, type (session/nat/syslog), file, size_bytes, row_count, sha256, prev_hash, chain_hash (= SHA-256(prev_hash|type|date|sha256)), copied_at, verified_at, problem, deleted_at (মেয়াদ শেষে ফাইল মোছা, হিসাব থাকে), created_at; unique(date, type)

---

## ১৬. BTRC লগ (ClickHouse, ঐচ্ছিক — `smartisp_logs`, `logs:install-store` বানায়)

```sql
CREATE TABLE nat_log (
  started_at DateTime, ended_at Nullable(DateTime), log_source_id UInt32, proto UInt8,
  src_ip UInt32, src_port UInt16, nat_ip UInt32, nat_port UInt16, dst_ip UInt32, dst_port UInt16,
  INDEX src src_ip TYPE bloom_filter GRANULARITY 4
) ENGINE = MergeTree PARTITION BY toYYYYMMDD(started_at) ORDER BY (nat_ip, nat_port, started_at);

CREATE TABLE syslog (
  logged_at DateTime, log_source_id UInt32, severity UInt8, topics LowCardinality(Nullable(String)), message String
) ENGINE = MergeTree PARTITION BY toYYYYMMDD(logged_at) ORDER BY (log_source_id, logged_at);
```
`hot_days` পার হলে পুরো দিনের partition মোছা হয় (আর্কাইভ হওয়ার পর)।

---

## ১৮. রিপোর্ট ✔ (2027-01-01)

### report_templates ✔
id, name, report (ReportService::KEYS এর একটা), params json null (ফিল্টার: branch/zone/area/package/reseller/collector/method/group_by/type; সময়কাল "নিজের বাছা" হলে from ও to), columns json null (কোন কলাম দেখাবে; null = সব), period null (this_month / last_month / last30 / next7 / custom), is_shared, note null, created_by null, timestamps
- নিজের সেভ করা সব আর অন্যদের `is_shared` — এগুলোই দেখা যায়; বদলানো ও মোছা শুধু নিজেরটা
- সময়কাল নাম দিয়ে রাখা হয় বলে পরে খুললে তখনকার তারিখ আসে (গত মাস মানে সবসময় আগের মাস)

---

## ১৯. কাস্টমারের মোবাইল অ্যাপ ✔ (2027-01-02)

### customer_app_devices ✔ (migration `2027_01_09_100000`)
id, customer_id (FK → customers, cascade delete), token (string, unique — Expo এর push টোকেন `ExponentPushToken[...]`), platform (string 16, ডিফল্ট `android`), app_version (string 32, null), last_seen_at (dateTime, null), timestamps
- কাস্টমারের অ্যাপ যে ফোনে চালু আছে তার তালিকা — push নোটিফিকেশন এখান থেকেই যায় (`Notification/Services/PushNotifier`)
- একই টোকেন আবার এলে নতুন সারি হয় না, পুরোনোটাই আপডেট হয় (`token` unique; `last_seen_at`, `app_version` নতুন করে বসে)
- **মুছে যায়:** (ক) কাস্টমার মুছলে (cascade), (খ) অ্যাপ থেকে লগআউট করলে (`DELETE customer/devices`), (গ) `portal_password` বদলালে বা `portal_enabled` বন্ধ হলে (টোকেনের সাথে), (ঘ) Expo যদি ওই টোকেনের বিপরীতে `DeviceNotRegistered` বলে (অ্যাপ আনইনস্টল)
- টোকেন কোনো লগে লেখা হয় না; `notification_logs` এ শুধু SMS থাকে
- অ্যাপের লগিনের টোকেন আলাদা টেবিলে নয় — আগের `personal_access_tokens` (Sanctum) এই কাজে ব্যবহার হয়, `name` = `device_name`, ability = `portal`

---

## ১৭. পরিবর্তনের লগ (Schema Changelog)

| তারিখ | ভার্সন | পরিবর্তন |
|---|---|---|
| 2026-12-19 | v0.1 | প্রাথমিক ডিজাইন খসড়া — সব মডিউল |
| 2026-12-19 | v0.2 | চার প্যানেলের লগিন: `roles.panel` কলাম, নতুন রোল `collector` ও `field_staff`; `customers` এ `portal_enabled`, `portal_last_login_at`, `remember_token` |
| 2026-12-19 | v0.2 (প্রয়োগ) | প্রথম migration: `branches`, `zones`, `areas`, `users`, spatie permission টেবিল (+`roles.panel`), `personal_access_tokens`, `settings`, `audit_logs`, `resellers`, `customers`। কোনো ডিজাইন বদল নেই। |
| 2026-12-19 | v0.2 (ডাটা) | টেবিল বদলায়নি। ৭টি permission ও ডিফল্ট রোল-অনুমতি seed; `settings.company` এর key তালিকা নির্ধারণ। |
| 2026-12-20 | v0.3 | নতুন টেবিল `backups`, `backup_restore_tests`। খসড়ার তুলনায় যোগ: `is_full`, `key_fingerprint`, `upload_error`, `created_by`; বাদ: `drive_file_id` (rclone পাথ দিয়ে কাজ করে)। permission `backup.view`, `backup.manage`। |
| 2026-12-20 | v0.5 | নতুন টেবিল `packages`, `customer_documents`, `customer_services`, `invoices`, `invoice_items`, `payments`, `payment_allocations`, `customer_transactions`; `customers.balance`। খসড়ার তুলনায়: `packages.validity_days` → `validity` + `validity_unit` (month/day/hour); `invoices` এ `paid_at`, `previous_expiry_at`, `note`, `created_by` (soft delete নয়, বাতিল = status); `payments` এ `unallocated`, `reference`, বাতিলের তিন কলাম, status verified/void; `invoice_items.item_type` এ `previous_due`; `customer_documents.name`। permission `customers`, `kyc`, `packages`, `billing` (`billing.collect` সহ)। |
| 2026-12-20 | v0.6 | নতুন টেবিল `reseller_transactions`। permission `resellers.view`, `resellers.manage`। |
| 2026-12-20 | v0.4 | নতুন টেবিল `alerts`, `server_metrics`। খসড়ার `device_alerts` বাদ, সব অ্যালার্ট `alerts` এ। permission `health.view`, `health.manage`। |
| 2026-12-22 | v0.7 (খসড়া) | ফাইনাল প্ল্যানের নতুন খসড়া টেবিল: `approval_requests`, `login_activities`, `user_scopes`, `reseller_package_rates`, `mfs_devices`, `mfs_inbox_messages`, `sms_batches`, `portal_notices`, `media_servers`, `wallets`, `wallet_transactions`, `settlements`, `vendor_payments`, `product_sales`, `product_sale_items`, `customer_devices`; `customer_services`, `invoices`, `invoice_items`, `tickets`, `notification_logs` এ নতুন কলামের খসড়া। কোনো migration হয়নি। 2FA বাধ্যতামূলক করায় টেবিল বদলায়নি। |
| 2026-12-23 | v0.9 | ধাপ ২ এর migration: নতুন টেবিল `login_activities`, `user_scopes`; `customers.left_at`। খসড়ার তুলনায়: `login_activities.status` এ `denied` (রোল/প্যানেল মেলেনি বা অ্যাকাউন্ট বন্ধ), `updated_at` নেই; `user_scopes` এ unique। permission `reports.view` (এডমিন, ম্যানেজার, অ্যাকাউন্ট্যান্ট)। রিপোর্টের জন্য আলাদা টেবিল লাগেনি। |
| 2026-12-23 | v0.8 | ধাপ ১ এর migration: নতুন টেবিল `approval_requests`, `reseller_package_rates`; `invoices.waived`, `customer_services.temp_extend_until`। খসড়ার তুলনায়: `approval_requests.type` এখন শুধু `bill_waiver`, `branch_id` null হতে পারে; লেজারে নতুন টাইপ লাগেনি (`adjustment`)। permission `billing.approve`; settings `billing.waiver_approval_above` (৫০০), `billing.temp_extend_max_days` (৩), `company.form_terms`। |
| 2026-12-23 | v1.1 | ধাপ ৪ এর migration: নতুন টেবিল `sms_templates` (৮টা অটো টেমপ্লেটসহ), `sms_batches`, `notification_logs`, `otp_codes`, `portal_notices`, `media_servers`, `notifications`; `customer_services.expiry_reminded_for`, `ticket_categories.system_key` (+ "প্যাকেজ পরিবর্তন" ধরন)। খসড়ার তুলনায়: টেমপ্লেটে `body_bn`/`body_en` এর বদলে একটা `body` আর `name`, key null হলে নিজের টেমপ্লেট; `sms_batches` এ `template_key`/`name` নেই, `finished_at` আছে; `notification_logs` এ খসড়ার সব নতুন কলাম, `cost` নেই, status এ `test`; `portal_notices` এ audience এর বদলে `panel` + branch/zone/area; `media_servers.note`। পরে `230100`: `otp_codes.expires_at` timestamp → datetime (MariaDB এর ON UPDATE এর কারণে ভুল কোডের পর ঠিক কোড চলত না)। permission `sms.view`, `sms.send`, `portal.manage`; settings গ্রুপ `sms`, `telegram` এ `daily_summary`, `daily_summary_time`। |
| 2026-12-23 | v1.2 | ধাপ ৫ এর migration `2026_12_23_235000`: নতুন টেবিল `payment_gateway_transactions`, `mfs_devices`, `mfs_inbox_messages` (খসড়ার তুলনায় বদল প্রতিটা টেবিলের নিচে)। সময়ের কলাম সব `dateTime` (MariaDB এর ON UPDATE এড়াতে)। `payments.gateway_transaction_id` এখন ব্যবহার হয়; `payments.method` এ নতুন মান sslcommerz, rocket, upay, test (কলাম আগের মতো string 20)। settings গ্রুপ `payment`: min_amount, max_amount, mfs_auto_approve, প্রতিটা গেটওয়ের `<gw>_enabled`, `<gw>_sandbox` ও তথ্য (password/secret/private key/store password এনক্রিপ্টেড)। নতুন অনুমতি নেই (billing.view, billing.collect, settings.manage দিয়েই)। |
| 2026-12-23 | v1.0 | ধাপ ৩ এর migration: নতুন টেবিল `ticket_categories` (৭টা শুরুর ধরনসহ), `tickets`, `ticket_comments`, `ticket_attachments`, `ticket_events`। খসড়ার তুলনায়: status এ `assigned` নেই (`assigned_to` থেকেই বোঝা যায়); `tickets` এ branch/zone/area/reseller (কাস্টমার থেকে কপি), `assigned_at`, `created_by`, `sla_breached_at`, `closed_at`, `rating`, `rating_note`, `rated_at`; source এখন phone / office / staff / reseller / portal (`auto` পরে NOC এর সাথে); ধরনে `priority`, `is_active`, `sort`; ফাইল এনক্রিপ্টেড। permission `tickets.view`, `tickets.manage` (ম্যানেজার, সাপোর্ট); settings গ্রুপ `tickets`। |
| 2026-12-23 | v1.3 | ধাপ ৬ এর migration `2026_12_24_000000`: ১৪টা নতুন টেবিল — `product_categories`, `products`, `warehouses`, `stock_balances`, `inventory_serials`, `stock_movements`, `vendors`, `purchase_orders`, `purchase_order_items`, `vendor_payments`, `vendor_transactions`, `product_sales`, `product_sale_items`, `customer_devices`। খসড়ার তুলনায়: টেকনিশিয়ানের মাল `holder_type` দিয়ে নয়, `warehouses.type = technician` দিয়ে; `products` এ `avg_cost`, `device_type`; `purchase_orders.received_total`; সাপ্লায়ার লেজার `vendor_transactions`; `product_sales.payment_mode` নেই (`paid` + `due`)। `invoice_items.type` এ নতুন মান product, rent, deposit। permission `inventory.view`, `inventory.manage`। |
| 2026-12-23 | v1.4 | ধাপ ৭ এর migration `2026_12_24_100000`: ১৩টা নতুন টেবিল — `accounts`, `money_accounts`, `journal_entries`, `journal_lines`, `vouchers`, `settlements`, `cash_counts`, `vendor_bills`, `dedicated_clients`, `dedicated_links`, `dedicated_invoices`, `dedicated_invoice_items`, `dedicated_payments`; ৬টা পুরোনো টেবিলে কলাম (§১১)। খসড়ার তুলনায়: `chart_of_accounts` → `accounts`, `bank_accounts` → `money_accounts`, `expenses` → `vouchers`; `fiscal_years` (বদলে হিসাব বন্ধের তারিখ, সেটিংসে) ও `wallets`/`wallet_transactions` (বদলে জার্নাল) লাগেনি |
| 2026-12-23 | v1.5 | ধাপ ৮ এর migration `2026_12_24_200000`: ৮টা নতুন টেবিল — `routers`, `network_sessions`, `service_usage_daily`, `ip_pools`, `ip_assignments`, `hotspot_vouchers`, `hotspot_voucher_batches`, `hotspot_voucher_sales`; `customer_services` এ ৭টা কলাম। খসড়ার তুলনায়: রাউটারে `mode` যোগ, `is_radius_enabled` নেই (RADIUS ধাপ ১০ এ), ভাউচারের বিক্রি আলাদা টেবিলে |
| 2026-12-23 | v1.6 | ধাপ ৯ এর migration `2026_12_24_300000`: ৪টা নতুন টেবিল — `network_devices`, `network_ports`, `onus`, `onu_signals`। খসড়ার তুলনায়: `olts` এর বদলে OLT ও switch এক টেবিলে; `olt_pon_ports` নেই (`onus.port` থেকে গোনা হয়); ইতিহাস ClickHouse এর বদলে MySQL এ; Telnet/SSH এর ঘর নেই |
| 2026-12-23 | v1.7 | ধাপ ১১ এর migration `2026_12_24_400000`: ৭টা নতুন টেবিল — `connection_requests`, `work_orders`, `work_order_photos`, `field_events`, `outages`, `outage_customers`, `noc_samples` ও `stock_movements.work_order_id` কলাম; SMS টেমপ্লেট `request_received` (চালু), `visit_scheduled` (বন্ধ)। permission `field.view/manage`, `outages.view/manage`। |
| 2026-12-26 | v1.8 | ধাপ ১২ এর migration `2026_12_24_500000`: ৬টা নতুন টেবিল — `map_nodes`, `fiber_cables`, `fiber_cores`, `splitters`, `splices`, `splice_ends`। খসড়ার তুলনায়: `splitter_ports` নেই, সব জোড়া এক নিয়মে `splice_ends` এ; কাস্টমারের জায়গা `customers.lat/lng` এ। permission `gis.view/manage`। |
| 2026-12-26 | v1.9 | ধাপ ১৩ এর migration `2026_12_24_600000`: ১১টা নতুন টেবিল — `departments`, `designations`, `employees`, `leave_types`, `leave_requests`, `attendances`, `hrm_holidays`, `employee_advances`, `salary_adjustments`, `payroll_runs`, `payslips`; ২টা হিসাবের খাত। খসড়ার তুলনায়: `salary_components` ও `employee_salary_components` এর বদলে `employees.salary_items`; `commissions` টেবিল নেই, কমিশন বেতনের সময় পেমেন্ট ও কাজ থেকে হিসাব হয় |
| 2026-12-26 | v2.0 | ধাপ ১৪ এর migration `2026_12_26_100000`: ৫টা নতুন টেবিল — `cms_pages`, `cms_banners`, `cms_faqs`, `contact_messages`, `api_clients`। খসড়ার তুলনায়: `cms_posts` নেই (`cms_pages.type`)। settings গ্রুপ `website`, `mail`; permission `cms.view/manage` |
| 2026-12-26 | v2.1 | migration `2026_12_26_200000`: `packages.features/is_popular/show_on_home`, `media_servers.on_website`; settings `website.content` (আগের `hero_title` এখানে এসেছে), `company.whatsapp` |
| 2026-12-26 | v2.2 | ধাপ ১০ এর migration `2026_12_27_100000`: `log_sources`, `nat_logs`, `syslogs`, `nat_plans`, `log_lookups`, `log_archives`। খসড়ার তুলনায়: `nat_port_blocks` এর বদলে `nat_plans`; ClickHouse এ `session_log` নেই (`network_sessions` ও `ip_assignments` ব্যবহার হয়); settings গ্রুপ `btrc`; permission `btrc.view/search/manage` |
| 2026-12-26 | v2.3 | migration `2026_12_28_100000`: `routers.auth/radius_secret/lan_interface`; FreeRADIUS এর ৮টা টেবিল (`nas`, `radcheck`, `radreply`, `radusergroup`, `radgroupcheck`, `radgroupreply`, `radacct`, `radpostauth`)। খসড়ার তুলনায় আলাদা `radius` ডাটাবেস নেই; settings `network.arp_lock` |
| 2026-12-26 | v2.4 | নতুন টেবিল নেই; settings `demo.manifest` (ডেমো তথ্যের আগের ও পরের শেষ id, বদলানো সেটিংস, ছবি) |
| 2026-12-26 | v2.5 | migration `2026_12_29_100000`: নতুন `trash_items`; `employees.photo`; SMS টেমপ্লেট `bill_link`, `receipt_link` |
| 2026-12-26 | v2.6 | migration `2026_12_30_100000`: `network_devices.snmp_v3`, `last_trap_at`; SMS টেমপ্লেট `hotspot_code`; settings `telegram.muted_alerts` (কোন ধরনের ঘটনায় Telegram যাবে না) |
| 2026-12-26 | v2.7 | ধাপ ১৫খ, migration `2026_12_31_100000`: নতুন `service_requests`; `field_events.subject_type` এ `service` |
| 2026-12-26 | v2.8 | ধাপ ১৫গ, migration `2026_12_31_200000`: `hotspot_voucher_sales.customer_id`, `new_customer`; `customers.status` এ `hotspot`; `hotspot_code` টেমপ্লেটে আইডি ও পাসওয়ার্ড (লেখা না বদলানো থাকলে) |
| 2026-12-27 | v2.9 | ধাপ ১৬, migration `2027_01_01_100000`: `routers.link`, `pull_key`, `pull_hash`, `hotspot_setup`; `host`, `username`, `password` এখন ফাঁকা থাকতে পারে |
| 2026-12-28 | v3.0 | নতুন টেবিল `router_interfaces`, `router_traffic_samples` (migration `2027_01_02_100000`) — মাইক্রোটিকের প্রতিটা ইন্টারফেসের RX/TX গ্রাফ ও তার ইতিহাস। settings `network.graph_minute_days` (৩), `graph_five_days` (৪৫), `graph_hour_days` (৭৩০)। নতুন permission লাগেনি (`network.view` / `network.manage`)। |
| 2027-01-02 | v3.1 | কাস্টমারের Android অ্যাপ: নতুন টেবিল `customer_app_devices` (migration `2027_01_09_100000`) — অ্যাপের Expo push টোকেন (§১৯)। অ্যাপের লগিনের জন্য নতুন টেবিল লাগেনি, আগের `personal_access_tokens` (Sanctum, ability `portal`) ব্যবহার হয়। নতুন permission বা settings নেই। |
| 2026-12-31 | v1.9 | `customer_services.expiry_reminded_offsets` (migration `2027_01_03_100000`) — মেয়াদ শেষের আগে একাধিক দিনে (ডিফল্ট ৭/৩/১) রিমাইন্ডার; settings `sms.expiry_reminder_days` এখন কমা দেওয়া তালিকা (আগে একটি সংখ্যা) |
| 2026-12-31 | v3.1 | `alerts.escalated_at` (migration `2027_01_04_100000`) — গুরুতর অ্যালার্ট বেশিক্ষণ খোলা থাকলে SMS গেছে কি না; settings `telegram.escalate_minutes` (১৫), `telegram.escalate_mobiles` |
| 2027-01-01 | v3.2 | নতুন টেবিল `referrals`, `coupons`, `coupon_redemptions` ও `customers.referral_code` (migration `2027_01_05_100000`) — রেফারেল পুরস্কার ও কুপনে ছাড়; settings গ্রুপ `referral` (enabled, reward_amount, reward_referred); নতুন permission লাগেনি (`customers.view/manage`, `billing.manage`) |
| 2027-01-01 | v3.4 | নতুন টেবিল `report_templates` (§১৮): সেভ করা রিপোর্ট — রিপোর্ট, ফিল্টার, কলাম ও সময়কাল নাম দিয়ে রাখা, চাইলে সবার জন্য খোলা। নতুন অনুমতি লাগেনি (`reports.view` দিয়েই) |
| 2027-01-01 | v3.3 | টেবিল বদলায়নি — নতুন settings গ্রুপ `upsell` (enabled, min_months, max_offers, allow_due, note): পোর্টালে প্যাকেজ আপগ্রেডের অফার |
| 2027-01-01 | v3.5 | মূসক (VAT): `invoices` এ `challan_no` + `challan_at` (migration `2027_01_07_100000`) — মূসক-৬.৩ কর চালানপত্র; `vendors.bin`, `vendor_bills.vat_amount` + `supplier_challan_no`, `purchase_orders.vat_amount` + `supplier_challan_no` (migration `2027_01_07_110000`) — মূসক-৬.১ ক্রয় হিসাব পুস্তকের জন্য ক্রয়ে ভ্যাট ও রেয়াত। নতুন permission লাগেনি (`accounts.view/manage`, `billing.view/manage`) |
| 2027-01-02 | v3.6 | টেবিল বদলায়নি — `notification_logs.status` এ নতুন মান `delivered` (প্রোভাইডারের ডেলিভারি রিপোর্টে ফোনে পৌঁছেছে), `delivered_at` এখন আসলেই বসে; নতুন settings key `sms.dlr_token` (ডেলিভারি রিপোর্টের webhook টোকেন) |
| 2027-01-02 | v3.7 | `network_devices` এ নতুন দুই কলাম (migration `2027_01_08_100000`): `cli` (text, nullable, encrypted array — OLT এর কমান্ড লাইনের Telnet লগিন `{host, port, user, password, enable}`) ও `cli_commands` (json, nullable — এই OLT এর জন্য বদলানো authorize / deregister / vlan কমান্ড)। ONU authorize, deregister ও VLAN বসানোর জন্য; নতুন permission লাগেনি (`network.view/manage`) |
| 2027-01-02 | v3.8 | টেবিল বদলায়নি — Telegram বটের দুইমুখী কথা: নতুন settings key `notification.telegram_webhook_secret` (encrypted; webhook এর গোপন টোকেন, ফাঁকা মানে বন্ধ) ও `notification.telegram_extra_chats` (আরও Chat ID)। নতুন permission লাগেনি (`health.manage`) |
