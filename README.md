# Smart ISP 365

ISP ব্যবসার ফুল অটোমেশন সফটওয়্যার — MikroTik, OLT/ONU, বিলিং, অনলাইন পেমেন্ট, Hotspot ভাউচার, GIS ফাইবার ম্যাপ, BTRC লগ, Accounts, Inventory, HRM ও Website।

**Stack:** React (Vite) · Laravel 12 · MySQL 8 · ClickHouse · Redis · FreeRADIUS

**URL:** http://localhost/smartisp · http://103.154.48.25/smartisp (প্রজেক্ট ফোল্ডার: `F:\web\htdocs\SmartISP365`)

## ডকুমেন্টেশন
| ফাইল | বিষয় |
|---|---|
| [plan.md](plan.md) | ১০ ফেজের মাস্টার প্ল্যান ও স্ট্যাটাস |
| [architecture.md](architecture.md) | সিস্টেম আর্কিটেকচার |
| [database_schema.md](database_schema.md) | ডাটাবেস স্কিমা |
| [UI.md](UI.md) | UI/UX ডিজাইন |
| [development_history.md](development_history.md) | কাজের ইতিহাস |
| [chat_history.md](chat_history.md) | চাহিদা ও সিদ্ধান্তের সারাংশ |
| [docs/go-live.md](docs/go-live.md) | চালু করার তালিকা ও সার্ভার নষ্ট হলে করণীয় |
| [docs/staff-guide.md](docs/staff-guide.md) | স্টাফ গাইড |

## ফোল্ডার
- `backend/` — Laravel 12 API। চালাতে: `cd backend && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate && php artisan serve`
- `frontend/` — React অ্যাপ (ওয়েবসাইট, Studio, কাস্টমার পোর্টাল, স্টাফ, রিসেলার)। বিল্ড: `cd frontend && npm install && npm run build` → `backend/public/app`; ডেভ: `npm run dev` (সাথে `php artisan serve`)

## URL (ডেভ)
| কী | URL |
|---|---|
| ওয়েবসাইট | http://localhost/smartisp/ |
| কাস্টমার লগিন | http://localhost/smartisp/login |
| এডমিন (Studio) | http://localhost/smartisp/studio |
| স্টাফ | http://localhost/smartisp/staff |
| রিসেলার | http://localhost/smartisp/reseller |

প্রথম সুপার এডমিন: `php artisan db:seed` (`.env` এর `SUPERADMIN_*` থেকে; পাসওয়ার্ড না দিলে random পাসওয়ার্ড তৈরি করে একবার দেখায়)।
- `deploy/` — সার্ভার, ব্যাকআপ, লগ সিস্টেম স্ক্রিপ্ট (শীঘ্রই)

## VS Code
`F:\web\htdocs\SmartISP365` ফোল্ডারটি খুলুন। Terminal → Run Task… থেকে: Frontend build (Ctrl+Shift+B), lint, Dev server (http://localhost:5173, hot reload), migrate, cache clear, route list, tests।
