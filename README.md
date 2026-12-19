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

## ফোল্ডার
- `backend/` — Laravel 12 API। চালাতে: `cd backend && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate && php artisan serve`
- `frontend/` — React অ্যাপ। চালাতে: `cd frontend && npm install && npm run dev` (backend ছাড়া UI দেখতে `.env.local` এ `VITE_DEMO_MODE=true`)
- `deploy/` — সার্ভার, ব্যাকআপ, লগ সিস্টেম স্ক্রিপ্ট (শীঘ্রই)
