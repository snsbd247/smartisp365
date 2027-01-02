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

## 2027-01-02 — Play Console: সব App content ঘোষণা সম্পূর্ণ (১১/১২ টাস্ক)
- **ফেজ:** ৫ক (কাস্টমার অ্যাপ — রিলিজ)
- **কী করা হয়েছে:**
  - Content ratings (IARC): category "All Other App Types", ৯টি প্রশ্নেই No → Save → রেটিং: ClassInd All ages, ESRB Everyone, PEGI 3, USK
  - Sign in details: "restricted = Yes", access name "Customer portal account" ও রিভিউয়ারের জন্য নির্দেশনা দেওয়া হয়েছে (গ্রাহক কোড + পোর্টাল পাসওয়ার্ড দিয়ে লগিন, self-registration নেই)
  - Target audience and content: 18 and over
  - Data safety: সংগ্রহ হয় (User IDs, Device or other IDs), তৃতীয় পক্ষের সাথে শেয়ার নয়, transit এ encrypted, উদ্দেশ্য App functionality + Account management + Developer communications — Step 5 Preview থেকে Save ("Change saved")
  - Store listing (default, en-US): নাম/বর্ণনা/আইকন/ফিচার গ্রাফিক/৫টি স্ক্রিনশট সেভ → স্ট্যাটাস "Ready to send for review"
  - App content overview: "Need attention" এখন খালি — সব ঘোষণা Actioned
- **পরিবর্তিত ফাইল:** (কোড পরিবর্তন নেই — সব Play Console এ)
- **টেস্ট:** Play Console dashboard: "11 of 12 complete"; app content overview এ কোনো declaration বাকি নেই
- **পরবর্তী কাজ:**
  1. মালিকের কাছ থেকে ১২ জন টেস্টারের Gmail তালিকা → closed testing track এ যোগ (Production এর জন্য ১২ টেস্টার × ১৪ দিন বাধ্যতামূলক)
  2. Sign in details এ রিভিউয়ারের জন্য একটা কাজ করা গ্রাহক কোড ও পোর্টাল পাসওয়ার্ড দিতে হবে (এখন খালি)
  3. "Select an app category and provide contact details" টাস্ক শেষ করা
- **সমস্যা/নোট:**
  - Store settings → Store listing contact details (email + website) বারবার ভরে "Save and publish" দিলে সঙ্গে সঙ্গে মান দেখায় ও POST 200 ফেরত আসে, কিন্তু পেজ রিলোড করলে ফিল্ড আবার খালি — তাই dashboard এ টাস্কটি এখনো unchecked। মালিককে নিজে একবার Play Console এ গিয়ে ওই ইমেইল/ওয়েবসাইট (ও চাইলে ফোন নম্বর) বসিয়ে সেভ করতে হতে পারে।
  - Publishing overview এ "Send app for review" এখনো lock — dashboard এর সব টাস্ক শেষ হলে খুলবে।

---

## 2027-01-02 — Play Console: App content ঘোষণা (Data safety, Trader status, App category)
- **ফেজ:** ৫ক (কাস্টমার অ্যাপ — রিলিজ)
- **কী করা হয়েছে:**
  - **Data safety** ঘোষণা সম্পূর্ণ ও সেভ — collect=Yes, encrypted in transit=Yes, অ্যাপে অ্যাকাউন্ট তৈরি হয় না, বাইরের অ্যাকাউন্টে লগিন=Yes (Out of app identification), ডাটা ডিলিশন রিকোয়েস্ট=No।
    ডাটা টাইপ: **User IDs** (Collected, not shared, not ephemeral, required — App functionality + Account management) ও **Device or other IDs** (Collected, not shared, not ephemeral, required — App functionality + Developer communications, push নোটিফিকেশনের জন্য)।
  - **Trader status** — "Yes, my trader status applies to this app" সেভ।
  - **Store settings → App category** = App / **Tools** সেভ।
- **পরিবর্তিত ফাইল:** কোড পরিবর্তন নেই (সব কাজ Play Console এ)
- **টেস্ট:** app-content/overview এ যাচাই — Data safety এখন "Edit declaration", Trader status তালিকা থেকে সরে গেছে
- **পরবর্তী কাজ (মালিকের হাতে):**
  1. **Sign in details** — রিভিউয়ারের জন্য লাইভ সার্ভারে কাজ করা একটা টেস্ট গ্রাহক কোড ও পাসওয়ার্ড দিতে হবে
  2. **Content ratings** — IARC প্রশ্নমালায় যোগাযোগের ইমেইল ও শর্তাবলীতে সম্মতি মালিককেই দিতে হবে
  3. **Target audience and content** — Sign in details শেষ হলে খুলবে
  4. **Store settings → Contact details** — পাবলিক ইমেইল (যেমন support@smartispapp.com) দিতে হবে
  5. Production এর জন্য **১২ জন opted-in টেস্টার × ১৪ দিন ক্লোজড টেস্ট** (এখন ০ টেস্টার)
- **সমস্যা/নোট:** Data safety ফর্মের প্রথম ড্রাফট সেভ হয়নি; "Other" চেকবক্সের বাধ্যতামূলক বর্ণনা ফাঁকা থাকায় Next আটকে ছিল — "Other" সরিয়ে "Out of app identification" রাখায় সমাধান হয়।

## 2027-01-02 — Google Play এ অ্যাপ পাবলিশ (Internal testing) ও গোপনীয়তা নীতির পাতা
- **ফেজ:** ৫ক (কাস্টমার অ্যাপ — রিলিজ)
- **কী করা হয়েছে:**
  - v1.1.0 (versionCode 2) এর signed **AAB** (৩৮.৫ MB) ও **APK** (৬৭.৭ MB) তৈরি ও যাচাই — `aapt dump badging` (package `com.smartisp365.app`, minSdk 24, target 36), `apksigner verify` ও `jarsigner -verify` দুটোই পাস; APK এ `AD_ID` পারমিশন নেই।
  - মালিকের Chrome এ Google Play Console এ অ্যাপ তৈরি (app ID `4974683725972063302`), **Internal testing** ট্র্যাকে v1.1.0 পাবলিশ ("Available to internal testers")।
  - **Store listing** (en-US): নাম, short/full description, ৫১২×৫১২ আইকন, ১০২৪×৫০০ ফিচার গ্রাফিক, ৫টা ফোন স্ক্রিনশট (৯:১৬ তে প্যাড করা ১২৬২×২২৪৪) — সেভ হয়েছে।
  - **App content ঘোষণা সম্পন্ন:** Ads (বিজ্ঞাপন নেই), Advertising ID (ব্যবহার হয় না), Government apps (না), Health apps (কোনো স্বাস্থ্য ফিচার নেই), Privacy policy URL। "Need attention" ১১ → ৬।
  - **নতুন পাবলিক পাতা** `https://smartispapp.com/privacy` — `mobile/PRIVACY.md` থেকে বানানো স্ট্যাটিক blade পাতা (বাংলা + English), Studio/CMS লগিন ছাড়াই চলে, Play Console এ এই URL বসানো হয়েছে।
- **পরিবর্তিত ফাইল:** `backend/routes/web.php`, `backend/resources/views/privacy.blade.php` (নতুন), `development_history.md`, `plan.md`, `chat_history.md`
- **টেস্ট:** লোকাল `/privacy` → 200; লাইভ `https://smartispapp.com/privacy` → 200; deploy এর পর `/up` → 200
- **পরবর্তী কাজ:** বাকি ৬টা ঘোষণা মালিকের সিদ্ধান্তের অপেক্ষায় — Sign in details (রিভিউয়ারের জন্য টেস্ট অ্যাকাউন্ট), Content ratings, Target audience, **Data safety**, Financial features, Trader status। তারপর Publishing overview → "Send for review"। Production এ যেতে আগে **১২ জন টেস্টার নিয়ে ১৪ দিনের ক্লোজড টেস্ট** লাগবে (personal অ্যাকাউন্ট)।
- **সমস্যা/নোট:** Play Console এ সাধারণ `click` প্রায়ই কাজ করে না — radio তে `focus()+Space`, বোতামে `focus()+Enter` বা আসল `mouse.down/up` লাগে; টেক্সট ফিল্ডে keyboard একেবারেই পৌঁছায় না, `locator.fill()` লাগে। keystore হারালে আপডেট দেওয়া যাবে না — `C:\Users\Administrator\SmartISP365-release-key\` এর ব্যাকআপ জরুরি।

---

## 2027-01-02 — কাস্টমার অ্যাপ v1.1: লাইভ গ্রাফ, ONU সিগন্যাল, সংযোগের বিস্তারিত ও হিসাব
- **ফেজ:** ৫ক (কাস্টমার পোর্টালের নতুন অংশ — মোবাইল অ্যাপ)
- **কী করা হয়েছে:** মালিক জানিয়েছেন অ্যাপে ONU এর লেজার ও লাইভ স্পিড দেখা যাচ্ছে না, আর চেয়েছেন — লাইভ গ্রাফে এখনকার গতি (আলাদা স্পিড টেস্ট ছাড়াই), কানেকশনের ডিটেইল, বিলিং হিস্ট্রি, ৩০ দিনের ব্যবহার, টিকিট, ONU এর ডিটেইল ও পাওয়ার, আর লগিন/নোট হিস্ট্রি।
  - **আগে কারণ বের করা হয়েছে (লাইভ সার্ভারে শুধু SELECT):** কোড ঠিকই ছিল — লাইভের তিনটা রাউটার ও চারটা OLT সবই **ডেমো/সিড ডাটা** (হোস্ট `192.0.2.x`, RFC 5737 TEST-NET), তাই `LiveSpeed` সবসময় `null` আর `usage_daily` 2026-12-26 এ থেমে আছে। আসল হার্ডওয়্যার বসানোর দিনই সব দেখাবে; ততদিন অ্যাপে **কেন দেখা যাচ্ছে না** লেখা থাকবে।
  - **ব্যাকএন্ড (`Portal` মডিউল):** তিনটা নতুন endpoint — `GET customer/services/{id}/connection` (IP, MAC, রাউটার, এলাকা, আপটাইম, মেয়াদ, প্যাকেজের সীমা, ৩০ দিনের usage), `/device` (ONU এর summary + ভালো/দুর্বল/খারাপ + OLT ও PON পোর্ট + শেষ ৭ দিনের সিগন্যাল), `/sessions` (পেজ করা লগিন হিস্ট্রি — কখন উঠল/নামল, কতক্ষণ, কত ডাটা)। `live` এ যোগ হয়েছে `onu` (এখনকার rx/olt_rx/tx ও মান) এবং `unavailable` (`no_router` / `offline` / `router_unreachable`)। সবগুলোতে মালিকানা যাচাই — অন্য কারও id দিলে 404। OLT বা রাউটারে সরাসরি যায় না, শুধু DB এর শেষ poll করা মান।
  - **অ্যাপ:** নতুন `src/hooks/useLive.js` (প্রতি ৩ সেকেন্ডে গতি, শেষ ২০টা মান জমা, অ্যাপ পেছনে গেলে পোলিং বন্ধ) ও `src/components/SpeedGraph.jsx` (**বাড়তি লাইব্রেরি ছাড়া**, শুধু `View` দিয়ে — ডাউনলোড সবুজ, আপলোড নীল, স্কেলে প্যাকেজের সীমা)। ব্যবহার ট্যাবে উপরে বড় করে এখনকার ডাউনলোড/আপলোড + লাইভ গ্রাফ + ONU সিগন্যাল। নতুন স্ক্রিন `app/service/[id].jsx` — কানেকশন, ডিভাইস (ONU) ও লগিন হিস্ট্রি তিনটা কার্ডে, সাথে ৭ দিনের সিগন্যাল গ্রাফ। বিল ট্যাবে তৃতীয় ভাগ **হিসাব** (`customer/ledger`)। সব নতুন লেখা বাংলা + English (`src/i18n/`)।
  - `mobile/app.json` — `version` 1.1.0, `android.versionCode` 2।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Portal/Http/Controllers/PortalController.php`, `backend/app/Modules/Portal/routes.php`, `backend/tests/Feature/CustomerPortalTest.php`, `mobile/app.json`, `mobile/app/_layout.jsx`, `mobile/app/(tabs)/usage.jsx`, `mobile/app/(tabs)/bills.jsx`, `mobile/app/service/[id].jsx` (নতুন), `mobile/src/hooks/useLive.js` (নতুন), `mobile/src/components/SpeedGraph.jsx` (নতুন), `mobile/src/i18n/{bn,en}.js`, `architecture.md`, `UI.md`, `plan.md`, `development_history.md`, `chat_history.md`
- **টেস্ট:** `php artisan test --filter=CustomerPortalTest` → **১২ পাস (২২৫ assertion)**; নতুন টেস্ট `test_connection_device_and_sessions_are_only_for_own_line` — অন্য গ্রাহকের সার্ভিসে তিনটাতেই 404, আর রাউটার/ONU না থাকলে `unavailable` কোড আসে। `--filter=Portal` → ২১ পাস। অ্যাপের বদলানো ছয়টা ফাইল `babel-preset-expo` দিয়ে কম্পাইল ✔, দুই ভাষার ডিকশনারি parse ✔
- **পরবর্তী কাজ:** নতুন AAB ও APK বিল্ড (v1.1.0, versionCode 2) → Play Console এ আপলোড। বাকি: প্রাইভেসি পলিসির পাবলিক লিংক, ২+ ফোন স্ক্রিনশট, Data safety ফর্ম, কনটেন্ট রেটিং।
- **সমস্যা/নোট:** গ্রাফের জন্য `react-native-svg` যোগ করা হয়নি (নতুন dependency = নেটিভ রিবিল্ড), তাই গ্রাফ শুধু `View` দিয়ে আঁকা। আসল রাউটার ও OLT না বসানো পর্যন্ত লাইভ স্পিড ও সাম্প্রতিক ব্যবহার ডেমো সার্ভারে শূন্যই থাকবে।

---

## 2027-01-02 — অ্যাপের নিজস্ব আইকন ও Play Store এর ফিচার গ্রাফিক
- **ফেজ:** ৫ক (কাস্টমার পোর্টালের নতুন অংশ — মোবাইল অ্যাপ)
- **কী করা হয়েছে:** মালিক বলেছেন "আইকন বদলে দাও" — অ্যাপে Expo টেমপ্লেটের ডিফল্ট আইকন ছিল। মালিকের আলাদা লোগো ফাইল নেই, তাই ওয়েবসাইটের ব্র্যান্ড রঙেই (গাঢ় নীল `#071C35`, সবুজ `#20C875`) নতুন মার্ক আঁকা হয়েছে — সিগন্যালের তিনটি চাপ ও নিচে বিন্দু।
  - `mobile/assets/` এর ছয়টা ছবি নতুন করে তৈরি: `icon.png` (1024, নেভি পটভূমিতে সবুজ মার্ক), adaptive icon এর তিন স্তর (background নেভি, foreground ও monochrome মার্ক — ৬৬% safe zone মেনে ৫০% মাপে), `splash-icon.png`, `favicon.png`।
  - `mobile/app.json` — `android.adaptiveIcon.backgroundColor` টেমপ্লেটের `#E6F4FE` থেকে ব্র্যান্ডের `#071C35`।
  - বিল্ড কপিতে (`C:\mb`) generated `res/mipmap-*` ও `drawable-*/splashscreen_logo.png` সরাসরি নতুন করে লেখা হয়েছে (prebuild চালালে `.cxx` ক্যাশ হারাত), `values/colors.xml` এর `iconBackground` ও বদলানো হয়েছে।
  - Play Store লিস্টিং এর দুটো ছবি বানানো হয়েছে (repo তে নয়, `Downloads` এ): `SmartISP365-play-icon-512.png` ও `SmartISP365-feature-graphic-1024x500.png`। বাংলা লেখা PIL এ যুক্তাক্ষর ভাঙে (Raqm নেই) বলে ফিচার গ্রাফিকটা HTML + Hind Siliguri দিয়ে ব্রাউজারে রেন্ডার করে স্ক্রিনশট নেওয়া হয়েছে।
- **পরিবর্তিত ফাইল:** `mobile/assets/*.png` (৬টা), `mobile/app.json`, `architecture.md`, `plan.md`, `development_history.md`, `chat_history.md`
- **টেস্ট:** `gradlew assembleRelease bundleRelease` (নেটিভ CMake টাস্ক `-x` দিয়ে বাদ) → **BUILD SUCCESSFUL in 4m 38s**। APK ৭০,৯৮৬,৩৭২ বাইট, AAB ৪০,৩৯৪,৩৭০ বাইট। `apksigner verify --print-certs` → `CN=Smart ISP 365, ... C=BD` ✔। APK থেকে খুলে দেখা গেছে adaptive icon এর তিন স্তরই (নেভি, সবুজ, সাদা) ৪৩২px এ ঢুকেছে ✔
- **পরবর্তী কাজ:** Play Console এ আপলোড। মালিকের ডেভেলপার অ্যাকাউন্ট আগে থেকেই আছে (Sagor Khan, personal)। বাকি: প্রাইভেসি পলিসির পাবলিক লিংক, ২+ ফোন স্ক্রিনশট, Data safety ফর্ম, কনটেন্ট রেটিং।

---

## 2027-01-02 — Play Store এর জন্য release keystore, AAB ও গোপনীয়তা নীতি
- **ফেজ:** ৫ক (কাস্টমার পোর্টালের নতুন অংশ — মোবাইল অ্যাপ)
- **কী করা হয়েছে:** মালিক জানিয়েছেন "অ্যাপ এটা প্লে স্টোরে আপলোড হবে"। Play Store APK নেয় না, AAB নেয়, আর debug keystore দিয়ে সাইন করা বিল্ড গ্রহণ করে না — তাই:
  - আসল **release keystore** (RSA 2048, ১০,০০০ দিন) বানানো হয়েছে `C:\Users\Administrator\SmartISP365-release-key\` এ, সাথে `keystore.properties`। **repo এর বাইরে**, পাসওয়ার্ড কোথাও commit হয়নি।
  - `mobile/plugins/with-release-signing.js` — Expo config plugin, release বিল্ডে ওই keystore বসায়; পাসওয়ার্ড বাইরের ফাইল থেকে পড়ে (`SMARTISP_KEYSTORE_PROPERTIES` env দিয়ে পথ বদলানো যায়)। ফাইলটা না থাকলে বিল্ড ভাঙে না, debug keystore দিয়েই চলে।
  - ABI তে `x86_64` যোগ (Chromebook ও এমুলেটর), সাথে `armeabi-v7a`, `arm64-v8a`।
  - `bundleRelease` দিয়ে **AAB** তৈরি (~৩৮.৮ MB)। একই keystore দিয়ে sideload এর APK ও আবার বানানো হয়েছে।
  - `mobile/PRIVACY.md` — গোপনীয়তা নীতির খসড়া (বাংলা + ইংরেজি)। Play Console এ URL বাধ্যতামূলক; ওয়েবসাইটের `/page/:slug` দিয়ে (slug `privacy`) বসানো যাবে।
- **পরিবর্তিত ফাইল:** `mobile/plugins/with-release-signing.js` (নতুন), `mobile/PRIVACY.md` (নতুন), `mobile/app.json`, `architecture.md`, `plan.md`, `development_history.md`, `chat_history.md`
- **টেস্ট:** `gradlew bundleRelease` — BUILD SUCCESSFUL; `jarsigner -verify -certs app-release.aab` → `jar verified`, `CN=Smart ISP 365` (debug keystore নয়); AAB এর ভেতরে `base/assets/index.android.bundle` ও তিন ABI এর সব `.so` আছে
- **পরবর্তী কাজ:** মালিকের দিক থেকে — Google Play Developer অ্যাকাউন্ট, গোপনীয়তা নীতি সাইটে বসানো, স্টোর লিস্টিং (আইকন 512×512, ফিচার গ্রাফিক 1024×500, ২+ স্ক্রিনশট), Data safety ফর্ম, কনটেন্ট রেটিং, Play কে টেস্ট গ্রাহকের লগিন
- **সমস্যা/নোট:** **keystore ফোল্ডারটা হারালে Play Store এ ওই অ্যাপের আর কোনো আপডেট দেওয়া যাবে না** — ব্যাকআপ আবশ্যক। প্রতিবার নতুন আপলোডে `version` ও `versionCode` বাড়াতে হবে। অ্যাপের আইকন এখনো Expo টেমপ্লেটের — মালিকের লোগো দিয়ে বদলানো ভালো।

## 2027-01-02 — কাস্টমার অ্যাপের release APK লোকালি তৈরি
- **ফেজ:** ৫ক (কাস্টমার পোর্টালের নতুন অংশ — মোবাইল অ্যাপ)
- **কী করা হয়েছে:** মালিকের নির্দেশ ছিল "JDK আর Android SDK বসিয়ে লোকালি APK বানাও"। Microsoft OpenJDK 17 ও Android SDK (cmdline-tools, platform-tools, android-36, build-tools 36.0.0) বসিয়ে `expo prebuild` দিয়ে `android/` তৈরি করে Gradle দিয়ে release APK বানানো হয়েছে। তিনটা আলাদা সমস্যা পেরোতে হয়েছে:
  ১. **worklets ম্যাক্রো** — expo-modules-core 58.2.4 `WORKLETS_STABLE_API_TARGET` দেয় না, অথচ react-native-worklets 0.15 সেটা দাবি করে। `mobile/plugins/with-worklets-stable-api.js` নামে Expo config plugin বানিয়ে root `build.gradle` এ ম্যাক্রোটা যোগ করা হয়েছে। Groovy → CMake → ninja → cmd প্রতিটি ধাপ একটা করে ব্যাকস্ল্যাশ খায়, তাই ছয়টা ব্যাকস্ল্যাশ দিতে হয়েছে (নইলে C++ `0.15.0` কে ভগ্নাংশ সংখ্যা ধরে)।
  ২. **Windows এর ২৬০ অক্ষরের পথসীমা** — `F:\web\htdocs\...` থেকে reanimated ও gesture-handler এর C++ অবজেক্ট ফাইল বানানো যায় না। প্রজেক্ট `C:\mb` তে কপি করে বিল্ড করা হয়েছে (junction চলে না — Expo CLI দুই ড্রাইভ মেলাতে পারে না)। তাতেও gesture-handler এর codegen পথ (শুধু relative অংশই ২৫৪ অক্ষর) বাকি ছিল; `LongPathsEnabled` ও `CMAKE_OBJECT_PATH_MAX` কাজ করেনি, তাই `.cxx` এর ABI ফোল্ডারে junction (`C:\x1`, `C:\x2`) বানিয়ে সেখান থেকে ninja চালিয়ে নেটিভ অংশ বিল্ড করে, শেষে নেটিভ টাস্ক বাদ দিয়ে (`-x ":app:buildCMakeRelWithDebInfo[...]"`) APK প্যাকেজ করা হয়েছে।
  ৩. **ABI** — ৪টার বদলে `armeabi-v7a,arm64-v8a` (সময় ও সাইজ দুটোই কমে)।
- **পরিবর্তিত ফাইল:** `mobile/plugins/with-worklets-stable-api.js` (নতুন), `mobile/app.json` (plugins এ যোগ), `architecture.md` (নতুন "APK কীভাবে বানাবেন" অংশ), `plan.md`, `development_history.md`, `chat_history.md`
- **টেস্ট:** `gradlew assembleRelease` — BUILD SUCCESSFUL; APK যাচাই: প্যাকেজ `com.smartisp365.app` 1.0.0, minSdk 24, targetSdk 36, ভেতরে `assets/index.android.bundle` ও দুই ABI এর সব `.so` (appmodules, reanimated, worklets ইত্যাদি) আছে। ফাইল: `C:\Users\Administrator\Downloads\SmartISP365-customer-1.0.0.apk` (~৪৫ MB)
- **পরবর্তী কাজ:** আসল ফোনে অ্যাপ যাচাই (লগিন, লাইভ স্পিড, পেমেন্ট, push)। Play Store এ দিতে হলে আলাদা release keystore — এখন RN টেমপ্লেটের debug keystore দিয়ে সাইন হচ্ছে, যা sideload এর জন্য যথেষ্ট।
- **সমস্যা/নোট:** `android/` ফোল্ডার ও `C:\mb` কপি commit হয়নি (generated); `expo prebuild` দিলে আবার তৈরি হয়। মেশিনে `LongPathsEnabled` 1 করা হয়েছে (ninja নিজে কাজে লাগায় না, কিন্তু অন্য টুলের জন্য ক্ষতি নেই)।

## 2027-01-02 — কাস্টমারের জন্য নেটিভ Android অ্যাপ (`mobile/`), টোকেন লগিন ও push নোটিফিকেশন
- **ফেজ:** ৫ক (কাস্টমার পোর্টালের নতুন অংশ — মোবাইল অ্যাপ)
- **কী করা হয়েছে:** মালিকের চাহিদা ছিল — "কাজ শেষ হলে কাস্টমার এর জন্য একটা এপ তৈরি করবে", "ন্যাটিভ এপ হলে ভালো হয়। কিন্তু অনলাইনে ডাটা আপডেট হলে কাস্টমার এপ এও আপডেট হয়ে যাবে"। তাই পোর্টালের PWA এর পাশাপাশি আলাদা একটা **নেটিভ Android অ্যাপ** বানানো হয়েছে। অ্যাপ নিজের কোনো ডাটা রাখে না — সব তথ্য লাইভ সার্ভারের `/api/v1/customer/*` থেকেই পড়ে, তাই অফিসে কিছু বদলালে অ্যাপেও সাথে সাথে বদলায়।
  - **নতুন ফোল্ডার `mobile/`:** Expo SDK 58, React Native 0.88, `expo-router`, পুরোটাই **JavaScript** (TypeScript নয়)। android package `com.smartisp365.app`, scheme `smartisp`। **API এর ঠিকানা কোডে হার্ডকোড নয়** — `app.json` এর `extra.apiUrl` (লাইভ `https://smartispapp.com/api/v1`) ও `extra.devApiUrl` (এমুলেটর থেকে `http://10.0.2.2/smartisp/api/v1`)।
  - **কাঠামো:** `app/login.jsx`, `app/_layout.jsx` (AuthProvider + `<Stack.Protected>` গার্ড), `app/(tabs)/{_layout,index,bills,usage,support,profile}.jsx`, `app/ticket/[id].jsx`; `src/api/{config,token,client,auth}.js` (client এ `get/post/del`, `Authorization: Bearer`, `X-Lang` হেডার, ৪০১ হলে আপনা-আপনি লগআউট), `src/state/AuthContext.jsx`, `src/hooks/useApi.js`, `src/i18n/{index,bn,en}.js` (বাংলা ডিফল্ট), `src/theme.js` (লাইট/ডার্ক), `src/format.js` (বাংলা অঙ্ক, টাকা, তারিখ, Mbps, বাইট), `src/push.js`, `src/components/{Screen,Card,Button,Field,Loading,Empty,ErrorView,Row,Badge}.jsx`।
  - **স্ক্রিন (৫ ট্যাব):** হোম (প্রোফাইল, প্যাকেজ, মেয়াদ, বকেয়া, নোটিশ, **প্রতি ৫ সেকেন্ডে লাইভ স্পিড**) · বিল (ইনভয়েস ও পেমেন্টের তালিকা; অনলাইন পেমেন্টে `POST customer/pay` এর `url` ফোনের ব্রাউজারে খোলে) · ব্যবহার (৩০ দিনের দৈনিক ডাটা + লাইভ স্পিড) · সাপোর্ট (টিকেটের তালিকা, নতুন টিকেট; বিস্তারিত স্ক্রিনে timeline, উত্তর, আবার খোলা, রেটিং) · প্রোফাইল (তথ্য, ভাষা বদল, নোটিফিকেশন চালু, লগআউট)।
  - **অ্যাপের জন্য আলাদা API বানাতে হয়নি** — পোর্টালের এন্ডপয়েন্টগুলোই ব্যবহার হয়; শুধু নিচের তিনটা জিনিস যোগ হয়েছে।
- **১) টোকেন লগিন:** `POST customer/login` ও `POST customer/auth/otp/login` এ ঐচ্ছিক `device_name` (সর্বোচ্চ ৬৪ অক্ষর) দিলে সেশন তৈরি হয় না, বদলে **Sanctum personal access token** (`portal` ability) বানিয়ে `data.token` এ আসে; একই নামের পুরোনো টোকেন আগে মুছে যায়। `EnsurePanel` middleware এর কাস্টমার অংশ এখন আগে সেশন দেখে, না পেলে Bearer টোকেন দেখে (`portal` ability + `canUsePortal()`)। **`portal_password` বদলালে বা `portal_enabled` বন্ধ হলে ওই কাস্টমারের সব টোকেন ও push ডিভাইস মুছে যায়** — তখন ফোন আপনা-আপনি লগআউট।
- **২) লাইভ স্পিড:** নতুন `GET /api/v1/customer/services/{id}/live` → `{at, online, up|null, down|null}` (ভেতরে `Network/Services/LiveSpeed`)। অন্যের সার্ভিস চাইলে 404; রাউটার বাছা না থাকলে বা পৌঁছানো না গেলেও **200** আসে (`up`/`down` `null`), তাই প্রতি ৫ সেকেন্ডের পোলিংয়ে অ্যাপে কোনো এরর দেখায় না।
- **৩) Push নোটিফিকেশন (Expo Push):** নতুন টেবিল **`customer_app_devices`** (`customer_id` FK cascade, `token` unique, `platform` ডিফল্ট `android`, `app_version`, `last_seen_at`, timestamps)। অ্যাপ চালু হলে টোকেন `POST customer/devices` এ পাঠায় (টোকেন অবশ্যই `ExponentPushToken[...]`, নাহলে 422; `throttle:sensitive`), লগআউটে `DELETE customer/devices`। `PushNotifier::toCustomer()` প্রতিটা ডিভাইসের জন্য `SendPush` job ছাড়ে (কিউ `notifications`, `afterCommit`)। `CustomerNotifier::notify()` থেকে এখন SMS এর সাথে push ও যায় — `data.type`: `bill_created`, `payment_received`, `expiry_reminder`, `service_suspended`, `service_reactivated`, `ticket_created`, `ticket_resolved`। Expo `DeviceNotRegistered` বললে ওই সারি মুছে যায় (অ্যাপ আনইনস্টল হলে নিজেই পরিষ্কার)। **push টোকেন কখনো লগ করা হয় না।**
- **পরিবর্তিত ফাইল:**
  - নতুন ফোল্ডার `mobile/` (উপরের সব ফাইল)
  - নতুন: `backend/app/Modules/Notification/Models/CustomerAppDevice.php`, `Notification/Http/Controllers/CustomerDeviceController.php`, `Notification/Services/PushNotifier.php`, `Notification/Jobs/SendPush.php`, `backend/database/migrations/2027_01_09_100000_create_customer_app_devices.php`, `backend/tests/Feature/PushNotificationTest.php`
  - বদলেছে: `Core/Http/Middleware/EnsurePanel.php`, `Customer/Http/Controllers/CustomerAuthController.php`, `Customer/Models/Customer.php`, `Notification/Services/CustomerNotifier.php`, `Notification/routes.php`, `Portal/Http/Controllers/PortalController.php`, `Portal/routes.php`, `backend/lang/en/text.php`, `backend/tests/Feature/CustomerPortalTest.php`
- **ডাটাবেস:** একটাই নতুন টেবিল `customer_app_devices`; লগিনের টোকেন আগের `personal_access_tokens` (Sanctum) এই ব্যবহার হয়, নতুন কলাম লাগেনি
- **টেস্ট:** `PushNotificationTest` (নতুন) ও `CustomerPortalTest` (টোকেন লগিন ও `/live` সহ)
- **পরবর্তী কাজ:** **APK বানানো** — মালিক: "শেষ হলে APK বানিয়ে দাও"। `cd mobile && eas build -p android --profile preview` (Expo অ্যাকাউন্টে লগিন লাগবে); তারপর আসল ফোনে লগিন, পেমেন্ট ও নোটিফিকেশন যাচাই
- **সমস্যা/নোট:** Expo push লাগে Expo এর সার্ভার হয়ে, তাই ফোনে ইন্টারনেট থাকতে হবে; এমুলেটরে (Expo Go) push টোকেন পাওয়া যায় না, আসল ফোন বা dev build লাগে। ডেভেলপমেন্টে এমুলেটর থেকে এই পিসিতে ঢুকতে হয় `10.0.2.2` দিয়ে, `localhost` দিয়ে নয়।

## 2027-01-02 — `/customer` এ এখনকার লাইভ স্পিড ও ONU এর সিগন্যাল
- **ফেজ:** ৪ (SMS ও নোটিফিকেশন — Telegram বটের বাড়তি তথ্য)
- **কী করা হয়েছে:** মালিকের চাহিদা ছিল — "`/customer` দিলে গ্রাহক কত স্পিড পাচ্ছে আর ONU এর এখনকার সিগন্যাল কত, সেটাও দেখাবে"। তাই Telegram এর `/customer <কোড|মোবাইল>` এর উত্তরে নতুন লাইন যোগ হয়েছে:
  - **প্যাকেজের স্পিড:** প্যাকেজের লাইনেই download/upload Mbps।
  - **এখনকার লাইভ স্পিড:** রাউটার থেকে সরাসরি পড়া — PPPoE হলে গ্রাহক অনলাইন থাকলে তার interface এর `/interface/monitor-traffic` (`once`), নাহলে গ্রাহকের IP এর simple queue এর `rate`; সাথে অনলাইন/অফলাইন।
  - **ONU এর সিগন্যাল:** ওই গ্রাহকের ONU এর `rx_power` (dBm) ও অবস্থা, সাথে OLT সেটিংসের `signal_warn` / `signal_bad` ধরে ভালো / দুর্বল / খারাপ।
- **নতুন সার্ভিস `Network/Services/LiveSpeed.php`:** `SessionController::live()` এ যে কোডটা ছিল (রাউটার বাছা, PPPoE হলে monitor-traffic নাহলে simple queue) সেটা এখানে সরানো হয়েছে, যাতে লাইভ গ্রাফ আর বট একই জায়গা থেকে পড়ে। **API অপরিবর্তিত** — `GET network/sessions/{service}/live` এর পথ ও response আগের মতোই। মেথড: `for($service)` (নিরাপদ মোড়ক, কখনো ব্যতিক্রম ছোঁড়ে না), `router($service)`, `rates($service, $client)` (রাউটার খোলা থাকা অবস্থায় নিচু স্তরের পাঠ), ধ্রুবক `TIMEOUT = 5` সেকেন্ড।
- **রাউটার/OLT না থাকলে কী হয়:** চালু রাউটার বাছা না থাকলে, লাইন অফলাইন হলে, বা ৫ সেকেন্ডে রাউটারে পৌঁছানো না গেলে `LiveSpeed::for()` `null` ফেরে আর **বট চুপচাপ শুধু লাইভ স্পিডের লাইনটা বাদ দেয়** — বাকি তথ্য (নাম, প্যাকেজ, বকেয়া, মেয়াদ) ঠিকই যায়, কোনো এরর বার্তা যায় না। একইভাবে ওই গ্রাহকের ONU না থাকলে বা সিগন্যাল পড়া না থাকলে সিগন্যালের লাইনও বাদ পড়ে।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Network/Services/LiveSpeed.php` (নতুন), `backend/app/Modules/Network/Http/Controllers/SessionController.php` (`live()` এখন `LiveSpeed` ব্যবহার করে), `backend/app/Modules/Notification/Services/TelegramBot.php` (`customer()` এ নতুন লাইন)
- **ডাটাবেস:** নতুন টেবিল বা কলাম নেই — যা দরকার (`customer_services`, `onus.rx_power`) সব আগেই আছে
- **টেস্ট:** Telegram বট ও লাইভ স্পিডের টেস্ট
- **পরবর্তী কাজ:** নেই
- **সমস্যা/নোট:** লাইভ স্পিড প্রতিবার রাউটারে সংযোগ করে, তাই উত্তর আসতে এক-দুই সেকেন্ড বেশি লাগতে পারে; রাউটার দূরে বা ব্যস্ত হলে ওই লাইনটা এমনিতেই বাদ যাবে।

## 2027-01-02 — Telegram বট এখন দুইমুখী (webhook দিয়ে কমান্ডের উত্তর)
- **ফেজ:** ৪ (SMS ও নোটিফিকেশন — Telegram এর বাকি অংশ)
- **কী করা হয়েছে:** আগে Telegram এ শুধু সার্ভার থেকে খবর যেত। এখন বটকে কমান্ড লিখলে সাথে সাথে উত্তর আসে — মালিক মোবাইল থেকেই সার্ভার, গ্রাহক, ONU ও কালেকশনের অবস্থা দেখতে পারেন।
  - **`Services/TelegramBot.php` (নতুন):** `enable()` ৪৮ অক্ষরের গোপন টোকেন বানিয়ে Telegram এর `setWebhook` ডাকে (`url` = `APP_URL/api/v1/telegram/{secret}`, `secret_token` = একই টোকেন, `allowed_updates` = শুধু `message`, `drop_pending_updates`), টোকেন রাখে `settings` এর `notification.telegram_webhook_secret` এ (encrypted)। `disable()` → `deleteWebhook` + টোকেন ফাঁকা। `allowed()` = `telegram_chat_id` + নতুন সেটিং `telegram_extra_chats` (কমা/স্পেস দেওয়া আরও Chat ID)। `handle($update)` বার্তা পড়ে — chat অনুমোদিত না হলে বা লেখা `/` দিয়ে শুরু না হলে কোনো উত্তর যায় না; `answer()` কমান্ড অনুযায়ী বাংলা উত্তর বানায়।
  - **কমান্ড (সব শুধু দেখার — কিছু বদলায় না):** `/status` (CPU/RAM + শেষ চেকের সময়, ডিভাইস ও ONU চালু, খোলা অ্যালার্ট), `/alerts` (সর্বশেষ ১০টা খোলা অ্যালার্ট), `/customer <কোড|মোবাইল>` (নাম, এলাকা, প্যাকেজ, অবস্থা, বকেয়া, মেয়াদ), `/onu <সিরিয়াল|MAC>` (ডিভাইস, অবস্থা, সিগন্যাল, পোর্ট, গ্রাহক, শেষ চালু), `/collection` (আজ, এই মাস, মোট বকেয়া), `/help` (অচেনা কমান্ডেও এটাই)।
  - **`Http/Controllers/TelegramWebhookController.php` (নতুন):** `POST /api/v1/telegram/{token}` — লগিন ছাড়া, `throttle:device`। URL এর টোকেন **আর** `X-Telegram-Bot-Api-Secret-Token` হেডার দুটোই `hash_equals` দিয়ে মিলতে হয়, না মিললে 404। উত্তর সবসময় 204 (Telegram শুধু 200 চায়)।
  - **`Services/Telegram.php`:** নতুন `api()` (যেকোনো Bot API মেথড), `reply()` (নির্দিষ্ট chat এ উত্তর), `chatId()`; `send()` এখন `api()` ব্যবহার করে।
  - **`TelegramController`:** নতুন `webhook()` — `PUT /api/v1/studio/telegram/webhook` (`can:health.manage`, `throttle:sensitive`), বডি `{enabled, extra_chats}` (extra_chats শুধু সংখ্যা/`-`, সর্বোচ্চ ২০০ অক্ষর)। `setWebhook` ব্যর্থ হলে 422 ("bot token ও সাইটের ঠিকানা (https) ঠিক আছে কি না দেখুন")। অডিট: `settings_updated`। `show()` এ নতুন `webhook` (চালু কি না) ও `extra_chats`।
- **কীভাবে চালু করতে হয়:** Studio → সেটিংস → সার্ভার ও অ্যালার্ট → Telegram কার্ড → **"কমান্ডের উত্তর (webhook)"** সুইচ চালু (চাইলে "আরও Chat ID" দিয়ে অন্যদেরও যোগ করা যায়)। Telegram শুধু **https** ঠিকানায় webhook বসায়, তাই লোকালে কাজ করবে না — লাইভে (smartispapp.com) চালু করতে হবে।
- **নিরাপত্তা:** দুই টোকেন মিলতে হয় (URL এর গোপন টোকেন + Telegram এর হেডার), টোকেন encrypted, না মিললে 404 (কোনো তথ্য ফাঁস হয় না); উত্তর যায় শুধু অনুমোদিত chat এ; সব কমান্ড **শুধু দেখার** — কোনো কমান্ড টাকা, গ্রাহক বা ডিভাইস বদলায় না; রেট লিমিট `throttle:device`; সুইচ চাপতে `health.manage` অনুমতি লাগে।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Notification/Services/TelegramBot.php` (নতুন), `backend/app/Modules/Notification/Http/Controllers/TelegramWebhookController.php` (নতুন), `backend/app/Modules/Notification/Services/Telegram.php`, `backend/app/Modules/Notification/Http/Controllers/TelegramController.php`, `backend/app/Modules/Notification/routes.php`, `backend/lang/en/text.php`, `backend/tests/Feature/TelegramBotTest.php` (নতুন); frontend এর কাজ আলাদা (`frontend/src/apps/studio/components/TelegramCard.jsx`)
- **ডাটাবেস:** নতুন টেবিল বা কলাম নেই — শুধু `settings` এ দুটো নতুন key: `notification.telegram_webhook_secret` (encrypted) ও `notification.telegram_extra_chats`
- **টেস্ট:** নতুন `tests/Feature/TelegramBotTest.php` (৪টা টেস্ট পাস)
- **লাইভে যাচাই (2027-01-02):** release `20270102022111` এ deploy; লাইভে webhook বসানো হয়েছে (`getWebhookInfo` → url ঠিক, pending 0, কোনো error নেই)। পুরো পথ পরীক্ষা: ভুল টোকেন → 404, হেডার ছাড়া → 404, দুটোই ঠিক → 204 এবং বট মালিকের চ্যাটে `/status` এর উত্তর পাঠিয়েছে।
- **পরবর্তী কাজ:** নেই (মালিকের টেলিগ্রাম থেকে কমান্ডগুলো ব্যবহার করলেই হবে)
- **সমস্যা/নোট:** লোকালে (http) `setWebhook` ব্যর্থ হবে — এটা স্বাভাবিক; তাই সুইচটা লাইভেই কাজ করে।

## 2027-01-02 — ONU authorize / deregister / VLAN (OLT এর কমান্ড লাইনে)
- **ফেজ:** ৬ (OLT ও ONU — ধাপ ৯ এর বাকি আইটেম)
- **কী করা হয়েছে:** নতুন ONU বসানো (authorize), ONU সরানো (deregister) ও VLAN/profile বসানো — এগুলো প্রায় কোনো OLT এ SNMP দিয়ে লেখা যায় না, শুধু কমান্ড লাইনে (CLI) হয়। তাই OLT এর Telnet এ ঢুকে কমান্ড পাঠানোর একটা স্তর তৈরি হয়েছে।
  - **কমান্ড টেমপ্লেট (`Olt/Support/OnuCommands.php`):** ব্র্যান্ডভিত্তিক — vsol/cdata (EPON ও GPON), bdcom EPON, bdcom GPON, huawei (GPON/EPON), zte GPON, আর `custom` (খালি, নিজে বসাতে হয়)। ঘর: `{slot} {pon} {onu} {sn} {mac} {name} {vlan} {profile} {pon_if}`। `safe()` — প্রতিটা ঘর থেকে `[^A-Za-z0-9 ._:/-]` বাদ দিয়ে ৬৪ অক্ষরে কাটা হয়, যাতে একটা ঘরে অন্য কমান্ড লিখে পাঠানো না যায়।
  - **Telnet (`Olt/Services/Cli/`):** `TelnetClient` (সাধারণ সকেট — নতুন কোনো লাইব্রেরি নয়; Telnet এর IAC আলোচনায় সবসময় "পারব না" বলে, তাই OLT সাধারণ লাইন মোডে কথা বলে), `CliSession` (interface), `CliConnector` (ডিভাইসের তথ্য দিয়ে সংযোগ; টেস্টে নকল বসানো যায়), `CliException`।
  - **`Olt/Services/OnuCli.php`:** লগিন (user → password, দরকার হলে enable পাসওয়ার্ড), কমান্ড পাঠানো, OLT যা লিখেছে তা (transcript, শেষ ৪০০০ অক্ষর) ফেরত; `check()` (OLT নিষ্ক্রিয় / লগিন নেই / কমান্ড বসানো নেই / ঘর বাকি) আর `rejected()` (OLT কমান্ড নেয়নি বুঝতে `% …`, invalid input ইত্যাদি)।
  - **`Olt/Jobs/RunOnuCommand.php`:** queue `network`, `$tries = 1`, ১০ মিনিটের পুরোনো অনুরোধ বাতিল; ফল ১ ঘণ্টা cache এ (`olt.cli.{device_id}`); ব্যর্থ হলে নতুন অ্যালার্ট `onu_command_failed` (AlertCenter এর `olt` ভাগে, NOC এর NETWORK_ALERTS এও যোগ হয়েছে)।
  - **নতুন API** (Studio; পাঠাতে `network.manage`, শুধু ফল দেখতে `network.view`): `GET network/device-commands` (ব্র্যান্ডের নমুনা কমান্ড ও কোন কাজে কোন ঘর), `POST network/devices/{device}/onu-command` (action + ঘর + ঐচ্ছিক `onu_id`; `preview=true` হলে শুধু দেখায়, OLT এ কিছু যায় না; throttle:sensitive), `GET network/devices/{device}/onu-command` (শেষবারের ফল: commands, transcript, error)। ডিভাইসের response এ নতুন `can_command`, `cli` (পাসওয়ার্ড ছাড়া: host/port/user/has_password/has_enable), `cli_commands`। অডিট: `onu_command`।
  - **UI (Studio → নেটওয়ার্ক → OLT):** ডিভাইস ফর্মে "কমান্ড লাইন (Telnet)" অংশ ও নিজের কমান্ড বসানো, ONU ড্রয়ারে "deregister" ও "VLAN বসান", OLT পেজে "নতুন ONU বসান (authorize)"; সবগুলোতেই পাঠানোর আগে কমান্ড preview ও পরে OLT এর উত্তর দেখা যায়।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Olt/Support/OnuCommands.php` (নতুন), `backend/app/Modules/Olt/Services/Cli/` (নতুন: TelnetClient, CliSession, CliConnector, CliException), `backend/app/Modules/Olt/Services/OnuCli.php` (নতুন), `backend/app/Modules/Olt/Jobs/RunOnuCommand.php` (নতুন), `backend/app/Modules/Olt/Http/Controllers/DeviceController.php`, `backend/app/Modules/Olt/Models/NetworkDevice.php`, `backend/app/Modules/Olt/routes.php`, `backend/app/Modules/Notification/Services/AlertCenter.php`, `backend/app/Modules/Monitoring/Http/Controllers/NocController.php`, `backend/database/migrations/2027_01_08_100000_add_cli_to_network_devices.php` (নতুন), `backend/tests/Feature/OltCliTest.php` (নতুন), `backend/tests/Support/FakeCli.php` (নতুন); frontend এর কাজ আলাদা
- **ডাটাবেস:** `network_devices` এ দুটো নতুন কলাম — `cli` (text, nullable, encrypted array `{host, port, user, password, enable}`) ও `cli_commands` (json, nullable; authorize / deregister / vlan)। মডেলে `cli` => `encrypted:array` (`$hidden` এও), `cli_commands` => `array`, দুটোই `$fillable`; নতুন মেথড `cliReady()`
- **টেস্ট:** নতুন `tests/Feature/OltCliTest.php` (৫টা টেস্ট) ও `tests/Support/FakeCli.php` (সকেটের বদলে মেমোরিতে নকল CLI)
- **পরবর্তী কাজ:** আসল OLT তে কমান্ডগুলো যাচাই (ব্র্যান্ড ও মডেল অনুযায়ী বদলাতে হতে পারে)
- **সমস্যা/নোট:** কমান্ডগুলো নির্মাতার ডক থেকে নেওয়া, আসল OLT তে যাচাই হয়নি — তাই প্রতি OLT এ নিজের কমান্ড বসানো যায় এবং পাঠানোর আগে preview দেখা যায়। SSH নয় Telnet, কারণ এই OLT গুলোতে সাধারণত শুধু Telnet খোলা থাকে আর SSH এর জন্য নতুন লাইব্রেরি লাগত।

---

## 2027-01-02 — pull রাউটারের ইন্টারফেস গ্রাফ
- **ফেজ:** ৩ (MikroTik — ইন্টারফেস গ্রাফের বাকি অংশ)
- **কী করা হয়েছে:** পাবলিক আইপি ছাড়া রাউটার (`routers.link = pull`, সার্ভার যেখানে ঢুকতে পারে না) এখন নিজেই ইন্টারফেসের RX/TX কাউন্টার পাঠায়, তাই সেখানেও ইন্টারফেস গ্রাফ পাওয়া যায়।
  - **রাউটারের স্ক্রিপ্ট (`RouterSetup::pullScript`):** মিনিটে একবারের খবরের সাথে নতুন `if=` — প্রতি ইন্টারফেসের `নাম,ধরন,rx-byte,tx-byte,disabled,running`, সেমিকোলন দিয়ে আলাদা, সর্বোচ্চ ৪০টা। কোনো ইন্টারফেস পড়তে না পারলে সেটা বাদ যায়, স্ক্রিপ্ট থামে না।
  - **সার্ভার (`RouterPull::interfaces`):** সারি যাচাই করে (৬টা ঘর, কাউন্টার সংখ্যা, `<pppoe-…>` বাদ) `RouterTraffic::store()` এ দেয় — অর্থাৎ গতি হিসাব, নতুন ইন্টারফেস চেনা ও ১ মিনিটের সারি সবই পোলিং করা রাউটারের মতোই। পরে `network:traffic-roll` ৫ মিনিট ও ১ ঘণ্টার ধাপ বানায়।
  - **UI (Studio → নেটওয়ার্ক → রাউটার):** pull রাউটারের কার্ডে আগে কোনো বোতাম ছিল না; এখন রাউটার প্রথম খবর পাঠানোর পর "ইন্টারফেস গ্রাফ" বোতাম আসে (লাইভ গতি, এখনই দেখুন, মিলিয়ে দেখুন — এগুলো pull এ হয় না, তাই নেই)।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Network/Services/RouterPull.php`, `backend/app/Modules/Network/Services/RouterSetup.php`, `backend/app/Modules/Network/Http/Controllers/RouterPullController.php`, `backend/tests/Feature/RouterPullTest.php`, `frontend/src/apps/studio/pages/network/Routers.jsx`
- **ডাটাবেস:** কোনো বদল নেই (`router_interfaces` ও `router_traffic_samples` আগের মতোই)
- **টেস্ট:** নতুন `test_pull_router_sends_interface_counters_for_graph` (ভাঙা সারি বাদ, দুই পড়ায় গতি, গ্রাফ API) — ফুল স্যুট ৩১১ পাস (১১,৮৯৮ assertions); pint ও frontend build পাস
- **পরবর্তী কাজ:** আসল রাউটারে যাচাই (মালিকের রাউটারের তথ্য লাগবে)
- **সমস্যা/নোট:** pull এ লিংক স্পিড ও ইন্টারফেসের comment আসে না (রাউটার শুধু কাউন্টার পাঠায়), তাই গ্রাফে স্পিডের ট্যাগ দেখা যাবে না। পুরোনো রাউটারে স্ক্রিপ্ট আপডেট করতে Studio → Hotspot সেটআপ থেকে কমান্ড ফাইল আবার চালাতে হবে।

---

## 2027-01-02 — SMS ডেলিভারি রিপোর্ট
- **ফেজ:** ৫ক (SMS ও নোটিফিকেশন — ধাপ ৪)
- **কী করা হয়েছে:** SMS আসলে ফোনে পৌঁছেছে কি না তা প্রোভাইডারের কাছ থেকে জেনে লগে বসানো হয় — দুই পথেই (প্রোভাইডার নিজে জানালে, আর আমরা জিজ্ঞেস করলে)।
  - **নতুন interface `Services/Sms/DeliveryReport`:** যে গেটওয়েকে জিজ্ঞেস করে জানা যায় একটা SMS এর কী হলো, সে এটা বাস্তবায়ন করে। `SmsNetBdGateway` এখন এটা বাস্তবায়ন করে (sms.net.bd এর `report/request/{id}` API)। BulkSMSBD জিজ্ঞেস করার পথ দেয় না, তার রিপোর্ট পুশ (webhook) হয়ে আসে।
  - **নতুন সার্ভিস `Services/SmsDelivery`:** প্রোভাইডারের লেখা অবস্থা (DELIVERED, Sent, rejected ইত্যাদি) → `delivered` / `failed` / `pending` ম্যাপ করে; `apply()` লগে বসায়, `byMessageId()` message id দিয়ে লগ খোঁজে, `poll()` প্রোভাইডারকে জিজ্ঞেস করে (গত ৩ দিনের, সর্বোচ্চ ১০০টা `sent` লগ)।
  - **নতুন webhook `POST /api/v1/sms/dlr/{token}`** (`SmsDeliveryController`) — লগিন ছাড়া, গোপন টোকেন দিয়ে। একটা রিপোর্ট বা `reports` অ্যারেতে অনেকগুলো নেয়; message id ও status এর বিভিন্ন নাম (`message_id`, `msg_id`, `id`, `status`, `state`, `dlr` ইত্যাদি) চেনে।
  - **টোকেন:** `SmsSettings::dlrToken()` — settings group `sms` এর `dlr_token`, প্রথমবার নিজেই তৈরি হয়। `GET /api/v1/studio/sms-settings` এর উত্তরে নতুন `dlr_url` ফিল্ডে পুরো ঠিকানা আসে, যা প্রোভাইডারের প্যানেলে বসাতে হবে।
  - **নতুন কমান্ড `sms:delivery`** (`Notification/Console/CheckDelivery.php`), শিডিউল প্রতি ১৫ মিনিটে (`routes/console.php`) — যে প্রোভাইডার জিজ্ঞেস করতে দেয় তার জন্য।
  - **অবস্থা:** `notification_logs.status` এ নতুন মান `delivered` (queued / sent / delivered / failed / test)। পৌঁছালে `delivered_at` বসে; না পৌঁছালে status `failed` আর error এ "ফোনে পৌঁছায়নি: কারণ"।
  - **API:** SMS লগে নতুন ফিল্ড `delivered_at`; বাল্কের তালিকায় নতুন ফিল্ড `delivered` (কয়টা পৌঁছেছে); দৈনিক সারাংশ ও বাল্কের "গেছে" গণনায় `delivered` ও ধরা হয়।
  - **UI (Studio):** SMS লগে "পৌঁছেছে" ট্যাগ ও সময়, উপরের কার্ডে "আজ পৌঁছেছে", বাল্কের তালিকায় পৌঁছানোর সংখ্যা; সেটিংস → SMS এ ডেলিভারি রিপোর্টের URL (কপি করা যায়)।
- **পরিবর্তিত ফাইল:** নতুন — `Notification/Services/Sms/DeliveryReport.php`, `Notification/Services/SmsDelivery.php`, `Notification/Http/Controllers/SmsDeliveryController.php`, `Notification/Console/CheckDelivery.php`; বদল — `Notification/Services/Sms/SmsNetBdGateway.php`, `Notification/Services/SmsSettings.php`, `Notification/Models/NotificationLog.php`, `Notification/Jobs/SendSmsBatch.php`, `Notification/Services/DailySummary.php`, `Notification/Http/Controllers/{SmsController,SmsSettingsController}.php`, `Notification/routes.php`, `routes/console.php`, `lang/en/text.php`, `frontend/src/apps/studio/pages/sms/SmsLogs.jsx`, `frontend/src/apps/studio/pages/settings/Sms.jsx`, `frontend/src/i18n/{bn,en}.js`
- **ডাটাবেস:** কোনো টেবিল বা কলাম বদলায়নি — `notification_logs.status` এ নতুন মান `delivered` আর `settings` এ `sms.dlr_token` row (schema changelog v3.6)
- **টেস্ট:** `tests/Feature/SmsPortalTest.php` এ নতুন `test_delivery_report_webhook_and_poll` — ৮টি টেস্ট পাস (২৫২ assertions); `lang/en/text.php` এ দুটি নতুন ইংরেজি লাইন
- **পরবর্তী কাজ:** আসল SMS প্রোভাইডারের অ্যাকাউন্ট পেলে তার প্যানেলে সেটিংস → SMS এ দেখানো ডেলিভারি রিপোর্টের URL বসাতে হবে — এটা মালিকের কাছ থেকে অপেক্ষমাণ
- **সমস্যা/নোট:** টেস্ট মোডে (`log` ড্রাইভার) ডেলিভারি রিপোর্ট আসে না, status `test` ই থাকে। প্রোভাইডার message id না দিলে (নিজের URL গেটওয়ে) রিপোর্ট মেলানো যায় না। webhook এর টোকেন ফাঁস হলে সেটিংস থেকে নতুন টোকেন নেওয়া যাবে।

---

## 2027-01-01 — ভ্যাটের হার ১৫% ও ভ্যাট ইনক্লুডিং/এক্সক্লুডিং
- **ফেজ:** ২ (বিলিং) / ৯খ (অ্যাকাউন্টস — মূসক)
- **কী করা হয়েছে:** মালিকের নির্দেশে বিলিং সেটিংসে ভ্যাটের দুটি পরিবর্তন —
  - **ভ্যাটের হার (`vat_percent`):** লাইভে **১৫%** করা হয়েছে (আগে ০% ছিল)। আগের মতোই স্টুডিও → সেটিংস → বিলিং নিয়ম থেকে বদলানো যায়।
  - **নতুন সেটিং `vat_mode`:** `exclusive` (ডিফল্ট — প্যাকেজের দামের উপর ভ্যাট যোগ হয়, মোট টাকা বাড়ে) অথবা `inclusive` (দামের ভেতরেই ভ্যাট ধরা — মোট টাকা বাড়ে না, দাম থেকে ভ্যাট আলাদা করে দেখানো হয়)। সেটিংস → বিলিং পাতায় দুটো রেডিও অপশন হিসেবে।
  - ফলে মূসক-৬.৩ কর চালানপত্র ও ৬.১/৬.২/৯.১ হিসাব পুস্তক ও দাখিলপত্রে ভ্যাটের ঘরে আসল মান দেখা যাবে — আগে হার ০% থাকায় সব ঘরে ০.০০ দেখাচ্ছিল।
- **পরিবর্তিত ফাইল:** `Billing/Support/BillingSettings.php` (`DEFAULTS` এ নতুন `vat_mode`), `Billing/Http/Controllers/BillingController.php` (`updateSettings` ভ্যালিডেশন: `in:exclusive,inclusive`), `Billing/Services/BillingService.php` (`createInvoice` এ inclusive হলে দাম থেকে ভ্যাট আলাদা করা), `frontend/src/apps/studio/pages/settings/Billing.jsx`, `frontend/src/i18n/{bn,en}.js`
- **ডাটাবেস:** কোনো টেবিল বদলায়নি — `settings` টেবিলে `billing` গ্রুপে নতুন একটি row মাত্র (schema ভার্সন অপরিবর্তিত)
- **লাইভে:** মালিকের অনুমতিতে `vat_percent` = ১৫, `vat_mode` = ডিফল্ট `exclusive`
- **পুরোনো বিল:** লাইভের ডেমো বিলগুলোতে inclusive নিয়মে ১৫% ভ্যাট বসানো হয়েছে (একবারের স্ক্রিপ্ট) — মোট টাকা, জমা ও খতিয়ান অপরিবর্তিত রেখে দাম থেকে ভ্যাট আলাদা করা হয়েছে, ফলে পুরোনো বিলের মূসক-৬.৩ ছকেও ভ্যাট দেখা যাবে
- **টেস্ট:** `php artisan test` → ৩০৯ পাস (১১,৮৫০ assertions); নতুন `CustomerBillingTest::test_inclusive_vat_keeps_the_total_unchanged`; `pint --dirty` ও `oxlint src` পরিষ্কার; `npm run build` ঠিক
- **সমস্যা/নোট:** `vat_mode` শুধু নতুন বিল তৈরির সময় কাজ করে; আগে তৈরি হওয়া বিলের subtotal/vat/total বদলায় না। ডেডিকেটেড ক্লায়েন্টের বিলে নিজস্ব `vat_percent` আলাদাই থাকে — এই সেটিং তাতে লাগে না।

---

## 2027-01-01 — মূসক ফরম NBR এর অফিসিয়াল ছকে
- **ফেজ:** ৯খ (অ্যাকাউন্টস)
- **কী করা হয়েছে:** NBR এর আসল ফরম (nbr.gov.bd এর PDF) মিলিয়ে চারটি মূসক ফরমের ছক হুবহু সরকারি ফরম্যাটে আনা হয়েছে।
  - **মূসক-৬.৩ (কর চালানপত্র):** অফিসিয়ালে নেই এমন "সম্পূরক শুল্কের হার" কলাম বাদ → ১০ কলাম; বিক্রেতার ব্লক উপরে মাঝ-বরাবর; বাম কলামে ক্রেতার নাম/বিআইএন/সরবরাহের গন্তব্যস্থল, ডান কলামে চালানপত্র নম্বর/ইস্যুর তারিখ/ইস্যুর সময়; "কথায়" লাইন বাদ; স্বাক্ষর ব্লকের পর তারকা নোট ও ফুটনোট ¹। `MushakView` এর buyer এ নতুন `destination`।
  - **মূসক-৬.১ (ক্রয় হিসাব পুস্তক):** নতুন `components/mushak/Book61.jsx` — অফিসিয়াল ২১ কলাম, ৩ সারি গ্রুপ হেডার (মজুদের প্রারম্ভিক জের / ক্রয়কৃত উপকরণ / মোট উপকরণ / ব্যবহার / প্রান্তিক জের), বাংলা অঙ্কে কলাম নম্বর, নিচে ৩টি "বিশেষ দ্রষ্টব্য"।
  - **মূসক-৬.২ (বিক্রয় হিসাব পুস্তক):** নতুন `components/mushak/Book62.jsx` — অফিসিয়াল ১৯ কলাম, একই ধাঁচে।
  - **মূসক-৯.১ (দাখিলপত্র):** নতুন `Accounts/Services/MushakReturn.php` ও `components/mushak/Return91.jsx` — অফিসিয়াল অংশ ১–১০, সারি ১–৬৪ সবই ফরমের ক্রমে (অপ্রযোজ্য সারি ০), অর্থনৈতিক কোডসহ অংশ-৮, ঘোষণা ও স্বাক্ষর। `GET /studio/accounts/mushak/return` এখন এই অফিসিয়াল ছক দেয়; স্ক্রিনেও একই ছক।
  - ISP বলে মজুদ/উৎপাদন/রপ্তানি/সম্পূরক শুল্কের ঘর ছকে থাকে কিন্তু খালি বা ০।
- **পরিবর্তিত ফাইল:** `Accounts/Services/MushakReturn.php` (নতুন), `MushakReports.php` (purchases এ challan_date/qty/unit/sd, totals এ sd; sales এ challan_date), `MushakView.php`, `MushakController.php`, `components/mushak/{Book61,Book62,Return91}.jsx` (নতুন), `Challan63.jsx`, `studio/pages/accounts/Mushak.jsx`, `i18n/{bn,en}.js`, `lang/en/text.php`, `tests/Feature/{MushakTest,MushakReturnTest}.php`
- **টেস্ট:** `php artisan test` → **৩০৮ পাস (১১,৮৪১ assertions)**; `npx oxlint src` ক্লিন; `npm run build` ✓
- **পরবর্তী কাজ:** লাইভে সেটিংস → কোম্পানি তে আসল BIN বসানো (মালিক দেবেন), তারপর `php artisan mushak:backfill` চালিয়ে পুরোনো বিলে চালান নম্বর বসানো।
- **সমস্যা/নোট:** ৯.১ এর সারি ৫১ (পূর্ববর্তী জের) এক মাস পিছিয়ে হিসাব হয় — জের আলাদা টেবিলে রাখা নেই, তাই টানা কয়েক মাসের জমা জের পুরোপুরি ধরা পড়বে না। দরকার হলে জের টেবিল যোগ করতে হবে।

---

## 2027-01-01 — মূসক (VAT): ৬.১, ৬.২, ৬.৩ ও ৯.১
- **ফেজ:** ৯খ (অ্যাকাউন্টস)
- **কী করা হয়েছে:** মালিকের চাহিদা অনুযায়ী বাংলাদেশের মূসক ব্যবস্থা পুরোটা। **সেটিংস → কোম্পানি তে BIN দেওয়া থাকলেই** সব চালু; না থাকলে মূসকের সব endpoint 409 + "আগে BIN দিন" বার্তা (`Accounts/Support/Mushak.php`)।
  - **মূসক-৬.৩ কর চালানপত্র** — প্রতিটা বিলে। বিল তৈরির সাথে সাথেই চালান নম্বর বসে (`MushakService::issueQuietly`), নম্বর অর্থবছর + ক্রম (`2627-00001`), সাধারণ ও ডেডিকেটেড দুই টেবিলের সর্বোচ্চ ধরে `lockForUpdate` দিয়ে +১ — একই নম্বর দুবার বসে না। বিল বাতিল হলেও নম্বর থাকে (সিরিজে ফাঁক নয়), চালানে ও পুস্তকে লাল "বাতিল" দেখায়। ছক এখন শেয়ার্ড (`components/mushak/Challan63.jsx`) — বিল ও ডেডিকেটেড বিল দুটোতেই একই কাগজ। পুরোনো বিলের জন্য `artisan mushak:backfill`।
  - **মূসক-৬.২ বিক্রয় হিসাব পুস্তক** — মাসের সব বিল (সাধারণ + ডেডিকেটেড), ওপেনিং ব্যালেন্সের বিল বাদ।
  - **ক্রয়ে ভ্যাট ও মূসক-৬.১ ক্রয় হিসাব পুস্তক** — ভেন্ডর ফর্মে সরবরাহকারীর BIN, ভেন্ডর বিল ও ক্রয় আদেশে "এর মধ্যে ভ্যাট" ও সরবরাহকারীর চালান নম্বর; ভ্যাট মোট টাকার ভেতরেই ধরা (মোটের চেয়ে বেশি দিলে 422) আর পুরোটাই রেয়াতযোগ্য ধরা হয়।
  - **মূসক-৯.১ দাখিলপত্র** — সরকারি ছকে: বিক্রয়, ক্রয় ও রেয়াত, প্রদেয় কর (বিক্রয় ভ্যাট − রেয়াত; ঋণাত্মক হলে ০) আর পরের মাসের জের।
  - সব পাতায় **A4 প্রিন্ট → ব্রাউজারের Save as PDF** (নতুন প্যাকেজ লাগেনি)। স্ক্রিন: Studio → হিসাব → **মূসক**, তিন ট্যাব ও মাস বাছাই।
- **নতুন ফাইল:** `Accounts/Support/Mushak.php`, `Accounts/Services/{MushakService,MushakView,MushakReports}.php`, `Accounts/Http/Controllers/MushakController.php`, `Accounts/Console/MushakBackfill.php`, migration `2027_01_07_100000_add_challan_to_invoices`, `2027_01_07_110000_add_vat_to_purchases`, `frontend/src/components/mushak/{Challan63,MushakInfo,plain}.jsx|js`, `frontend/src/apps/studio/pages/accounts/Mushak.jsx`, `backend/tests/Feature/MushakTest.php`
- **নতুন কলাম (schema v3.5):** `invoices.challan_no` + `challan_at`; `vendors.bin`; `vendor_bills.vat_amount` + `supplier_challan_no`; `purchase_orders.vat_amount` + `supplier_challan_no`
- **নতুন API:** `GET studio/accounts/mushak/{sales|purchases|return}?month=YYYY-MM` (`accounts.view`), `GET|POST studio/billing/invoices/{invoice}/challan`, `GET studio/accounts/dedicated/invoices/{invoice}/challan`
- **পরিবর্তিত ফাইল:** `Billing/Services/BillingService.php`, `Billing/Models/Invoice.php`, `Billing/Http/{Controllers/BillingController,Resources/InvoiceResource}.php`, `Billing/routes.php`, `Accounts/Services/DedicatedBilling.php`, `Accounts/Http/Controllers/{DedicatedController,VendorBillController}.php`, `Accounts/routes.php`, `Accounts/Models/VendorBill.php`, `Inventory/Models/{Vendor,PurchaseOrder}.php`, `Inventory/Http/Controllers/PurchaseController.php`, `Inventory/Services/PurchaseService.php`, `Demo/Services/Parts/{Website,Stock}.php`, `lang/en/text.php`, frontend: `billing/InvoiceModal.jsx`, `accounts/{DedicatedPrints,Vendors}.jsx`, `inventory/{Vendors,Purchases}.jsx`, `studio/{StudioApp,menu}.jsx`, `i18n/{bn,en}.js`
- **কাজের ধরন:** মালিকের নির্দেশে ৩টি এজেন্ট সমান্তরালে — ক্রয়ের ডেটা স্তর, মূসক রিপোর্ট সার্ভিস, আর frontend পাতা; ফাইল আগে থেকে ভাগ করে দেওয়ায় সংঘর্ষ হয়নি
- **টেস্ট:** `MushakTest` ৩ পাস (৩৪ assertions), `AccountsTest` ২০ পাস, `InventoryTest` ৬ পাস, `DemoTest` ২ পাস, `TranslationTest` ৬ পাস, ফুল স্যুট পাস; frontend `oxlint` ক্লিন ও `npm run build` সফল
- **সমস্যা/নোট:** সাধারণ কাস্টমারের BIN রাখার ঘর নেই, তাই ৬.২ তে ক্রেতার BIN ডেডিকেটেড ক্লায়েন্ট ছাড়া ফাঁকা। রিপোর্ট পুরো কোম্পানির (ব্রাঞ্চ ফিল্টার নেই) — দাখিলপত্র কোম্পানিভিত্তিক বলে। ক্রয়ের ভ্যাটের পুরোটাই রেয়াতযোগ্য ধরা হয়েছে; আংশিক রেয়াতের নিয়ম লাগলে পরে যোগ করতে হবে।

## 2027-01-01 — 2FA আর বাধ্যতামূলক নয়
- **ফেজ:** নিরাপত্তা
- **কী করা হয়েছে:** লগিনের পর "আগে টুএফএ চালু করুন" পর্দা এডমিনদের আটকে রাখছিল। এখন `config/auth.php` → `two_factor.mandatory` এর ডিফল্ট **false** — লগিনের পর সরাসরি ড্যাশবোর্ড। যে চায় সে Studio → প্রোফাইল → "দুই ধাপের যাচাই" থেকে নিজে চালু করে। কোম্পানি চাইলে `.env` এ `TWO_FACTOR_MANDATORY=true` দিলে আগের নিয়মে (super_admin, admin, accountant, log_officer) ফিরে যায়। BTRC লগ খোঁজার আলাদা 2FA শর্ত আগের মতোই আছে।
- **পরিবর্তিত ফাইল:** `backend/config/auth.php`, `architecture.md` §১১
- **লাইভে:** যে দুই এডমিনের 2FA চালু ছিল (`admin@smartisp365.local`, `admin@example.com`) তাদের secret মুছে বন্ধ করা হয়েছে
- **টেস্ট:** `TwoFactorTest` ৬ পাস
- **সমস্যা/নোট:** বাধ্যতামূলক করার সুইচটা এখনো `.env` এ; পরে চাইলে সেটিংস পেজে আনা যায়

## 2027-01-01 — সেভ করা রিপোর্ট ও কলাম বাছাই
- **ফেজ:** ২গ (রিপোর্ট)
- **কী করা হয়েছে:** রিপোর্ট পেজে দুটো নতুন জিনিস — (১) **"কোন কলাম"**: অপ্রয়োজনীয় কলাম সরিয়ে নিজের মতো রিপোর্ট; স্ক্রিন, প্রিন্ট ও Excel তিন জায়গাতেই একই কলাম (সার্ভারে `?columns=key,key`, রেসপন্সে `all_columns` এ পুরো তালিকা থাকে বলে বাছাই করার পরও সব কলাম দেখা যায়)। (২) **"সেভ করা রিপোর্ট"**: এখনকার রিপোর্ট, ফিল্টার, কলাম ও সময়কাল নাম দিয়ে রেখে দেওয়া, পরে তালিকা থেকে বাছলেই সব ফিরে আসে। সময়কাল তারিখ হিসেবে নয়, **নাম হিসেবে** সেভ হয় (this_month / last_month / last30 / next7 / custom) — তাই "গত মাস" সবসময় আগের মাসই বোঝায়। "সবাই দেখতে পাবে" চালু করলে অন্যরাও খুলতে পারে, কিন্তু বদলাতে বা মুছতে পারে না (নিজেরটা ছাড়া 403)।
- **নতুন টেবিল:** `report_templates` (§১৮, schema v3.4) — name, report, params, columns, period, is_shared, note, created_by
- **নতুন API:** `GET/POST studio/reports/templates`, `PUT/DELETE studio/reports/templates/{id}` (`reports.view`)
- **পরিবর্তিত ফাইল:** `backend/database/migrations/2027_01_06_100000_create_report_templates.php`, `backend/app/Modules/Report/Models/ReportTemplate.php` (নতুন), `backend/app/Modules/Report/Http/Controllers/ReportController.php`, `backend/app/Modules/Report/routes.php`, `backend/lang/en/text.php`, `frontend/src/apps/studio/pages/reports/SavedReports.jsx` (নতুন), `frontend/src/apps/studio/pages/reports/Reports.jsx`, `frontend/src/i18n/{bn,en}.js`, `backend/tests/Feature/ReportTest.php`, `backend/app/Modules/Demo/Services/Parts/Office.php` (ডেমোতে ৩টি সেভ করা রিপোর্ট)
- **টেস্ট:** `php artisan test` — ৩০০ পাস (১১,৫৫৫ assertions), `TranslationTest` পাস, `pint --dirty` পরিষ্কার, `npm run lint` ও `npm run build` পাস
- **পরবর্তী কাজ:** তিনটি ধাপই শেষ — লাইভে deploy
- **সমস্যা/নোট:** অন্যের সেভ করা রিপোর্ট বদলানো যায় না, তাই কারো রিপোর্ট নষ্ট হওয়ার ভয় নেই। কলাম বাছাইয়ে চেনা কোনো কলাম না মিললে সব কলামই দেখায় (রিপোর্ট বদলে গেলেও সেভ করা টেমপ্লেট ভাঙে না)।

---

## 2027-01-01 — লাইনের সমস্যার ম্যাপ
- **ফেজ:** ১১ (মাঠ ও সাপোর্ট) / ১২ (ম্যাপ)
- **কী করা হয়েছে:** Studio → সাপোর্ট → লাইনের সমস্যা পাতায় তৃতীয় ট্যাব **"ম্যাপে"**। চলমান সব সমস্যার আক্রান্ত কাস্টমার (যাদের `lat`/`lng` বসানো আছে) এক ম্যাপে বিন্দু হয়ে আসে — লাইনে সমস্যা লাল, আগে জানানো কাজ হলুদ; উপরের Segmented এ একটা সমস্যা বাছলে শুধু তার কাস্টমাররা থাকে আর উপরে শিরোনাম, জায়গা, কখন থেকে ও কখন ঠিক হতে পারে দেখায়। যাদের জায়গা ম্যাপে বসানো নেই তাদের সংখ্যা সতর্কবার্তায়। নতুন API `GET /api/v1/studio/outages/map` (`outages.view`) — ম্যাপ সেটিংস, খোলা সমস্যা (সর্বোচ্চ ৫০) ও বিন্দু (সর্বোচ্চ ৫০০০) একসাথে দেয়। আগের GIS ম্যাপ কম্পোনেন্টই (`components/gis/LeafletMap`) কাজে লাগানো হয়েছে, নতুন কোনো লাইব্রেরি নেই।
- **পরিবর্তিত ফাইল:** `frontend/src/apps/studio/pages/support/OutageMap.jsx` (নতুন), `frontend/src/apps/studio/pages/support/Outages.jsx`, `frontend/src/i18n/{bn,en}.js`, `backend/app/Modules/Field/Http/Controllers/OutageController.php`, `backend/app/Modules/Field/routes.php`, `backend/tests/Feature/FieldTest.php`
- **টেস্ট:** `php artisan test` পাস, `pint --dirty` পরিষ্কার, `npm run lint` ও `npm run build` পাস
- **পরবর্তী কাজ:** রিপোর্ট টেমপ্লেট এডিটর/বিল্ডার; তারপর লাইভে deploy
- **সমস্যা/নোট:** কাস্টমারের `lat`/`lng` না বসানো থাকলে সে ম্যাপে আসে না — মাঠ থেকে স্টাফ অ্যাপে জায়গা বসালেই দেখা যাবে। ম্যাপ থেকে সমস্যা খোলার সুবিধা (নেটওয়ার্ক ম্যাপ → Impact) আগেই ছিল।

---

## 2027-01-01 — এনআইডি কার্ড স্ক্যান
- **ফেজ:** ২ (কাস্টমার ও KYC)
- **কী করা হয়েছে:** স্মার্ট এনআইডি কার্ডের QR/বারকোড ক্যামেরার সামনে ধরলেই নম্বর উঠে আসে — তিন জায়গায়: (১) নতুন/এডিট কাস্টমার ফর্মের NID ঘরে (নম্বর নিজেই বসে), (২) Studio → কাস্টমার তালিকার সার্চ, (৩) স্টাফ অ্যাপের কাস্টমার সার্চ — মাঠে কার্ড স্ক্যান করলেই কাস্টমার বের হয়। নম্বর দিয়ে খোঁজা আগেই ছিল (`nid_hash`), তাই ব্যাকএন্ডে পরিবর্তন লাগেনি।
- **পরিবর্তিত ফাইল:** `frontend/src/components/NidScanButton.jsx` ও `frontend/src/utils/nid.js` (নতুন), `frontend/src/apps/studio/pages/customers/{CustomerFields,CustomerList}.jsx`, `frontend/src/apps/staff/pages/Search.jsx`, `frontend/src/i18n/{bn,en}.js`
- **টেস্ট:** `npm run lint` পরিষ্কার, `npm run build` পাস (ব্যাকএন্ড অপরিবর্তিত)
- **পরবর্তী কাজ:** আউটেজ ম্যাপ, রিপোর্ট টেমপ্লেট এডিটর
- **সমস্যা/নোট:** ব্রাউজারের নিজস্ব `BarcodeDetector` দিয়ে করা — কোনো নতুন লাইব্রেরি বা বাইরের সার্ভিস নেই, ছবি ফোন ছাড়ে না। যে ব্রাউজারে এই API নেই (iOS Safari, Firefox, কিছু ডেস্কটপ Chrome) সেখানে বাটনটি দেখায় না — আগের মতো হাতে লেখা চলবে। অ্যান্ডরয়ড Chrome এ কাজ করে। পুরোনো (হাতে লেখা) এনআইডি কার্ডে QR নেই, সেখানে নম্বর লিখতে হবে।

---

## 2027-01-01 — WhatsApp নোটিফিকেশন, Studio PWA ও প্রিন্টের ফুটার
- **ফেজ:** ৪ (নোটিফিকেশন) ও ১৪ (অ্যাপ)
- **কী করা হয়েছে:**
  1. **WhatsApp প্রোভাইডার** — সেটিংস → SMS এ নতুন প্রোভাইডার "হোয়াটসঅ্যাপ" (Meta WhatsApp Cloud API)। বেছে নিলে বিল, মেয়াদ, টিকেট, OTP — সব অটো বার্তা SMS এর বদলে WhatsApp এ যায়, লগ ও টেমপ্লেট আগের মতোই। লাগবে: permanent access token (API key) ও WhatsApp নম্বরের ID। Meta থেকে অনুমোদিত টেমপ্লেটের নাম দিলে যেকোনো সময় পাঠানো যাবে; না দিলে গ্রাহকের শেষ মেসেজের ২৪ ঘণ্টার ভিতরেই পৌঁছাবে।
  2. **Studio ফোনের হোম স্ক্রিনে** — পোর্টাল ও স্টাফ অ্যাপের মতো এখন Studio ও ফোনে অ্যাপ হিসেবে বসে (`public/studio.json` + নতুন আইকন), ব্রাউজারের বার ছাড়াই ড্যাশবোর্ড খোলে — মালিকের মোবাইল অ্যাপ।
  3. **প্রিন্টের নিচের লেখা** — সেটিংস → কোম্পানি তে নতুন ঘর; যা লেখা হবে তা সব বিল, রসিদ, স্টেটমেন্ট ও রিপোর্টের কাগজের নিচে ছাপা হয় (শর্ত, স্বাক্ষরের লাইন, ধন্যবাদ)।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Notification/Services/Sms/WhatsAppGateway.php` (নতুন), `.../Services/SmsSettings.php`, `.../Http/Controllers/SmsSettingsController.php`, `backend/app/Modules/Core/Http/Controllers/Studio/CompanyController.php`, `backend/lang/en/text.php`, `backend/tests/Feature/SmsPortalTest.php`, `frontend/public/studio.json` ও `studio-192/512.png` (নতুন), `frontend/src/apps/studio/StudioApp.jsx`, `frontend/src/apps/studio/pages/settings/{Sms,Company}.jsx`, `frontend/src/components/PrintFooter.jsx` (নতুন) ও `PrintModal.jsx`, `frontend/src/index.css`, `frontend/src/i18n/{bn,en}.js`
- **টেস্ট:** `php artisan test` — **২৯৯ পাস** (১১,৫০১ assertions); `npm run lint` পরিষ্কার, `npm run build` পাস। নতুন টেস্ট: WhatsApp ড্রাইভারে নম্বরের ID বাধ্যতামূলক, Cloud API তে সঠিক payload (text ও template), লগে provider/message id, ব্যালেন্স নেই।
- **পরবর্তী কাজ:** মালিকের কাছে অপেক্ষমাণ: আসল ডিভাইসে যাচাই, bKash/Nagad merchant, SMS/WhatsApp অ্যাকাউন্ট, cPanel পাসওয়ার্ড বদল
- **সমস্যা/নোট:** WhatsApp অন্য চ্যানেল নয়, প্রোভাইডার হিসেবে বসেছে — একসাথে SMS ও WhatsApp দুটোই চাইলে পরে `NotificationLog.channel` আলাদা করতে হবে। দাম: WhatsApp Cloud API তে বার্তাপ্রতি নয়, কথোপকথনপ্রতি চার্জ হয়।

---

## 2027-01-01 — Churn রিপোর্ট ও মূসক-৯.১ / AIT রিপোর্ট
- **ফেজ:** ৩ / ১০ (রিপোর্ট) ও ৯খ / ৭ (অ্যাকাউন্টস)
- **কী করা হয়েছে:**
  1. **কাস্টমার ছেড়ে যাওয়ার হার (Churn)** — Studio → রিপোর্টে নতুন ট্যাব। প্রতি মাসে মাসের শুরুতে কতজন, নতুন কতজন, ছেড়ে গেছে কতজন, মাসের শেষে কতজন, ছেড়ে যাওয়ার হার (%) ও বৃদ্ধির হার (%)। সারাংশে মোট নতুন, মোট বন্ধ, নিট, গড়ে প্রতি মাসে কত শতাংশ ছাড়ে আর যারা ছেড়ে গেছে গড়ে কত মাস ছিল। ডিফল্ট সময়কাল শেষ ১২ মাস; হটস্পট ইউজার বাদ।
  2. **মূসক-৯.১ পূরণের সারাংশ** — অ্যাকাউন্টস → রিপোর্টে নতুন ট্যাব। সময়কালের সরবরাহ (ইন্টারনেট ও সার্ভিসের বিল, ডেডিকেটেড ব্যান্ডউইথের বিল, যে বিলে ভ্যাট বসেনি), ক্রয় ও খরচ, আর ভ্যাট হিসাব (শুরুর বকেয়া, সময়কালে যোগ, জমা দেওয়া, শেষে প্রদেয়) এক জায়গায়।
  3. **উৎসে কাটা কর (AIT)** — ডেডিকেটেড ক্লায়েন্টীরা যত AIT কেটেছে তার তালিকা (তারিখ, রসিদ, ক্লায়েন্ট, BIN, হাতে এসেছে, AIT, মোট) — আয়কর রিটার্নে রেয়াত দাবির জন্য।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Report/Services/ReportService.php` (`churn`), `backend/app/Modules/Accounts/Services/AccountReports.php` (`vat91`, `ait`), `backend/lang/en/text.php`, `backend/tests/Feature/ReportTest.php`, `backend/tests/Feature/AccountsTest.php`, `frontend/src/apps/studio/pages/reports/Reports.jsx`, `frontend/src/apps/studio/pages/accounts/AccountReports.jsx`, `frontend/src/i18n/bn.js`, `frontend/src/i18n/en.js`
- **টেস্ট:** `php artisan test` — **২৯৯ পাস** (১১,৪৮৩ assertions); `npm run build` পাস। নতুন টেস্ট: প্রতি মাসের শুরু/নতুন/বন্ধ/শেষ ও হার, আর ডেডিকেটেড বিলের ভ্যাট ও AIT মূসক-৯.১ ও AIT রিপোর্টে ঠিকমতো আসে।
- **পরবর্তী কাজ:** মালিকের মোবাইল PWA, WhatsApp নোটিফিকেশন, NID স্ক্যান সার্চ
- **সমস্যা/নোট:** (১) churn এ মাস গ্রুপ করা হয় পিএইচপি-তে (`DATE_FORMAT`/`DATEDIFF` নয়), কারণ টেস্ট sqlite এ চলে। (২) `vendor_bills` এ ভ্যাটের কলাম নেই, তাই মূসক-৯.১ এ ক্রয়ের রেয়াত ০ দেখায়; ক্রয়ে ভ্যাট ধরতে হলে ভেন্ডর বিলে ভ্যাটের ঘর লাগবে। (৩) মূসক-৯.১ এ সরকারি ঘর নম্বর দেওয়া হয়নি — মালিক বা হিসাবরক্ষক ঘর মিলিয়ে দিলে পরে বসানো যাবে।

---

## 2027-01-01 — ডাটা ব্যবহার ও এফইউপি রিপোর্ট
- **ফেজ:** ৩ / ১০ (রিপোর্ট)
- **কী করা হয়েছে:** রিপোর্ট পেজে নতুন ট্যাব "ডাটা ব্যবহার ও এফইউপি"। সময়কালে প্রতিটি কানেকশন কত ডাটা টেনেছে (আপলোড, ডাউনলোড, মোট জিবি, কত দিনের হিসাব), বেশি ব্যবহারকারী আগে। প্যাকেজে এফইউপি সীমা (`packages.data_limit_mb`) দেওয়া থাকলে সীমা কত জিবি আর কত শতাংশ ব্যবহার হয়েছে তাও দেখায়। সারাংশে কানেকশন সংখ্যা, মোট ডাটা, কানেকশন প্রতি গড় ও কতজন সীমা ছাড়িয়েছে। ডাটা আসে `service_usage_daily` থেকে; জোন/এলাকা/রিসেলার/প্যাকেজ ফিল্টার, প্রিন্ট ও Excel আগের রিপোর্টগুলোর মতোই।
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Report/Services/ReportService.php` (নতুন key `usage`), `backend/lang/en/text.php`, `backend/tests/Feature/ReportTest.php`, `frontend/src/apps/studio/pages/reports/Reports.jsx`, `frontend/src/i18n/bn.js`, `frontend/src/i18n/en.js`
- **টেস্ট:** `php artisan test` — সব পাস; নতুন টেস্ট: বেশি ব্যবহারকারী আগে আসে, সীমাবিহীন প্যাকেজে শতাংশ নেই, সীমা ছাড়ানো গোনা হয়, প্যাকেজ ফিল্টার ও সময়কাল খাটে
- **পরবর্তী কাজ:** লাভ-ক্ষতি রিপোর্ট, মূসক-৯.১/AIT রিটার্ন, churn রিপোর্ট
- **সমস্যা/নোট:** কলামের key `down_gb`/`up_gb`/`total_gb` রাখা হয়েছে, কারণ `download`/`upload`/`total` আগের রিপোর্টে অন্য অর্থে আছে (এমবিপিএস, মোট বকেয়া)।

---

## 2027-01-01 — পোর্টালে প্যাকেজ আপগ্রেডের অফার
- **ফেজ:** ৫ক / ৮ (গ্রাহক ধরে রাখা)
- **কী করা হয়েছে:** নিয়মিত পুরোনো কাস্টমার পোর্টালের হোমে তার চলতি প্যাকেজের ঠিক উপরের প্যাকেজগুলো দেখেন — কত গুণ বেশি স্পিড আর মাসে কত টাকা বেশি, সাথে [আপগ্রেড করুন]। চাপলে আগের মতোই প্যাকেজ বদলের অনুরোধের ফর্ম খোলে, প্যাকেজ আগেই বসানো অবস্থায় (`/account/requests?line=..&package=..`)। শর্ত: অফার চালু থাকতে হবে, কানেকশন কমপক্ষে কত মাসের পুরোনো (ডিফল্ট ৩), বকেয়া নেই (চাইলে বকেয়া থাকলেও দেখানো যায়), আর ওই লাইনে আগের কোনো প্যাকেজ-অনুরোধ খোলা নেই। শুধু একই কানেকশন ও একই মেয়াদের পাবলিক প্যাকেজ আসে, সস্তার দিক থেকে সর্বোচ্চ ২টা। সেটিংস Studio → প্যাকেজ পেজের নিচের কার্ডে।
- **পরিবর্তিত ফাইল:** নতুন `Package/Services/UpgradeOffer.php`, `Package/Support/UpsellSettings.php`; `PackageController::upsell()` / `updateUpsell()` + রুট `GET|PUT /studio/packages/upsell`; `PortalController::home()` এ `offers` ও `offer_note`; ফ্রন্টএন্ড `portal/PortalHome.jsx` (OfferCard), `portal/PortalRequests.jsx` (URL থেকে প্রি-ফিল), `studio/pages/Packages.jsx` (UpsellCard), i18n bn/en (`offer.*`, `upsell.*`), `lang/en/text.php`; ডেমোতে অফার চালু; নতুন `tests/Feature/UpgradeOfferTest.php` (৪ টেস্ট)
- **টেস্ট:** পুরো সুইট **২৯৭ পাস** (১১,৩৬২ assertion), pint পাস, lint ও `npm run build` পাস
- **পরবর্তী কাজ:** সাজেশন তালিকার #১০ FUP/ব্যান্ডউইথ রিপোর্ট, #১৩ লাভ-ক্ষতি রিপোর্ট, #১৫ churn রিপোর্ট
- **সমস্যা/নোট:** নতুন টেবিল লাগেনি — settings গ্রুপ `upsell` (enabled, min_months, max_offers, allow_due, note)। #৮ টিকেট রেটিং ও #১২ IP পুল যাচাই করা হয়েছে: দুটোই আগে থেকেই পূর্ণাঙ্গ (রেটিং পোর্টাল + স্টাফের গড় রেটিং রিপোর্টে আছে; IP পুলে ব্যবহৃত/মোট ও পরের ফাঁকা IP দেখায়)।

---

## 2027-01-01 — রেফারেল পুরস্কার ও কুপনে ছাড়
- **ফেজ:** ৫ক / ৮ (গ্রাহক ধরে রাখা ও বিলিং)
- **কী করা হয়েছে:** (ক) **রেফারেল** — প্রতিটি কাস্টমারের নিজের কোড (`R` + ৭ অক্ষর), পোর্টালে দেখা যায়। নতুন কাস্টমার সেই কোড দিয়ে এলে তার প্রথম বিলে স্বাগত ছাড়, আর নতুন কাস্টমার প্রথমবার টাকা দিলে যে এনেছে তার পুরস্কার পাওনা হয় — পাওনাগুলো রোজ ০১:২০ এ `referrals:apply` কমান্ডে পরের খোলা বিলে ছাড় হয়ে বসে। Studio → কাস্টমার → রেফারেল পেজে চালু/বন্ধ ও দুই ছাড়ের টাকা সেট করা যায় এবং পুরো তালিকা দেখা যায়। (খ) **কুপন** — Studio → বিলিং → কুপন পেজে টাকা বা শতাংশের কুপন বানানো যায় (মেয়াদ, ব্যবহারের সীমা, বন্ধ/চালু); কোড দিলে কাস্টমারের খোলা বিলে ছাড় বসে, এক কুপন এক কাস্টমারে একবারই। ছাড় সবসময় বিলের `waived` এ যায় আর ledger এ `adjustment` credit হিসেবে থাকে, তাই হিসাব মেলে।
- **পরিবর্তিত ফাইল:** migration `2027_01_05_100000_create_referrals_and_coupons`; নতুন `Customer/Models/Referral.php`, `Customer/Services/ReferralService.php`, `Customer/Support/ReferralSettings.php`, `Customer/Http/Controllers/ReferralController.php`, `Billing/Models/Coupon.php`, `Billing/Models/CouponRedemption.php`, `Billing/Services/CouponService.php`, `Billing/Http/Controllers/CouponController.php`, `Billing/Console/ApplyReferrals.php`; `BillingService::applyReward()` + `pay()` এ hook; রুট (Customer, Billing, Portal), `routes/console.php`; ফ্রন্টএন্ড `pages/customers/Referrals.jsx`, `pages/billing/Coupons.jsx`, `menu.jsx`, `StudioApp.jsx`, i18n bn/en, `lang/en/text.php` (১৮টি নতুন লাইন); ডেমোতে রেফারেল ও কুপন (`Demo/Services/Parts/Customers.php`); নতুন `tests/Feature/ReferralCouponTest.php` (৬ টেস্ট)
- **টেস্ট:** পুরো সুইট **২৯৩ পাস** (১১,৩২২ assertion), pint পাস, lint ও `npm run build` পাস
- **পরবর্তী কাজ:** সাজেশন তালিকার #৭ প্যাকেজ আপগ্রেড অফার, #৮ টিকেট রেটিং ও #১২ IP পুল যাচাই, #১০ FUP রিপোর্ট
- **সমস্যা/নোট:** পুরস্কার বিলে বসানো হয় কনসোল কমান্ডে (পেমেন্টের ভেতরে নয়) — কারণ পেমেন্টের লক তখনো খোলা থাকে আর রেফারার অন্য ব্রাঞ্চের হতে পারে (কনসোলে BranchScope প্রযোজ্য নয়)।

---

## 2026-12-31 — গুরুতর অ্যালার্টে SMS এসকেলেশন
- **ফেজ:** ১ / ৪ (হেলথ ও অ্যালার্ট)
- **কী করা হয়েছে:** গুরুতর (CRITICAL) অ্যালার্ট নির্ধারিত সময়ের বেশি খোলা থাকলে দায়িত্বশীলদের মোবাইলে SMS যায় — Telegram বা ইমেইল চোখে না পড়লেও খবর পৌঁছায়। প্রতি অ্যালার্টে একবারই, সর্বোচ্চ ২০টা এক রানে। সেটিংসে কত মিনিট (ডিফল্ট ১৫, ০ দিলে বন্ধ) আর কোন নম্বরগুলো (কমা দিয়ে) — টেলিগ্রাম কার্ডের নিচে।
- **পরিবর্তিত ফাইল:** নতুন `Notification/Services/AlertEscalation.php`, `Notification/Console/EscalateAlerts.php` (`alerts:escalate`, প্রতি ৫ মিনিটে), migration `2027_01_04_100000_add_escalated_at_to_alerts`, `TelegramController::escalation()` + রুট `PUT /studio/telegram/escalation`, `TelegramCard.jsx`, i18n bn/en, `lang/en/text.php`, `HealthTest.php` (২টি নতুন টেস্ট)
- **টেস্ট:** পুরো সুইট ২৮৭ পাস, pint পাস, lint ও `npm run build` পাস
- **পরবর্তী কাজ:** সাজেশন তালিকার #৬ রেফারেল/কুপন, #১০ FUP রিপোর্ট, #১২ IP পুল
- **সমস্যা/নোট:** SMS প্রোভাইডার লাইভ না হলে লগে `test` হয়ে থাকবে, আসল SMS যাবে না।

---

## 2026-12-31 — মেয়াদ শেষের রিমাইন্ডার সিরিজ (৭/৩/১ দিন)
- **ফেজ:** ৫ক / ৮ (গ্রাহক ধরে রাখা)
- **কী করা হয়েছে:** আগে মেয়াদ শেষের ঠিক একটি দিনে একবার SMS যেত। এখন সেটিংসে কমা দিয়ে একাধিক দিন দেওয়া যায় (ডিফল্ট `7,3,1`) — প্রতিটি দিনে একবার করে যায়, একদিনে একাধিক নয়, আর বাদ পড়া দিনের জন্য পুরোনো SMS জমে না।
- **পরিবর্তিত ফাইল:** `SendReminders.php`, `SmsSettings.php` (`reminderOffsets()`), `SmsSettingsController.php` (তালিকা validate), `settings/Sms.jsx`, i18n bn/en, migration `2027_01_03_100000_add_reminder_offsets_to_customer_services`
- **টেস্ট:** পুরো সুইট ২৮৫ পাস, pint পাস, `npm run build` পাস
- **পরবর্তী কাজ:** ব্যাকআপের encryption key লাইভে বসানো (মালিক Studio → সেটিংস → ব্যাকআপ থেকে করবেন), তারপর আউটেজ ম্যাপ ও গণ-বিজ্ঞপ্তি
- **নোট:** লাইভে scheduler ও queue চালু আছে; ব্যাকআপ শুধু key না থাকায় চলছিল না

## 2026-12-31 — লাইভে deploy (ইন্টারফেস গ্রাফ + KPI দুই লাইন)
- **ফেজ:** ৮ (নিরাপত্তা ও Go-Live)
- **কী করা হয়েছে:** smartispapp.com এ deploy। আটকে থাকা SSH সমস্যা মিটেছে — `~/.ssh/smartisp_deploy` নামে নতুন ed25519 কী বানিয়ে সার্ভারের `authorized_keys` এ বসানো হয়েছে, এখন পাসওয়ার্ড ছাড়াই deploy চলে: `DEPLOY_HOST=ismail247@169.40.116.146 DEPLOY_SSH="ssh -i ~/.ssh/smartisp_deploy" bash deploy/cpanel/deploy.sh`
- **কী গেছে:** ইন্টারফেস RX/TX গ্রাফ (migration `2027_01_02_100000_create_router_traffic_tables` লাইভে চলেছে), zip-বোমা গার্ড, ড্যাশবোর্ডের KPI দুই লাইন
- **যাচাই:** `https://smartispapp.com/up` → 200; লাইভ `StudioApp-B40O4IYI.css` এ `.kpis{...display:flex}` আছে
- **সার্ভার:** srv3.syncsolutionbd.com, PHP 8.2.36 (CLI), পাথ `/home/ismail247/public_html`
- **পরবর্তী কাজ:** লাইভে PHP 8.3 পেলে `composer require openspout/openspout:^4.33.1`; pull-মোড রাউটারে ইন্টারফেস কাউন্টার
- **নিরাপত্তা নোট:** cPanel পাসওয়ার্ড চ্যাটে দেওয়া হয়েছিল — কোথাও লেখা হয়নি, তবে মালিককে পাসওয়ার্ড বদলে নিতে বলা হয়েছে (কী বসানো আছে, deploy চলতেই থাকবে)

## 2026-12-31 — ড্যাশবোর্ডের KPI কার্ড দুই লাইনে
- **ফেজ:** ৮ (নিরাপত্তা ও Go-Live)
- **কী করা হয়েছে:** স্টুডিও ড্যাশবোর্ডের উপরের ১১টা KPI কার্ড এক লাইনে ঠাসা হয়ে যাচ্ছিল; গ্রিডে এক লাইনে সর্বোচ্চ ৬ কলামের সীমা বসানো হয়েছে, তাই এখন ৬+৫ দুই লাইনে দেখায়।
- **পরিবর্তিত ফাইল:** `frontend/src/apps/studio/studio.css` (`.kpis` গ্রিড), `UI.md`
- **টেস্ট:** `npm run build` পাস
- **পরবর্তী কাজ:** ইন্টারফেস গ্রাফের নতুন সংস্করণ লাইভে deploy (SSH অ্যাক্সেস আটকে আছে)

## 2026-12-29 — পুরো সফটওয়্যারের ফ্লো চেক (চার প্যানেল)
- **ফেজ:** ৮ (নিরাপত্তা ও Go-Live)
- **কী করা হয়েছে:** হেডলেস ব্রাউজারে সব প্যানেলের পাতা ঘুরে দেখা — স্টুডিওর ৭০টা মেনু রুট, স্টাফ অ্যাপের ৭, রিসেলার প্যানেলের ৭, কাস্টমার পোর্টালের ৬ ও পাবলিক ওয়েবসাইটের ৭ পাতা। প্রতিটি পাতায় JS error ও ≥400 API রেসপন্স গোনা হয়েছে।
- **ফল:** কোনো পাতায় JS error নেই, লগিনের পর কোনো ব্যর্থ API কল নেই। স্টুডিওর ৬৬টা পাতা পরিষ্কার; BTRC এর ৪টা (nat-blocks, sources, archive, audit) 403 — এটা বাগ নয়, `EnsureLogAccess` ব্রাঞ্চে আটকানো ইউজারকে BTRC লগ দেয় না (ডিজাইন অনুযায়ী ঠিক)।
- **লগিনের পথ (নোট):** কাস্টমার `/login` (কাস্টমার আইডি), স্টুডিও `/studio/login` (মোবাইল/ইমেইল + 2FA), স্টাফ `/staff`, রিসেলার `/reseller`।
- **পরিবর্তিত ফাইল:** কোড বদলায়নি; শুধু ডক আপডেট (plan.md, development_history.md, chat_history.md)
- **টেস্ট:** আগের পুরো সুইট ২৮৫ পাস (অপরিবর্তিত), `npm run build` পাস
- **পরবর্তী কাজ:** ইন্টারফেস গ্রাফের নতুন সংস্করণ লাইভে deploy — `DEPLOY_HOST` (cPanel ইউজারনেম@সার্ভার) মালিকের কাছ থেকে দরকার, এটাই একমাত্র আটকে থাকা জিনিস
- **সমস্যা/নোট:** ফ্লো চেকের অস্থায়ী ইউজার (01999000111, 01999000222) মুছে ফেলা হয়েছে। ডেমো রিসেলার কামাল উদ্দিন (01300000811) এর পাসওয়ার্ড চেকের জন্য বদলানো হয়েছিল, আগের ডেমো পাসওয়ার্ড ফেরানো যায়নি (র‍্যান্ডম ছিল) — দরকার হলে `demo:seed --password` দিয়ে আবার বসানো যাবে।

---

## 2026-12-28 — xlsx ইমপোর্টে zip বোমার ঠেকানো ও কাগজের ফল চোখে যাচাই
- **ফেজ:** ৮ (নিরাপত্তা ও Go-Live)
- **কী করা হয়েছে:**
  - `openspout` এর বাকি নিরাপত্তা সতর্কতা (PKSA-fzw3-cjhk-3239, ODS/XLSX রিডারে মেমোরি শেষ করে দেওয়া) এর ফিক্স 4.33.1 এ আছে, কিন্তু তাতে PHP ≥ 8.3 লাগে (এখানে 8.2.12) — তাই আপগ্রেডের বদলে নিজেদের কোডে প্রতিরক্ষা: `CustomerImporter::guardArchive()` xlsx কে zip হিসেবে খুলে প্রতিটা entry এর আসল আকার ও কতগুণ চেপে আছে দেখে; মোট ২০০ MB এর বেশি খুললে, বা ১ MB এর বড় কোনো entry ২৫০ গুণের বেশি চাপা থাকলে openspout পড়ার আগেই ফাইল বাতিল
  - পেমেন্ট স্লিপের PDF হেডলেস ব্রাউজারে বানিয়ে ছবিতে দেখা হয়েছে: বাংলা যুক্তাক্ষর ঠিক, TrxID ল্যাটিন ফন্টে পুরোটা, কিছু কাটা পড়েনি
  - BTRC রিপোর্টের প্রিন্ট (print-wide) একইভাবে রেন্ডার করে দেখা: ১২০টা সারি (সেশন ৬০ + NAT ৬০) পাতা ভাগ ছাড়া এসেছে, ১৫টা কলাম আড়াআড়ি A4 এর চওড়ায় ধরেছে, আইপি/MAC/ইউজারনেম ইংরেজি সংখ্যায়
- **পরিবর্তিত ফাইল:** `backend/app/Modules/Customer/Services/CustomerImporter.php`, `backend/lang/en/text.php`, `backend/tests/Feature/CustomerBillingTest.php`
- **টেস্ট:** `php artisan test` → ২৮৫ পাস (১১,২০১ assertion); নতুন টেস্ট `test_import_rejects_a_zip_bomb_but_takes_a_real_xlsx`; `pint --dirty` পাস
- **পরবর্তী কাজ:** লাইভে PHP 8.3 (OPcache সহ) পেলে `composer require openspout/openspout:^4.33.1`; ইন্টারফেস গ্রাফ লাইভে নেওয়া
- **সমস্যা/নোট:** যাচাইয়ের পাতাগুলো (Vite dev server এ অস্থায়ী harness) কাজ শেষে মুছে ফেলা হয়েছে

## 2026-12-28 — মাইক্রোটিকের প্রতিটা ইন্টারফেসের RX/TX গ্রাফ ও তার ইতিহাস
- **ফেজ:** ৩ (MikroTik) — মালিকের নতুন চাহিদা
- **কী করা হয়েছে:**
  - নতুন দুই টেবিল: `router_interfaces` (প্রতিটা ইন্টারফেস, লিংক স্পিড, এখনকার গতি) ও `router_traffic_samples` (step 60 / 300 / 3600, প্রতি ধাপে গড় + সর্বোচ্চ + সর্বনিম্ন আলাদা)
  - `RouterTraffic::sample()` প্রতি পোলে `/interface/print` পড়ে কাউন্টার ডেল্টা থেকে bps বের করে; রিবুট, কাউন্টার ওভারফ্লো বা খুব ছোট/বড় ফাঁক হলে ওই ধাপ বাদ; কাস্টমারের dynamic `<pppoe-…>` গোনা হয় না
  - `network:traffic-roll` (রোজ 02:20): ৬০ → ৩০০ → ৩৬০০ জোড়া লাগায় (গড়ের গড়, সর্বোচ্চের সর্বোচ্চ, সর্বনিম্নের সর্বনিম্ন) ও মেয়াদ শেষ সারি মোছে। অ্যাগ্রিগেশন PHP তে, যাতে sqlite টেস্টেও চলে
  - কত দিন থাকবে: নেটওয়ার্ক সেটিংসে `graph_minute_days` ৩, `graph_five_days` ৪৫, `graph_hour_days` ৭৩০ (মালিক ডিফল্টই রাখতে বলেছেন)
  - API: `GET graph-interfaces`, `GET graph/{interface}?from&to` (৬ ঘণ্টা → ১ মিনিট, ৪ দিন → ৫ মিনিট, তার বেশি → ১ ঘণ্টা; ৪০০ দিনের বেশি চাইলে না), `PUT graph/{interface}/watch`
  - Studio → নেটওয়ার্ক → রাউটার কার্ডে নতুন বোতাম "ইন্টারফেস গ্রাফ": ইন্টারফেস ও সময় বাছাই (শেষ ৬ ঘণ্টা / ২৪ ঘণ্টা / ৭ দিন / ৩০ দিন), RX ও TX এর সর্বোচ্চ-গড়-সর্বনিম্ন, গড় ও চূড়ার চারটা লাইন, ওই সময়ে মোট কত বাইট
  - ডেমোতে তিন রাউটারের তিনটা করে ইন্টারফেস ও ১ মিনিট ৩ ঘণ্টা / ৫ মিনিট ১ দিন / ১ ঘণ্টা ৭ দিনের নকল তথ্য (সন্ধ্যায় ব্যস্ত, রাতে ফাঁকা)
- **পরিবর্তিত ফাইল:** নতুন — `Network/Models/RouterInterface.php`, `RouterTrafficSample.php`, `Services/RouterTraffic.php`, `Console/TrafficRoll.php`, `Http/Controllers/RouterGraphController.php`, migration `2027_01_02_100000`, `tests/Feature/RouterGraphTest.php`, `studio/pages/network/InterfaceGraph.jsx`; বদল — `RouterPoller.php`, `NetworkSettings.php`, `Network/routes.php`, `routes/console.php`, `Demo/Services/Parts/Network.php`, `lang/en/text.php`, `Routers.jsx`, `i18n/bn.js`, `i18n/en.js`
- **টেস্ট:** নতুন ৯টা (কাউন্টার ডেল্টা, রিবুট, লিংক বদল, roll-up এ চূড়া টিকে থাকা ও পুরোনো মোছা, গ্রাফ API, ধাপ বাছাই, watch টগল ও অনুমতি, অন্য রাউটারের ইন্টারফেস, তালিকা) — পুরো স্যুট ২৮৪টা পাস; frontend lint ও build পাস
- **পরবর্তী কাজ:** "রাউটার নিজে আসে" (pull) রাউটারে ইন্টারফেস কাউন্টার পাঠানো; আসল রাউটারে যাচাই; তারপর বাকি কাজ ২ (নিরাপত্তার ছোট বিষয়) ও ৩ শেষ
- **সমস্যা/নোট:** সবচেয়ে সূক্ষ্ম বিন্দুর দূরত্ব আসলে `network.poll_minutes` (এখন ২); প্রতি মিনিটে বিন্দু চাইলে ওটা ১ করতে হবে। ব্রাউজারে চোখে দেখে যাচাই করা হয়নি (লগিনের পাসওয়ার্ড নেই)

## 2026-12-28 — BTRC রিপোর্ট ও পেমেন্ট স্লিপের কাগজ, লাইব্রেরির নিরাপত্তা আপডেট, PHP 8.3 এ সব টেস্ট
- **ফেজ:** ১০খ (চালুর প্রস্তুতি); 🟢 লাইভে (release `20261228232426`; ডাটাবেসের ব্যাকআপ রেখে তোলা, পেজ, লাইব্রেরি, queue ও লগ দেখা)
- **BTRC রিপোর্ট:** কাগজে প্রতি তালিকার শুধু প্রথম ১০০ সারি যেত, এখন সব (৩৮০ সারি দিয়ে দেখা); ডানের কলাম (শেষ সময়, পাবলিক আইপি, গন্তব্য, রাউটার) কেটে যেত, এখন আড়াআড়ি পাতায় সব আছে; ইউজারনেম, আইপি ও ম্যাক ইংরেজি সংখ্যায়; একজনের রিপোর্ট এক পাতায়
- **পেমেন্ট স্লিপ:** দুই ভাষায় ঠিক; বাংলা স্লিপে ট্রানজেকশন আইডি এখন ইংরেজি সংখ্যায়
- **নিরাপত্তা আপডেট:** `egulias/email-validator` 4.0.7, `league/commonmark` 2.12.0
- **ঠিক করা ভুল:** ডেমো ইমপোর্ট সরকারি ছুটির দিনে ছুটির আবেদন বানাতে গিয়ে থেমে যেত (যেমন ২৮ ডিসেম্বর চালালে ১৬ ডিসেম্বরের জন্য); এখন ছুটির দিন বাদ দেয়
- **PHP 8.3:** আলাদা কপিতে 8.3.38 ও `openspout` 4.33.1 দিয়ে ২৭৪টা টেস্ট চালানো, কোডের কোনো বদল লাগে না। 4.33.1 এর জন্য PHP 8.3 লাগে, তাই লাইভ 8.2 থাকা পর্যন্ত `main` এ ওঠেনি
- **পরিবর্তিত ফাইল:** `btrc/shared.jsx`, `btrc/LookupReport.jsx`, `slipPdf.js`, `index.css`, `Demo/Services/Parts/Staff.php`, `composer.lock`
- **টেস্ট:** 8.2 ও 8.3 দুটোতেই পুরো ২৭৪টা চালানো; প্রথমে 8.2 তে একটা (ডেমো) ও 8.3 তে দুটো (ডেমো, আর কপিতে frontend build না থাকা) আটকেছিল, ঠিক করে ওগুলো আবার চালিয়ে পাস। oxlint, pint ও build ঠিক। কাগজ নকল তথ্য দিয়ে দেখা, আসল 2FA লগিনে নয়
- **পরবর্তী কাজ:** হোস্ট 8.3 এ OPcache বসালে PHP বদলে `composer require openspout/openspout:^4.33.1`
- **সমস্যা/নোট:** ডাটাবেসে টেবিল বদলায়নি

## 2026-12-27 — প্রিন্ট যাচাই, নিরাপত্তা পরীক্ষা, চাপ পরীক্ষা ও স্টাফ গাইড
- **ফেজ:** ১০খ (চালুর প্রস্তুতি); 🟢 লাইভে
- **প্রিন্ট:** প্রায় ৪৫ রকম কাগজ দুই ভাষায় A4 PDF বানিয়ে দেখা। ঠিক করা: ইংরেজি কাগজে থেকে যাওয়া "থেকে" ও "এর জমা"; ডানে কেটে যাওয়া চওড়া রিপোর্ট ও চালান (এখন আড়াআড়ি); ভেঙে যাওয়া তারিখ ও অঙ্ক; পুরো তালিকা ও চালানের আগে বের হওয়া খালি পাতা; কাগজে চলে আসা বোতাম; ইউজারনেম, MAC ও TrxID এ বাংলা সংখ্যা
- **নিরাপত্তা:** পুরো কোড একবার (Opus 5.6)। ১১টা জায়গা ঠিক: প্রেরক ছাড়া SMS এ নিজে টাকা জমা, লাইভে sandbox গেটওয়ে, অঙ্ক ছাড়া গেটওয়ের উত্তর, ব্রাঞ্চের ইউজারের হাতে পুরো কোম্পানির সেটিংস ও অন্য ব্রাঞ্চের IP pool, পোর্টালের পাসওয়ার্ড বদলালেও পুরোনো লগিন, পাসওয়ার্ড অনুমান, SMS এর API key অন্য ঠিকানায় যাওয়া, পেমেন্টের চাবির দৈর্ঘ্য, CSP হেডার, carbon আপডেট। বাকি: openspout (PHP 8.3 লাগে) ও কয়েকটা ছোট, জেনে রাখা বিষয়। পুরো রিপোর্ট রিপোতে রাখা হয়নি
- **চাপ পরীক্ষা:** আলাদা ডাটাবেসে ৭,৫৭০ কাস্টমার, ৪৬ হাজার বিল, ৪৩ হাজার পেমেন্ট, ৩ লাখ সেশন। ২৩৮টা API র মাঝামাঝি সময় ১২ মিলিসেকেন্ড। ড্যাশবোর্ড ১.৫৭ → ০.৪৭ সেকেন্ড, মালিকের ড্যাশবোর্ড ১.৮ → ০.৮৬, এলাকা রিপোর্ট ০.৮৫ → ০.৩৭, প্যাকেজ রিপোর্ট ০.৬২ → ০.২৯। একসাথে ১৬ অনুরোধে সেকেন্ডে ৩২টা, কোনো ত্রুটি নেই। সবচেয়ে ধীর এখন কাস্টমার Excel (৩.৪ সেকেন্ড)
- **ঠিক করা ভুল:** একজন কাস্টমারের হিসাবে সমস্যা হলে বাকি সবার বিল আটকে যেত (`runDaily`), এখন শুধু তার নাম অ্যালার্টে আসে; ম্যাপে কাস্টমার খোঁজায় 500; অনেক কাস্টমারে ম্যাপ সাদা হয়ে যাওয়া
- **গাইড:** `docs/guides/` এ চারটা (HTML ও PDF), ডেমো তথ্যের আসল পর্দার ছবিসহ; গাইডের প্রতিটা বোতামের নাম `bn.js` এর সাথে মেলানো
- **টেস্ট:** backend এর ২৭৪টা টেস্ট পাস, pint ও oxlint ঠিক, build ঠিক
- **দেখা হয়নি:** BTRC খোঁজার রিপোর্টের কাগজ (2FA লাগে), পেমেন্ট স্লিপের PDF; লাইভ সার্ভারের নিজের গতি
- **লাইভ:** ডাটাবেসের ব্যাকআপ রেখে তোলা (release `20261227173954`); সব লগিন পেজ, `/pay` ও CSP হেডার দেখা, bKash আসল মোডে চালু, লগে নতুন ত্রুটি নেই, আটকে থাকা queue job নেই
- **পরবর্তী কাজ:** মালিকের তথ্য ও যাচাই (`chat_history.md` এর শেষ অংশ)
- **সমস্যা/নোট:** ডাটাবেসে টেবিল বদলায়নি

---

## 2026-12-27 — ভাষা আলাদা: English এ শুধু ইংরেজি, বাংলায় শুধু বাংলা
- **ফেজ:** UI (সব অ্যাপ); 🟢 লাইভে
- **কী করা হয়েছে:** সার্ভারের বার্তা, যাচাইয়ের লেখা, সিস্টেমের নাম ও Excel বাছাই করা ভাষায় (`X-Lang` হেডার, `Localize`); বাংলা পর্দায় কারিগরি শব্দ বাংলা অক্ষরে, সংখ্যা বাংলা ফন্টে, সময় "রাত ০৯:১৫"; ভাষা বদলালে রিলোড ছাড়া সব বদলায়। নিয়ম `architecture.md` §৫ক ও `UI.md` §২
- **পরিবর্তিত ফাইল:** নতুন `Core/Support/Translator`, `BanglaScript`, `FieldNameValidator`, `Core/Http/Middleware/Localize`, `lang/en/*`, `lang/bn/words.php`, `frontend/src/utils/bangla.js`, `dayjsBangla.js`, `src/fonts/`; বদলেছে `bn.js`, `en.js`, `components/site/defaults.js`, প্রায় ৬০টা পেজ
- **ঠিক করা ভুল:** ম্যাপে PON পোর্ট জোড়ার জানালা (এই কাজের মধ্যে ঢোকা ভুল); আবেদন ও মাঠের কাজের ফর্মে অক্ষাংশ/দ্রাঘিমাংশের নাম আসত না; অডিট লগে SMS, পেমেন্ট ও টিকেট সেটিংসের নাম আসত না
- **টেস্ট:** backend এর ২৬৯টা টেস্ট পাস (নতুন `TranslationTest`: কোডের প্রতিটা বাংলা বার্তার ইংরেজি আছে কি না দেখে); ব্রাউজারে দুই ভাষায় Studio র ৭১টা পেজ ও ৬৫টা পেজের ফর্ম/ড্রয়ার, রিসেলার, স্টাফ অ্যাপ, পোর্টাল ও ওয়েবসাইট; বাকি যা থাকে তা মানুষের লেখা, কমান্ড ও মডেলের নাম
- **লাইভ:** ডাটাবেসের ব্যাকআপ রেখে নতুন চেহারা ও ভাষা একসাথে তোলা (release `20261227150817`); ওয়েবসাইট, চার লগিন পেজ ও সার্ভারের বার্তা দুই ভাষায় দেখা, লগে নতুন ত্রুটি নেই। এর পরের ছোট ঠিক (লগিনের মোবাইল ঘরে নমুনা "০১XXXXXXXXX" → "০১৭১২৩৪৫৬৭৮") পরের deploy এ লাইভে গেছে
- **পরবর্তী কাজ:** মালিকের তথ্য ও যাচাই (`chat_history.md` এর শেষ অংশ): ছোট আসল bKash পেমেন্ট, একটা আসল রাউটার, আসল কাস্টমার তোলার আগে `demo:clear`
- **সমস্যা/নোট:** ডাটাবেসে টেবিল বদলায়নি

---

## 2026-12-27 — Studio ও রিসেলার প্যানেলের নতুন চেহারা (মালিকের দেওয়া নকশা)
- **ফেজ:** UI (সব ফেজের উপর); 🟢 লাইভে
- **কী করা হয়েছে:** মালিকের ৩টা HTML নকশা (`docs/Smart_ISP_365_*.html`) অনুযায়ী ড্যাশবোর্ড, সব কাস্টমার ও কাস্টমার ডিটেইলস; বাকি সব পেজ একই ধাঁচে; রিসেলার প্যানেলও। মেনুর নাম, ক্রম ও পেজ বদলায়নি (KYC এর অপেক্ষার সংখ্যা মেনুতে যোগ হয়েছে)
- **নতুন API:** `GET /studio/customers/summary`, `GET /studio/customers/{id}/activity`, `POST /studio/customers/{id}/notes`; ড্যাশবোর্ডে OLT, SMS ও ৭ দিনে মেয়াদ শেষের সংখ্যা
- **পরিবর্তিত ফাইল:** `components/` (`PanelLayout`, `PanelBrand`, `panel.css`, `panel-layout.css`, `Tiles`, `Section`, `Face`, `TypeTag`, `PageHeader`, `DataTable`, `table/*`), `theme.js`, `apps/studio/pages/Dashboard.jsx` ও `dashboard/`, `customers/` ও `customers/profile/`, সংখ্যার কার্ড থাকা ১৪টা পেজ, `apps/reseller/`; backend `CustomerController`, `CustomerActivityController`, `DashboardController`
- **ঠিক করা ভুল:** সেটিংস → Branch / Zone / Area এ গাছ নিজে খোলা থাকত না (সারির key ছিল না)
- **টেস্ট:** backend এর ২৬৪টা টেস্ট পাস; ব্রাউজারে Studio র ৭১টা পেজ কম্পিউটার ও মোবাইলে (390px), রিসেলারের ৯টা পেজ, ডার্ক মোডে ৯টা পেজ, কাস্টমার ডিটেইলসের ৮টা ট্যাব; ফিল্টার সেভ, কলাম বাছাই, প্রিন্ট
- **পরবর্তী কাজ:** ভাষা আলাদা করা ✔ (উপরের এন্ট্রি); লাইভে ✔
- **সমস্যা/নোট:** ডাটাবেসে টেবিল বদলায়নি

---

## 2026-12-27 — ওয়েবসাইট হুবহু মালিকের দেওয়া ছবির মতো
- **ফেজ:** ওয়েবসাইট (ধাপ ১৪ এর উপর)
- **কী করা হয়েছে:** হোমের ক্রম, মাপ, ফন্টের আকার, মেনু, হিরো, প্যাকেজ (৩টা, জনপ্রিয়টা মাঝে), ফুটার মেলানো; আঁকা ছবির বদলে ফাইবারের আসল ছবি; মতামতের অংশ; ভেতরের পাতাও একই মাপে
- **পরিবর্তিত ফাইল:** `website/website.css`, `Home.jsx`, `Layout.jsx`, `Packages.jsx`, `parts.jsx`, `fiber.webp` (নতুন), `components/site/defaults.js`, `SiteContent.php` (`banners.show`, `menu.payments`), ডেমো `Website.php`
- **টেস্ট:** ছবির সাথে পাশাপাশি তুলনা (1920px); মোবাইল 390px; 360 থেকে 1200px এ কিছু উপচে যায় না; Website ও Demo টেস্ট পাস
- **পরবর্তী কাজ:** মালিক: লোগো, আসল ফোন/ঠিকানা, নিজের সংখ্যা ও গ্রাহকের আসল মতামত দেওয়া
- **লাইভ:** ডাটাবেসের ব্যাকআপ রেখে তোলা হয়েছে (release `20261227120320`); লাইভের পাতা ছবির সাথে মিলিয়ে দেখা, মোবাইলসহ
- **সমস্যা/নোট:** ডাটাবেসে টেবিল বদলায়নি

---

## 2026-12-27 — ধাপ ১৬ লাইভে (smartispapp.com) ও bKash চালু
- **ফেজ:** ৫ঘ 🟢 লাইভে
- **কী করা হয়েছে:** ডাটাবেসের ব্যাকআপ রেখে `6da953a` তোলা (release `20261227112713`); bKash এর তথ্য লাইভ ডাটাবেসে encrypted, টোকেন পরীক্ষার পর চালু
- **টেস্ট:** `/pay` থেকে bKash এর আসল পেমেন্ট পেজ খোলে (টাকা দেওয়া হয়নি); ভার্চুয়াল RouterOS 6.49 ও 7.25 এ HTTPS দিয়ে বসানো (১৩–১৬ সেকেন্ড), কোড, লগিন, লগআউট, কোড চালু হওয়া; বাইরের 8728/8729 খোলা। লাইভের টেস্ট রাউটার ও কোড মুছে দেওয়া হয়েছে
- **পরবর্তী কাজ:** মালিক: ছোট আসল পেমেন্ট; `docs/hotspot-guide.md` ধরে একটা আসল রাউটার; আসল কাস্টমার তোলার আগে ডেমো তথ্য মোছা (`demo:clear`)
- **সমস্যা/নোট:** লাইভে অনলাইনে ভাউচার বিক্রি বন্ধ (এখন ডেমো রাউটার ও প্যাকেজ আছে), তাই লগিন পেজে "কোড কিনুন" বোতাম আসে না। এক মিনিটের কম চালিয়ে লগআউট করলে pull রাউটারে কোডটা "চালু" ধরা পড়ে না, পরের বার চালালে তখন থেকে মেয়াদ শুরু

---

## 2026-12-27 — ধাপ ১৬খ, ১৬গ, ১৬ঘ (ফেজ ৫ঘ): Hotspot লগিন পেজ ও MikroTik এর এক লাইনের কমান্ড
- **ফেজ:** ৫ঘ 🟢 তৈরি (লাইভে তোলা ও আসল রাউটারে যাচাই বাকি)
- **কী করা হয়েছে:**
  1. রাউটারের Hotspot লগিন পেজ: লোগো, শুধু কোডের ঘর, [অনলাইনে কোড কিনুন], হটলাইন; সময় বাকি, লগআউট ও ভুলের পেজ; সব বাংলায়
  2. Studio → রাউটার → "Hotspot সেটআপ": দুটো পোর্ট ও IP রেঞ্জ দিলে Terminal এ পেস্ট করার এক লাইন (RouterOS 6 ও 7); আগে ব্যাকআপ, চালু সেটিংসে মিললে থেমে যায়; মোছার আলাদা কমান্ড; লগিন পেজের ZIP
  3. Public IP ছাড়া রাউটার: নিজে ১০ সেকেন্ড পরপর এসে নতুন কোড নেয়, মেয়াদ শেষ কোড মোছে, কে চালু আছে জানায়; রিসেট হলে কোড আবার পায়
  4. walled garden এখন ডোমেইন ধরে; গাইড `docs/hotspot-guide.md`
- **পরিবর্তিত ফাইল:** migration `2027_01_01_100000`; নতুন `HotspotPages`, `RouterSetup`, `RouterPull`, `RouterPullController`, `Network/Resources/hotspot/`; বদলেছে `RouterController`, `RouterScripts`, `RouterSync`, `RouterPoller`, `RouterConnector`, `MikrotikDriver`, `Router`; frontend `network/HotspotSetup.jsx` (নতুন), `Routers.jsx`
- **টেস্ট:** পুরো ২৬৩টা backend টেস্ট পাস (নতুন `RouterPullTest`); ভার্চুয়াল MikroTik 6.49.24 ও 7.25.3 এ বসানো, ৪৫টা কোড, লগিন, ভুল কোড, গতির সীমা, মেয়াদ শেষ, মোছা, API দিয়ে PPPoE তৈরি ও বন্ধ; Studio ব্রাউজারে, মোবাইল মাপেও
- **পরবর্তী কাজ:** মালিকের অনুমতিতে লাইভে তোলা ও bKash চালু; তারপর HTTPS এ একটা রাউটার দিয়ে পরীক্ষা, লাইভ থেকে 8728 পোর্ট খোলা কি না দেখা
- **সমস্যা/নোট:** আসল রাউটার ও আসল AP তে চালানো হয়নি। শেয়ার্ড হোস্টিং 8728 আটকালে Public IP থাকা রাউটারেও "রাউটার নিজে আসে" ব্যবহার করতে হবে, তখন PPPoE চলবে না

---

## 2026-12-27 — ধাপ ১৬ক (ফেজ ৫ঘ): এক চাপে বিল পরিশোধ ও পেমেন্ট স্লিপ
- **ফেজ:** ৫ঘ 🟡 চলছে
- **কী করা হয়েছে:**
  1. `/pay`: কাস্টমার আইডি লিখলেই নাম (কিছুটা ঢাকা) ও বকেয়া আসে, এক চাপে গেটওয়ের পেজ; একাধিক গেটওয়ে থাকলে প্রতিটার নিজের বোতাম; কম-বেশি বা অগ্রিমও দেওয়া যায়
  2. গেটওয়ে বন্ধ থাকলেও বকেয়া ও অফিসের নম্বর দেখা যায়
  3. সফল হলে ফলাফলের পেজে (ওয়েবসাইট ও পোর্টাল) [পেমেন্ট স্লিপ ডাউনলোড]: A5 PDF, ব্রাউজারেই তৈরি
  4. মালিকের দেওয়া bKash এর লাইভ তথ্য যাচাই (শুধু টোকেন নেওয়া) ও লোকাল সেটিংসে এনক্রিপ্ট করে রাখা, বন্ধ অবস্থায়
- **পরিবর্তিত ফাইল:** `website/QuickPay.jsx`, `components/payment/PayResult.jsx`, `payApi.js`, নতুন `slipPdf.js`; `PayController::status` (নিজের পোর্টালে লগিন থাকলে পুরো নাম)
- **টেস্ট:** পেমেন্টের ১৮টা টেস্ট পাস; ব্রাউজারে টেস্ট গেটওয়ে দিয়ে পুরো পথ, ভুল আইডি, অগ্রিম, দুই গেটওয়ে, গেটওয়ে ছাড়া ও স্লিপের PDF দেখা হয়েছে
- **পরবর্তী কাজ:** ১৬খ, ১৬গ, ১৬ঘ; লাইভে bKash চালু (মালিকের অনুমতি লাগবে)
- **সমস্যা/নোট:** আসল bKash পেমেন্ট এখনো করা হয়নি

---

## 2026-12-26 — ধাপ ১৫ (ফেজ ৫গ): কাস্টমার আইডি দিয়ে লগিন, পোর্টালের অনুরোধ, Hotspot অর্ডারে আইডি; আর বাকি ছোট কাজ
- **ফেজ:** ৫গ 🟢 সম্পন্ন; সাথে ৫খ, ৬ ও ১০খ এর বাকি থাকা সফটওয়্যারের কাজ
- **কী করা হয়েছে:**
  1. **১৫ক:** পোর্টালে আইডি = কাস্টমার আইডি, পাসওয়ার্ড = মোবাইল নম্বর; নতুন PPPoE লাইনে ওই দুটোই নিজে বসে
  2. **১৫খ:** পোর্টাল থেকে প্যাকেজ বদল ও লাইন সরানোর অনুরোধ, Studio তে অনুমোদন, প্রতিটা ধাপ কাস্টমার দেখে; নিজে বদলাতে পারে শুধু অন্য (সেকেন্ডারি) মোবাইল
  3. **১৫গ:** ওয়েবসাইটে WiFi কোড কিনে পেমেন্ট সফল হলে কাস্টমার আইডি তৈরি; পেজে ও এক SMS এ আইডি, পাসওয়ার্ড, কোড; পোর্টালে "আমার WiFi কোড"; Studio তে আলাদা "Hotspot" কাস্টমার
  4. SNMP v3 ও SNMP Trap, Hotspot এ এক চাপে লগিন, কোন ঘটনায় Telegram যাবে তার সুইচ
  5. PHP 8.3 এ যাচাই, ব্যাকআপ থেকে রিস্টোরের মহড়া (`docs/go-live.md` §৫)
- **পরিবর্তিত ফাইল:** নতুন backend `Field/Models/ServiceRequest.php`, `ServiceRequestService`, `ServiceRequestController`, `Portal/.../PortalRequestController.php`, `Olt/Services/TrapListener.php`, `Olt/Console/DevicesTraps.php`, `tests/Feature/CustomerPortalTest.php`; বদলেছে `VoucherService`, `VoucherController`, `PayController`, `CustomerQuery`, ড্যাশবোর্ড ও রিপোর্টের গোনা, ডেমো; নতুন frontend `portal/PortalRequests.jsx`, `AltMobile.jsx`, `WifiCodes.jsx`, `studio/.../ServiceRequests.jsx`, `CustomerVouchers.jsx`, `components/field/RequestStages.jsx`
- **ডাটাবেস:** migration `2026_12_30_100000`, `2026_12_31_100000`, `2026_12_31_200000` (`database_schema.md` v2.6–v2.8); লোকালে চলেছে
- **টেস্ট:** ২৬০টা ফিচার টেস্ট পাস; lint, pint, build পরিষ্কার; আলাদা কপি ডাটাবেসে ব্রাউজারে লগিন, দুই ধরনের অনুরোধ ও অনুমোদন, টেস্ট গেটওয়েতে কোড কেনা (নতুন ও পুরোনো মোবাইল), পোর্টাল ও Studio এর নতুন পেজ, নকল রাউটার পেজে এক চাপে লগিন দেখা হয়েছে
- **ঠিক করা হয়েছে:** storage ফোল্ডার অ্যাপের বাইরে থাকলে ফাইলের ব্যাকআপে পাথ কাটা পড়ত (মহড়ায় ধরা পড়েছে; লাইভে এই সমস্যা ছিল না)
- **লাইভ:** মালিকের অনুমতিতে smartispapp.com এ deploy হয়েছে (release `20261226235406`, ৩টা migration চলেছে; আগের ডাটাবেসের কপি সার্ভারে `~/smartisp/pre-deploy/20261226125404.sql.gz`)। PHP 8.2 ই আছে
- **পরবর্তী কাজ:** `chat_history.md` এর শেষের অপেক্ষমাণ তথ্যগুলো (মালিকের কাছ থেকে)
- **সমস্যা/নোট:** আসল SMS, bKash/Nagad, MikroTik ও OLT তে দেখা হয়নি (তথ্য ও ডিভাইস নেই)। PHP 8.3.38 এ আলাদা কপিতে ২৬০টার মধ্যে ২৫৯টা পাস; বাকি একটা ফেল করে কারণ ওই কপিতে frontend build নেই

---

## 2026-12-26 — তালিকার বাড়তি সুবিধা: একসাথে কাজ, পুরো তালিকা প্রিন্ট/Excel, রিসাইকেল বিন, বিলের লিংক, আইডি কার্ড
- **ফেজ:** মালিকের অনুমোদিত ৬টা প্রস্তাব (`plan.md` §৩ক)
- **কী করা হয়েছে:**
  1. একসাথে অনেক সারি: কাস্টমার (SMS, লাইন বন্ধ/চালু), বকেয়া (SMS), বিল ও পেমেন্ট (এক পাতায় ১, ২ বা ৪টা প্রিন্ট, SMS এ লিংক), প্রোডাক্ট ও ইউজার (চালু/বন্ধ), কর্মচারী (আইডি কার্ড), বিন (ফেরত আনা)
  2. প্রতি তালিকায় পুরো তালিকা প্রিন্ট ও Excel (সর্বোচ্চ ৫০০০ সারি)
  3. রিসাইকেল বিন: ২৪ ধরনের জিনিস ৯০ দিন ফেরত আনা যায় (`/studio/settings/trash`)
  4. বিল ও রসিদ WhatsApp, SMS বা লিংক কপি; কাস্টমার লগিন ছাড়াই `/b/{token}` এ দেখে, প্রিন্ট ও পরিশোধ করতে পারে
  5. কলাম বাছাই, ফিল্টার মনে রাখা, পছন্দের ফিল্টার নাম দিয়ে রাখা
  6. কর্মচারীর ছবি ও আইডি কার্ড প্রিন্ট (৫৪ × ৮৬ মিমি, সামনে ও পেছনে)
- **পরিবর্তিত ফাইল:** নতুন backend `Core/Services/Trash.php`, `TrashController`, `ListExportController`, `PruneTrash`, `Billing/Services/BillLink.php`, `BillLinkController`, `tests/Feature/ListToolsTest.php`; নতুন frontend `components/table/`, `hooks/useFilters.js`, `useStored.js`, `billing/BulkPrint.jsx`, `documents.jsx`, `useShare.jsx`, `sms/BulkSmsDrawer.jsx`, `hrm/IdCards.jsx`, `EmployeePhoto.jsx`, `settings/Trash.jsx`, `website/BillPage.jsx`; বদলেছে `DataTable`, `RowActions` ও সব তালিকার পেজ
- **ডাটাবেস:** migration `2026_12_29_100000` (`trash_items`, `employees.photo`, দুটো SMS টেমপ্লেট); লোকালে চলেছে
- **টেস্ট:** ২৫২টা ফিচার টেস্ট পাস (`ListToolsTest` ৯টা); lint, pint, build পরিষ্কার; আলাদা কপি ডাটাবেসে ব্রাউজারে বাছাই, SMS এর আগে দেখা, লাইন বন্ধ, প্রিন্টের PDF, Excel, WhatsApp লিংক, পাবলিক বিল, ছবি, আইডি কার্ড ও বিন দেখা হয়েছে
- **ঠিক করা হয়েছে:** Excel এ "=" দিয়ে শুরু লেখা ফর্মুলা হয়ে যেত (`Core/Support/Xlsx.php`), এখন সাধারণ লেখা থাকে
- **লাইভ:** মালিকের অনুমতিতে smartispapp.com এ deploy হয়েছে (release `20261226225924`, migration চলেছে)
- **পরবর্তী কাজ:** `chat_history.md` এর শেষের অপেক্ষমাণ তথ্যগুলো (মালিকের কাছ থেকে)
- **সমস্যা/নোট:** SMS প্রোভাইডার বসানো নেই, তাই আসল SMS পাঠিয়ে দেখা হয়নি। `APP_KEY` বদলালে আগে পাঠানো বিলের লিংক আর খুলবে না

---

## 2026-12-26 — সব তালিকায় অ্যাকশন বাটন
- **ফেজ:** মালিকের নতুন চাহিদা
- **কী করা হয়েছে:** Studio এর তালিকাগুলোতে (ও রিসেলারের কাস্টমার তালিকায়) একই ক্রমে দেখুন, এডিট, প্রিন্ট, চালু/বন্ধ, মুছুন ও "আরও" মেনু। তালিকা থেকেই চালু/বন্ধ করার API; লাইনের সমস্যার খোলা নোটিশ এডিট; নতুন প্রিন্ট: ক্যাশ মেমো, পারচেজ অর্ডার, জার্নাল, টিকেট, কাজের শিট, আবেদন, কর্মচারী, ছুটি, মাসের বেতনের তালিকা
- **পরিবর্তিত ফাইল:** নতুন `ToggleController.php`, `components/RowActions.jsx`, `PrintDoc.jsx`, `LoadThen.jsx`, `utils/actionsColumn.js`, `customers/CustomerActions.jsx`, `EditCustomerDrawer.jsx`, `tests/Feature/ToggleTest.php`; বদলেছে `UserController`, `RouterController`, Olt `DeviceController`, `OutageController` ও তালিকার পেজগুলো
- **ডাটাবেস:** পরিবর্তন নেই
- **টেস্ট:** ২৪৩টা ফিচার টেস্ট পাস (`ToggleTest` ৫টা); lint, pint পরিষ্কার; আলাদা কপি ডাটাবেসে ব্রাউজারে ৩৯টা পেজের বাটন, ১৪ রকম প্রিন্ট, ৮টা এডিট, চালু/বন্ধ ও ফোনের মাপ দেখা হয়েছে
- **লাইভ:** মালিকের অনুমতিতে smartispapp.com এ deploy হয়েছে (release `20261226221922`, নতুন migration নেই)
- **পরবর্তী কাজ:** `plan.md` §৩ক এর ৬টা নতুন প্রস্তাবের মধ্যে মালিক যেগুলো বলবেন
- **সমস্যা/নোট:** লোকালে রাউটার ও OLT নেই, তাই তাদের কার্ডের চালু/বন্ধ শুধু টেস্টে দেখা হয়েছে, ব্রাউজারে নয়

---

## 2026-12-26 — সব মডিউলে ডেমো তথ্য (`demo:seed` / `demo:clear`)
- **ফেজ:** মালিকের ঠিক করা ক্রমের ৩ নম্বর
- **কী করা হয়েছে:** এক কমান্ডে ৬ মাসের ডেমো তথ্য: ব্রাঞ্চ, এলাকা, প্যাকেজ, কাস্টমার, KYC, বিল, পেমেন্ট, অনলাইন ও পার্সোনাল পেমেন্ট, রিসেলার, টিকেট, আবেদন, মাঠের কাজ, SMS, স্টক, অ্যাকাউন্টস, ডেডিকেটেড, HRM, রাউটার, Hotspot, OLT/ONU, সুইচ, ম্যাপ, BTRC লগ, ওয়েবসাইট। আসল সার্ভিস দিয়েই তৈরি, তাই জার্নাল ও কাস্টমারের পাওনা মেলে। আরেক কমান্ডে শুধু ডেমোটুকু মোছা যায়; পরে যোগ করা নিজের তথ্য থাকে
- **পরিবর্তিত ফাইল:** নতুন মডিউল `Demo/`, `tests/Feature/DemoTest.php`; ডেমো ঠিকানায় কিছু না পাঠানোর জন্য `RouterConnector`, `SnmpConnector`, `RouterPoller`, `DevicePoller`, `RouterSync`, `SmsService`, `LogMonitor`; `AutoPoster` (একসাথে জার্নাল লেখা); `.gitattributes` (`*.sh` সব সময় LF)
- **ডাটাবেস:** নতুন টেবিল নেই; settings `demo.manifest`
- **টেস্ট:** ২৩৮টা ফিচার টেস্ট পাস (`DemoTest` ২টা: ফাঁকা টেবিল নেই, হিসাব মেলে, মোছার পর আগের অবস্থা); MySQL এ আলাদা ডাটাবেসে বসানো ও মোছা; ব্রাউজারে Studio র ৬৪টা পাতা, স্টাফ, রিসেলার, পোর্টাল ও ওয়েবসাইট
- **লোকাল:** আসল লোকাল ডাটাবেসে ডেমো বসানো হয়েছে
- **লাইভ:** smartispapp.com এ deploy হয়েছে (release `20261226164017`, নতুন ৩টা migration সহ): নতুন ওয়েবসাইট, BTRC লগ, RADIUS, ডেমোর কমান্ড। মালিক "লাইভেও দেন" বলার পর লাইভেও ডেমো তথ্য বসানো (আগের কপি সার্ভারে `~/smartisp/backups/`); স্টাফ, রিসেলার, কাস্টমার ও ম্যানেজার লগিন লাইভে দেখা
- **পরবর্তী কাজ:** আসল কাস্টমার তোলার আগে লাইভে `demo:clear`; ফেজ ৬ এর বাকি OLT মডেল পেলে
- **সমস্যা/নোট:** ব্যাকআপ ও সার্ভার হেলথে ডেমো নেই। বসাতে ডিস্ক ধীর হলে ৫–৮ মিনিট লাগে। আসল কাজ শুরুর আগে `demo:clear`

---

## 2026-12-26 — FreeRADIUS ও IP–MAC binding (ফেজ ৩ এর বাকি)
- **ফেজ:** ৩
- **কী করা হয়েছে:** প্রতি রাউটারে লগিন রাউটারে না RADIUS এ তা বাছা; ইউজার, গতি, বন্ধ/চালু, ভাউচার ও MAC লক RADIUS এ লেখা; accounting থেকে ঠিক সেকেন্ডে সেশন; সার্ভার বন্ধের অ্যালার্ট; শেষ ব্যর্থ লগিন প্রোফাইলে; Static কানেকশনে IP–MAC বাঁধা; Ubuntu তে FreeRADIUS বসানোর স্ক্রিপ্ট
- **পরিবর্তিত ফাইল:** নতুন `Network/Services/RadiusStore.php`, `RadiusServer.php`, `Network/Console/RadiusSync.php`, `deploy/ubuntu/radius.sh`, `tests/Feature/RadiusTest.php`; বদলেছে `MikrotikDriver`, `RouterSync`, `RouterPoller`, `RouterScripts`, `RouterAudit`, `Router`, `RouterController`, `SessionController`, `Routers.jsx`, `ServiceNetwork.jsx`
- **ডাটাবেস:** migration `2026_12_28_100000` লোকাল আসল ডাটাবেসে চালানো
- **টেস্ট:** ২৩৬টা ফিচার টেস্ট পাস (`RadiusTest` ৭টা, Status-Server প্যাকেট RFC 5997 এর নমুনার সাথে মেলানো); lint, pint পরিষ্কার; ব্রাউজারে রাউটারের ফর্ম, স্ক্রিপ্ট ও সেটিংস
- **পরবর্তী কাজ:** সব মডিউলে ডেমো তথ্য (`demo:seed` / `demo:clear`), তারপর একবারে লাইভ সার্ভারে। ফেজ ৬ এর বাকি (ONU authorize, VLAN, SNMP Trap/v3) মালিকের OLT মডেল পেলে
- **সমস্যা/নোট:**
  - আসল FreeRADIUS বা রাউটারে চালানো হয়নি; `radius.sh` এর শুধু লেখার ভুল দেখা হয়েছে (`bash -n`)। queries.conf ও টেবিল FreeRADIUS 3.2.5 এর মূল ফাইলের সাথে মেলানো
  - ধাপ ১০ এর সময়ের "সব ফিচার টেস্ট" এর তালিকায় `BtrcTest` ছিল না (আলাদা চালানো হয়েছিল); এখন একসাথে চলে ও পাস

---

## 2026-12-26 — ধাপ ১০: BTRC লগ (ফেজ ৪) ও Ubuntu সার্ভারের স্ক্রিপ্ট
- **ফেজ:** ৪
- **কী করা হয়েছে:** syslog ও NAT লগ (NetFlow v9/IPFIX) নেওয়ার কালেক্টর; Public IP + পোর্ট + সময় থেকে কাস্টমার; কাস্টমার ধরে লগ; নির্দিষ্ট পোর্টের NAT ও স্ক্রিপ্ট; দৈনিক আর্কাইভ ও SHA-256 চেইন; মাসিক রিপোর্ট; 2FA কোড ও মোছা যায় না এমন সার্চ অডিট; অ্যালার্ট; Windows ও Ubuntu এর স্ক্রিপ্ট
- **পরিবর্তিত ফাইল:** নতুন `backend/app/Modules/Btrc/`, `frontend/src/apps/studio/pages/btrc/`, `deploy/ubuntu/`, `deploy/windows/install-log-collector.ps1`, `tests/Feature/BtrcTest.php`; বদলেছে `RouterPoller` (syslog থেকে আসা সেশন মেলানো), `Backup/Support/Database`, `NocController`, `Permissions`, `Dashboard.jsx`, `Noc.jsx`
- **ডাটাবেস:** migration `2026_12_27_100000` লোকাল আসল ডাটাবেসে চালানো (৬টা নতুন টেবিল)
- **টেস্ট:** সব ফিচার টেস্ট পাস, `BtrcTest` ১২টা (আসল UDP প্যাকেটসহ); lint, pint পরিষ্কার; ব্রাউজারে সাময়িক ডাটাবেসে সব পেজ, `logs:listen` এ বানানো প্যাকেট পাঠিয়ে
- **পরবর্তী কাজ:** ফেজ ৩ এর বাকি (FreeRADIUS, IP–MAC binding), ফেজ ৬ এর বাকি, তারপর সব মডিউলে ডেমো তথ্য
- **সমস্যা/নোট:**
  - আসল MikroTik এ যাচাই হয়নি: লগের লেখার ধরন ও IPFIX এর ঘর নির্দেশিকা থেকে নেওয়া
  - ClickHouse শুধু নকল সার্ভারে পরীক্ষা; `deploy/ubuntu/*.sh` এর শুধু লেখার ভুল দেখা হয়েছে (`bash -n`), আসল Ubuntu তে চালানো হয়নি
  - লোকাল পিসিতে কালেক্টর বসানো হয়নি; রাউটার যোগ হলে `install-log-collector.ps1`

---

## 2026-12-26 — লোগো থাকলে শুধু লোগো, না থাকলে শুধু নাম
- **কী করা হয়েছে:** Studio ও রিসেলারের সাইডবার, সব লগিন পেজ ও ওয়েবসাইটে একই নিয়ম; সাইডবারে এখন কোম্পানির নিজের নাম বা লোগো
- **টেস্ট:** ব্রাউজারে লোগোসহ, লোগো ছাড়া ও ছোট সাইডবারে; lint পরিষ্কার
- **পরবর্তী কাজ:** ধাপ ১০ (BTRC) চলছে

---

## 2026-12-26 — ওয়েবসাইটের নতুন ডিজাইন, সব লেখা এডমিন থেকে
- **ফেজ:** ১০খ
- **কী করা হয়েছে:** মালিকের দেখানো নমুনার মতো নতুন ডিজাইন (নিজেদের কোড, আঁকা ও লেখা); নতুন পেজ `/packages`, `/about`; প্রতিটা অংশের লেখা, ছবি, লিংক, আইকন ও রং Studio থেকে দুই ভাষায় বদলানো যায়; প্যাকেজে জনপ্রিয় চিহ্ন, হোম পেজ ও সুবিধার তালিকা; মিডিয়া সার্ভার ইচ্ছা করলে সাইটে
- **পরিবর্তিত ফাইল:** `Cms/Support/SiteContent.php`, `CmsController`, `SiteController`, `Seo`, Package ও MediaServer মডেল; `frontend/src/apps/website/`, `components/site/`, `studio/pages/cms/SiteTexts.jsx`
- **ডাটাবেস:** migration `2026_12_26_200000` লোকাল আসল ডাটাবেসে চালানো
- **টেস্ট:** সব টেস্ট পাস (২১৮টা, ইউনিটসহ, `WebsiteTest` ১০টা); lint, pint পরিষ্কার; i18n ৩৫৪৯/৩৫৪৯; ব্রাউজারে সব পাতা (কম্পিউটার ও মোবাইল) ও এডিটর (সেভ, ছবি, English, মতামত, শুরুর লেখায় ফেরা)
- **পরবর্তী কাজ:** ধাপ ১০ (BTRC লগ) এর সফটওয়্যার, তারপর ফেজ ৩ ও ৬ এর বাকি, তারপর সব মডিউলে ডেমো তথ্য
- **সমস্যা/নোট:** লাইভ সার্ভারে এখনো আগের ডিজাইন; মালিকের কথামতো সব শেষ হলে একবারে deploy

---

## 2026-12-26 — ধাপ ১৪: ওয়েবসাইট, API, ইমেইল, মালিকের ড্যাশবোর্ড (ফেজ ১০খ)
- **ফেজ:** ১০খ এর সফটওয়্যার অংশ
- **কী করা হয়েছে:** ওয়েবসাইটের CMS (পাতা, ব্লগ, ব্যানার, FAQ, কভারেজ, যোগাযোগ) ও SEO, বাইরের API টোকেন ও ডকস, ইমেইলে অ্যালার্ট ও সারাংশ, মালিকের ড্যাশবোর্ড, PWA, Go-Live তালিকা ও স্টাফ গাইড
- **ঠিক করা:** চাপের সময় Windows Apache এ মাঝে মাঝে ৫০০ এরর (`.env` এর মান হারাত); লাইব্রেরি `league/commonmark` এর নিরাপত্তা আপডেট; অব্যবহৃত `storage/{path}` রুট বন্ধ
- **পরিবর্তিত ফাইল:**
  - backend: `Cms/`, `Integration/`, `Notification/Services/OfficeMail`, `Report/Services/ExecutiveReport`, migration `2026_12_26_100000`, `routes/web.php`, `bootstrap/app.php`, `tests/Feature/WebsiteTest.php`
  - frontend: `studio/pages/cms/`, `settings/Integrations.jsx`, `reports/Executive.jsx`, `website/`, `components/site/`, `InstallApp.jsx`
  - `docs/go-live.md`, `docs/staff-guide.md`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৫টা নতুন টেবিল)
- **টেস্ট:** সব টেস্ট পাস (২১৬টা, ইউনিটসহ, `WebsiteTest` ৮টা); lint, pint পরিষ্কার; i18n ৩৪৪৩/৩৪৪৩; build ঠিক; সাময়িক ডাটাবেসে ব্রাউজারে সব নতুন পাতা (মোবাইলেও)। লোকাল লোড টেস্ট: একসাথে ২৫ জন, ২০০০ অনুরোধে ব্যর্থ ০, ৯৫% ০.৪৫ সেকেন্ডের মধ্যে। লাইভে (smartispapp.com, সংস্করণ `20261226122714`): সব পাতা 200, অজানা পাতা 404, ২৮টা migration, ব্যর্থ জব ও এরর লগ নেই
- **পরবর্তী কাজ:** `docs/go-live.md` ধরে তথ্য বসানো ও পাইলট; রিকভারি মহড়া (Google Drive যুক্ত হলে); ধাপ ১০ (BTRC) তথ্যের অপেক্ষায়
- **সমস্যা/নোট:** `openspout` এর একটা নিরাপত্তা সতর্কতা রয়ে গেছে (বানানো Excel ফাইল দিয়ে মেমোরি শেষ করা); আপডেটে PHP 8.3 লাগে। ইমপোর্ট শুধু অনুমতি পাওয়া কর্মীরা করেন বলে ঝুঁকি কম। আসল SMTP ও আসল ফোনে PWA ইনস্টল পরীক্ষা হয়নি

---

## 2026-12-26 — smartispapp.com এ প্রথম deploy
- **ফেজ:** ১০খ এর cPanel deploy অংশ
- **কী করা হয়েছে:** cPanel সার্ভারে বসানোর স্ক্রিপ্ট; প্রথম সংস্করণ চালু; ডাটাবেস, `.env`, সুপার এডমিন ও cron তৈরি
- **পরিবর্তিত ফাইল:** `deploy/cpanel/` (`deploy.sh`, `remote.sh`, `index.php`, `htaccess`), `frontend/vite.config.js` (`APP_BASE_PATH`, `APP_OUT_DIR`)
- **ডাটাবেস:** লাইভে ২৭টা migration; টেবিল বদলায়নি
- **টেস্ট:** লাইভে চার প্যানেলের পেজ 200, `.env` ও `.git` 403, http ও www ঠিক জায়গায় যায়, সুপার এডমিন লগিন কাজ করে, শিডিউলার ও কিউ চলে
- **পরবর্তী কাজ:** ধাপ ১৪ এর বাকি অংশ (ওয়েবসাইট, ডেভেলপার টুল, PWA, Go-Live)। ধাপ ১০ (BTRC) তথ্যের অপেক্ষায়
- **সমস্যা/নোট:** সার্ভারে rclone নেই, তাই Google Drive ব্যাকআপ বাকি; সার্ভার থেকে আসল MikroTik/OLT এ সংযোগ পরীক্ষা হয়নি

---

## 2026-12-26 — ধাপ ১৩: HRM (ফেজ ১০ক)
- **ফেজ:** ১০ক (দফা ৫ শেষ)
- **কী করা হয়েছে:** কর্মচারী, হাজিরা (ফোন, মেশিনের ফাইল, হাতে), ছুটি, অগ্রিম, মাসের বেতন ও হিসাবে অটো এন্ট্রি, বেতনের রসিদ, স্টেটমেন্ট, নিজের হাজিরা/ছুটি/বেতনের পাতা
- **পরিবর্তিত ফাইল:**
  - backend: `Hrm/` মডিউল, migration `2026_12_24_600000`, `tests/Feature/HrmTest.php`; `ApiResponse::paged()`, অনুমতি `hrm.*`, `payroll.*`
  - frontend: `studio/pages/hrm/`, `components/hr/`, `staff/pages/MyHrPage.jsx`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (১১টা নতুন টেবিল, ২টা হিসাবের খাত)
- **টেস্ট:** সব টেস্ট পাস (২০৮টা, `HrmTest` ৭টা); lint, pint পরিষ্কার; i18n ৩২৬৫/৩২৬৫; build ঠিক। সাময়িক ডাটাবেসে ব্রাউজারে কর্মচারী থেকে বেতন দেওয়া ও স্টাফ অ্যাপের হাজিরা পর্যন্ত চালিয়ে দেখা
- **পরবর্তী কাজ:** smartispapp.com এ বসানো (হয়েছে); তারপর ধাপ ১৪। ধাপ ১০ (BTRC) তথ্যের অপেক্ষায়
- **সমস্যা/নোট:** আসল হাজিরা মেশিনের ফাইল ও আসল ফোনের GPS দিয়ে পরীক্ষা হয়নি

---

## 2026-12-26 — ধাপ ১২: GIS ম্যাপ ও ফাইবার (ফেজ ৭)
- **ফেজ:** ৭ (দফা ৫)
- **কী করা হয়েছে:** নেটওয়ার্ক ম্যাপ (আঁকা, সরানো, ভাগ করা), কোর ও স্প্লিটারের জোড়া, লাইনের রাস্তা ও সিগন্যালের হিসাব, কারা আক্রান্ত → খবর, ডায়াগ্রাম, স্টাফ অ্যাপে GPS দিয়ে পয়েন্ট ও কাস্টমারের বাসা
- **পরিবর্তিত ফাইল:**
  - backend: `Gis/` মডিউল, migration `2026_12_24_500000`, `tests/Feature/GisTest.php`
  - frontend: `studio/pages/gis/`, `components/gis/`, `staff/pages/MapPoint.jsx`, `staff/components/CustomerPlace.jsx`; নতুন প্যাকেজ `leaflet`, `@xyflow/react`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৬টা নতুন টেবিল)
- **টেস্ট:** সব টেস্ট পাস (২০১টা, `GisTest` ৬টা); lint, pint পরিষ্কার; i18n ৩০৫০/৩০৫০; build ঠিক। সাময়িক ডাটাবেসে ব্রাউজারে: পয়েন্ট, ক্যাবল, জোড়া, ভাগ, রাস্তা, কারা আক্রান্ত, ডায়াগ্রাম (ডার্ক মোডেও), সেটিংস, স্টাফ অ্যাপ
- **পরবর্তী কাজ:** ধাপ ১৩ (HRM)
- **সমস্যা/নোট:** আসল ফোনের GPS দিয়ে পরীক্ষা হয়নি

---

## 2026-12-23 — ধাপ ১১: মাঠের কাজ, স্টাফ অ্যাপ ও NOC (ফেজ ৮খ)
- **ফেজ:** ৮খ (দফা ৫)
- **কী করা হয়েছে:**
  - **আবেদন:** ওয়েবসাইট, অফিস ও স্টাফ অ্যাপ থেকে; সার্ভে → অনুমোদন → লাইন বসানো → চালু
  - **ওয়ার্ক অর্ডার:** দায়িত্ব, সময়, "পৌঁছেছি", ছবি, মাল, OTP, কর্মীর হিসাব
  - **লাইনের সমস্যা:** জায়গা ধরে পোর্টালে বার্তা ও SMS
  - **NOC:** এক পাতায় সব, দেয়ালের টিভির জন্য বড় পর্দা, ২৪ ঘণ্টার গ্রাফ
  - ওয়েবসাইটে প্যাকেজের তালিকা; স্টাফ অ্যাপ ফোনে বসানো যায়
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Field/` মডিউল, `Core/Support/Location`, `Notification/Services/BulkSms`, `Monitoring` এ NOC; migration `2026_12_24_400000`; `tests/Feature/FieldTest.php`
  - নতুন frontend: `studio/pages/support/` (ConnectionRequests, WorkOrders, Outages ও ড্রয়ার), `studio/pages/network/Noc.jsx`, `staff/pages/` (WorkOrderView, NewConnection), `website/Apply.jsx`, `components/field/`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৭টা নতুন টেবিল)
- **টেস্ট:**
  - সব টেস্ট পাস: ১৯৫টা, এর মধ্যে `FieldTest` ৬টা; lint, pint পরিষ্কার; i18n ২৮৮৭/২৮৮৭; build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে: ওয়েবসাইটের আবেদন (ও একই নম্বরে দ্বিতীয়বার), সার্ভে, স্টাফ অ্যাপে শেষ করা, অনুমোদন, লাইন বসানোর কাজ, টিকেট থেকে কাজ, সমস্যার খবর পোর্টালে, NOC ও বড় পর্দা
  - পরীক্ষায় ধরা পড়া ও ঠিক করা: ব্রাঞ্চ একটাই হলে অনুমোদন আটকে যেত; কাজের ইতিহাসে ভুল অবস্থার নাম; NOC তে ব্যাকআপ না থাকলেও সবুজ
- **পরবর্তী কাজ:** ধাপ ১২ (GIS ম্যাপ ও ফাইবার)
- **সমস্যা/নোট:**
  - ফোনে আসল GPS, আসল SMS এর OTP ও ফোনে অ্যাপ বসানো পরীক্ষা হয়নি (HTTPS ও SMS অ্যাকাউন্ট লাগবে)

---

## 2026-12-23 — ধাপ ৯: OLT, ONU ও switch (ফেজ ৬) — দফা ৪ সম্পন্ন
- **ফেজ:** ৬
- **কী করা হয়েছে:**
  - **OLT:** যোগ, সংযোগ পরীক্ষা, ৯টা ব্র্যান্ড-প্রোফাইল (VSOL, BDCOM, C-Data, Huawei, ZTE), নিজের OID বসানো
  - **ONU:** তালিকা ও ফিল্টার, সিগন্যাল, দূরত্ব, বন্ধের কারণ (ফাইবার না বিদ্যুৎ), ইতিহাসের গ্রাফ, "এখনই মাপুন", রিবুট (C-Data ও Huawei GPON)
  - **কাস্টমার মেলানো:** ইনভেন্টরির সিরিয়াল/MAC, তারপর OLT এ লেখা PPPoE নাম বা কাস্টমার কোড, নাহলে হাতে
  - **টুল:** PON সারাংশ, পোর্ট ও লাইভ গতি, MAC টেবিল, ping, OLT কী পাঠায়, OID খোঁজা
  - **Switch:** পোর্ট, গতি, MAC; পোর্ট নজরে রাখা
  - **অ্যালার্ট:** ডিভাইস বন্ধ, PON এ একসাথে অনেক ONU বন্ধ, খারাপ সিগন্যাল, নজরে রাখা পোর্ট বন্ধ
  - সিগন্যাল দেখা যায়: কাস্টমার প্রোফাইল, স্টাফ অ্যাপ, ড্যাশবোর্ড
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Olt/` মডিউল; migration `2026_12_24_300000_create_olt_tables`; `tests/Feature/OltTest.php`, `tests/Support/FakeSnmp.php`, `tests/Support/snmp-simulator.php` (নকল OLT, UI পরীক্ষার জন্য)
  - নতুন frontend: `studio/pages/network/` (Olt, Switches, ServiceOnu, `olt/`), `components/Onu*.jsx`, `hooks/useDevices.js`, `utils/onu.js`
  - বদল: DashboardController, StaffController (কাস্টমারের অনলাইন অবস্থা স্টাফ অ্যাপে আসছিল না, এখন আসে), AuditLog, AuditLogger (SNMP community ঢেকে রাখে); ড্যাশবোর্ড, কাস্টমার ও স্টাফের পেজ; i18n
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৪টা নতুন টেবিল)
- **টেস্ট:**
  - সব টেস্ট পাস: ১৮৯টা, এর মধ্যে `OltTest` ৭টা (একটায় আসল UDP তে SNMP প্রোটোকল)
  - lint, pint পরিষ্কার; i18n ২৬৩৪/২৬৩৪; build ঠিক
  - সাময়িক ডাটাবেস, ১২০টা ONU এর নকল Huawei OLT ও ২৮ পোর্টের নকল switch এ ব্রাউজারে: যোগ, ভুল community, পড়া, ফিল্টার, মাপা, কাস্টমার বসানো/সরানো, রিবুট, সব টুল, সেটিংস, PON বন্ধ ও ডিভাইস বন্ধের অ্যালার্ট, স্টাফ অ্যাপ, ইংরেজি ও মোবাইল
- **পরবর্তী কাজ:** ধাপ ১০ (BTRC লগ, FreeRADIUS): Linux সার্ভার ও BTRC এর তথ্য লাগবে; সেগুলো না পেলে আগে ধাপ ১১
- **সমস্যা/নোট:**
  - ⚠ আসল OLT বা switch এ কিছুই পরীক্ষা হয়নি। প্রোফাইল বানানো হয়েছে ব্র্যান্ডের MIB ফাইল দেখে। যেগুলো MIB এ মেলানো যায়নি: ZTE এর সিগন্যালের হিসাব ও অবস্থার নম্বর, VSOL GPON এর অবস্থার নম্বর, BDCOM GPON ও Huawei EPON এর একক। ভুল হলে "OLT কী পাঠায় দেখুন" থেকে ধরা যাবে ও এডিট থেকে ঠিক করা যাবে
  - ONU authorize/deregister/VLAN, SNMP Trap ও v3 হয়নি

---

## 2026-12-23 — ধাপ ৮: MikroTik রাউটার (ফেজ ৩)
- **ফেজ:** ৩
- **কী করা হয়েছে:**
  - **রাউটার:** যোগ, সংযোগ পরীক্ষা, স্বাস্থ্য, লাইভ গতি; "শুধু দেখা" ও "নিয়ন্ত্রণ" মোড; না পেলে অ্যালার্ট
  - **রাউটারে লেখা:** PPPoE, Hotspot, DHCP ও Static এর ইউজার, গতি, চালু/বন্ধ কিউ দিয়ে; ব্যর্থ হলে কারণসহ তালিকা ও আবার পাঠানো
  - **পড়া:** অনলাইন তালিকা, সেশনের ইতিহাস, দৈনিক ডাটা ব্যবহার, ফিক্সড IP এর ইতিহাস
  - **PPPoE অডিট** ও রাউটারের নতুন ইউজারদের Excel
  - **ভাউচার:** ব্যাচ, কার্ড প্রিন্ট, দোকানে বিক্রি, ওয়েবসাইটে কেনা (`/hotspot`); টাকা জার্নালে ওঠে
  - **IP Pool**, "বিল বকেয়া" পেজ (`/unpaid`), রাউটারের স্ক্রিপ্ট ও login.html
  - অনলাইন অবস্থা: ড্যাশবোর্ড, কাস্টমার, স্টাফ, রিসেলার ও পোর্টালে
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Network/` মডিউল; migration `2026_12_24_200000_create_network_tables`; `tests/Feature/NetworkTest.php`, `tests/Support/FakeRouter.php`, `tests/Support/router-simulator.php` (নকল রাউটার, UI পরীক্ষার জন্য)
  - নতুন frontend: `studio/pages/network/` (৭টা ফাইল), `website/Hotspot.jsx`, `components/LineChart.jsx`, `components/OnlineTag.jsx`, `hooks/useRouters.js`, `utils/network.js`
  - বদল: Payment (ভাউচার কেনা), Accounts, Customer, Billing, Portal, Core; কাস্টমার, রিসেলার, স্টাফ ও পোর্টালের পেজ; i18n
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৮টা নতুন টেবিল, `customer_services` এ ৭টা কলাম), `RoleSeeder` চালানো
- **টেস্ট:**
  - সব টেস্ট পাস: ১৮২টা, এর মধ্যে `NetworkTest` ১৮টা (একটায় আসল TCP তে RouterOS API প্রোটোকল)
  - lint, pint পরিষ্কার; i18n ২৪৬৯/২৪৬৯; build ঠিক
  - সাময়িক ডাটাবেস ও নকল রাউটারে ব্রাউজারে: রাউটার যোগ, ভুল পাসওয়ার্ড, অডিট, নিয়ন্ত্রণ চালু, লাইভ গ্রাফ, লাইন কাটা, ভাউচার বানানো/বিক্রি/প্রিন্ট, টেস্ট গেটওয়েতে কোড কেনা, IP Pool, পোর্টাল, ইংরেজি ও মোবাইল
  - ব্রাউজারে পাওয়া ও ঠিক করা: চালু রাউটারে প্রথমবার নিয়ন্ত্রণ নিলে সব গ্রাহকের লাইন একসাথে কেটে যেত এবং রাউটারে হাতে দেওয়া ফিক্সড IP ও MAC মুছে যেত; এখন কোনোটাই হয় না (আলাদা টেস্ট আছে)
- **পরবর্তী কাজ:** ধাপ ৯ (OLT ও ONU)
- **সমস্যা/নোট:**
  - ⚠ আসল MikroTik এ কিছুই পরীক্ষা হয়নি; রাউটারের স্ক্রিপ্টগুলোও না। আগে টেস্ট রাউটারে দেখতে হবে
  - FreeRADIUS ধাপ ১০ এ (Linux সার্ভার লাগে); IP–MAC ARP binding ও কেনা কোড SMS এ পাঠানো হয়নি
  - রাউটার যোগের প্রথম দিনে চলতি সেশনের আগের ডাটাও ওই দিনের ব্যবহারে ধরা হয়

---

## 2026-12-23 — ধাপ ৭: অ্যাকাউন্টস (ফেজ ৯খ) — দফা ৩ সম্পন্ন
- **ফেজ:** ৯খ
- **কী করা হয়েছে:**
  - **অটো জার্নাল:** বিল, পেমেন্ট, মওকুফ, রিসেলার, পারচেজ, স্টক, বিক্রি, জামানত ও ভেন্ডরের প্রতিটা লেনদেনের ডাবল-এন্ট্রি; `accounts:sync` (১০ মিনিটে) বাদ পড়া তোলে
  - **ক্যাশ ও ব্যাংক:** একাধিক হিসাব, মাধ্যম অনুযায়ী জমা, টাকা সরানো (চার্জসহ), গুনে মেলানো, হিসাব বন্ধের তারিখ
  - **আয় ও খরচ:** ভাউচার, রসিদের ছবি, সীমার বেশি হলে অনুমোদন, উল্টো এন্ট্রিতে বাতিল, প্রিন্ট; হাতে জার্নাল
  - **স্টাফের হাতের টাকা:** কার হাতে কত, অফিসে জমা, স্টাফ অ্যাপে "আমার হাতে নগদ"
  - **ভেন্ডর:** Upstream ও মাসিক বিল, বিল ও পেমেন্ট বাতিল
  - **ডেডিকেটেড ক্লায়েন্ট:** লিংক, মাসিক ও আলাদা বিল, VAT, AIT, মূসক-৬.৩, পেমেন্ট, স্টেটমেন্ট
  - **রিপোর্ট:** লাভ-ক্ষতি, ব্যালেন্স শিট, ক্যাশ ফ্লো, মাসভিত্তিক, রেওয়ামিল, খতিয়ান, জাবেদা, VAT; প্রিন্ট ও Excel
  - **কাস্টমারের শেষ হিসাব:** ডিভাইস, জামানত, বকেয়া ও অগ্রিম ফেরত এক পাতায়
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Accounts/` মডিউল (Models ১৩টা, Services ৭টা, Controllers ৭টা, কমান্ড `accounts:sync` ও `accounts:monthly`); migration `2026_12_24_100000_create_accounts_tables`; `tests/Feature/AccountsTest.php`
  - নতুন frontend: `studio/pages/accounts/` (১৪টা ফাইল), `inventory/Vendors.jsx`, `customers/FinalSettlement.jsx`, `staff/components/WalletCard.jsx`, `components/MoneyAccountField.jsx`, `hooks/useMoneyAccounts.js`, `hooks/useBlobUrl.js`, `utils/words.js` (টাকা কথায়)
  - বদল: Billing, Customer, Inventory, Core, Notification, Report মডিউল; টাকা জমা, রিসেলার, বিক্রি, ডিভাইস, অনুমোদন ও কালেকশনের ফর্ম; মেনু; i18n
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (১৩টা নতুন টেবিল, ৪৪টা শুরুর খাত, ৫টা টাকার হিসাব), `RoleSeeder` চালানো
- **টেস্ট:**
  - সব টেস্ট পাস: ১৬৪টা (৪৭২৩ assertion), এর মধ্যে `AccountsTest` ১৯টা
  - lint, pint পরিষ্কার; i18n ২২১২/২২১২; build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে: ৮টা পেজ ও ৮টা রিপোর্ট; খরচ, টাকা সরানো, গুনে মেলানো, জার্নাল, ভেন্ডর বিল, ডেডিকেটেড বিল থেকে চালান ও পেমেন্ট; মোবাইলে টাকা নেওয়া → অফিসে জমা → গ্রহণ; ৳৮,০০০ খরচ → অনুমোদন; ডিভাইস ফেরত ও অগ্রিম ফেরত। শেষে ডেবিট = ক্রেডিট, আর কাস্টমারের বকেয়া জার্নালের সাথে মেলে
  - ব্রাউজারে পাওয়া ও ঠিক করা: "15 কত দিন" লেখা, ভাউচারে নাম ও সময় একসাথে লেগে থাকা, জামানত "পরে ঠিক করব" এর ফাঁকা মান, টেবিলের সতর্কবার্তা
- **পরবর্তী কাজ:** দফা ৪ — ধাপ ৮ (MikroTik), তারপর ধাপ ৯ (OLT)
- **সমস্যা/নোট:**
  - মালিককে প্রতিটা হিসাবের শুরুর ব্যালেন্স ও কোম্পানির BIN বসাতে হবে
  - মূসক-৬.৩ এর ফরম্যাট হিসাবরক্ষক বা VAT পরামর্শক দিয়ে যাচাই করাতে হবে
  - জার্নালের কোনো লাইনে ভুল হলে বার্তা উপরে আসে, নির্দিষ্ট ঘরে লাল দাগ নাও পড়তে পারে

---

## 2026-12-23 — ধাপ ৬: ইনভেন্টরি ও প্রোডাক্ট বিক্রি (ফেজ ৯ক)
- **ফেজ:** ৯ক (দফা ৩ এর প্রথম ধাপ)
- **কী করা হয়েছে:**
  - **প্রোডাক্ট ও গুদাম:** ক্যাটাগরি; প্রোডাক্ট (একক পিস/মিটার/বক্স/রোল, সিরিয়াল ট্র্যাকিং, ডিভাইসের ধরন ONU/রাউটার, শেষ কেনা দাম, গড় খরচ, বিক্রির দাম, সর্বনিম্ন স্টক); গুদাম (ব্রাঞ্চভিত্তিক)
  - **স্টক (`StockService`):** সব ঢোকা-বের হওয়া এক জায়গা দিয়ে (lock, গড় খরচ, সিরিয়ালের অবস্থা, মুভমেন্ট, কম স্টকের অ্যালার্ট); শুরুর স্টক, গুদাম বদল, টেকনিশিয়ানকে দেওয়া ও ফেরত, নষ্ট, স্টক মেলানো
  - **পারচেজ ও সাপ্লায়ার:** অর্ডার → মাল গ্রহণ (পুরো বা কিছু, সিরিয়ালসহ) → সাপ্লায়ার লেজারে পাওনা → পেমেন্ট; বাকি মাল না এলে অর্ডার বন্ধ
  - **মাল বিক্রি:** কাস্টমার বা বাইরের ক্রেতা; নগদ আর বাকি (কাস্টমারের আলাদা বিল); রসিদ; কারণসহ বাতিল (স্টক ও বিল ফেরত)
  - **কাস্টমারের ডিভাইস:** ফ্রি/ভাড়া/বিক্রি, জামানত, ফেরত (ভালো/নষ্ট), হারানো, পুরোনো ডিভাইস লিখে রাখা; ভাড়া প্রতি মাসের বিলে (`BillingService::rentItems`)
  - **রিপোর্ট:** স্টক, পারচেজ, বিক্রি ও লাভ, টেকনিশিয়ানের কাছে মাল; প্রিন্ট ও Excel
  - **Studio:** ইনভেন্টরির ৬টা পেজ; কাস্টমার প্রোফাইলে "ডিভাইস ও মাল" ট্যাব
  - **স্টাফ অ্যাপ:** "আমার মাল" ট্যাব; কাস্টমারের পাতায় "মাল খরচ লিখুন"
  - **অনুমতি:** `inventory.view`, `inventory.manage` (ম্যানেজার ও অ্যাকাউন্ট্যান্ট দুটোই, সাপোর্ট শুধু দেখা)
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Inventory/` মডিউল (Models ১৪টা · Services: StockService, PurchaseService, SaleService, DeviceService, WarehouseScope · Controllers: Catalog, Stock, Purchase, Sale, Device, InventoryReport, StaffInventory · `routes.php` ৪৫টা রাউট); migration `2026_12_24_000000_create_inventory_tables`; `tests/Feature/InventoryTest.php`
  - নতুন frontend: `studio/pages/inventory/` (Stock, StockDrawers, Products, Purchases, Sales, Devices, InventoryReports, CustomerInventory, InstallFields, shared, utils), `staff/pages/MyStock.jsx`, `staff/useMyStock.js`
  - বদল backend: `BillingService` (ভাড়া), `Permissions`, `AuditLog`, `AuditLogResource`, `routes/api.php`
  - বদল frontend: `StudioApp`, `menu.jsx`, `CustomerProfile`, `StaffApp`, `CustomerView`, `FormDrawer` (`size`), `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (১৪টা নতুন টেবিল), `RoleSeeder` চালানো; কোনো প্রোডাক্ট বা গুদাম বানানো হয়নি
- **টেস্ট:**
  - সব টেস্ট পাস: ১৪৫টা (৪০৯৪ assertion), নতুন `InventoryTest` ৬টা
  - lint, pint পরিষ্কার; i18n ১৭৭৫/১৭৭৫; build ঠিক
  - সাময়িক ডাটাবেসে ব্রাউজারে: কেনা ও গ্রহণ, টেকনিশিয়ানকে দেওয়া, প্রোফাইল থেকে বিক্রি (নগদ ১০০০ + বিলে ১৫০০), ভাড়ায় ONU বসানো (জামানত বিলে), ফেরত, সাপ্লায়ার পেমেন্ট ও লেজার; মোবাইলে টেকনিশিয়ানের "আমার মাল" ও মাল খরচ
  - ব্রাউজারে পাওয়া ও ঠিক করা: তালিকা আসার আগেই ফর্ম খুললে গুদামের ঘর খালি থাকত (`WarehouseField`)
- **পরবর্তী কাজ:** ধাপ ৭ (ফেজ ৯খ: অ্যাকাউন্টস) — ধাপ ৬ এর টাকার হিসাবসহ (বিক্রির নগদ, সাপ্লায়ার পেমেন্ট, জামানত ফেরত)
- **সমস্যা/নোট:**
  - মালিককে প্রোডাক্ট তালিকা, গুদাম ও শুরুর স্টক বসাতে হবে; সাপ্লায়ারের পুরোনো পাওনা সাপ্লায়ার যোগ করার সময় দিতে হবে
  - কাস্টমার ছেড়ে গেলে এক পাতায় শেষ হিসাব ধাপ ৭ এ

## 2026-12-23 — ধাপ ৫: অনলাইন পেমেন্ট ও পার্সোনাল bKash/Nagad ইনবক্স (ফেজ ৫খ) · দফা ২ সম্পন্ন
- **ফেজ:** ৫খ (দফা ২ এর দ্বিতীয় ও শেষ ধাপ)
- **কী করা হয়েছে:**
  - **গেটওয়ে (`Payment/Services/Gateways`):**
    - `PaymentGateway` interface → `BkashGateway` (Tokenized Checkout: grant token ক্যাশে, create, execute, query), `NagadGateway` (RSA দিয়ে এনক্রিপ্ট ও sign করা checkout, verify), `SslCommerzGateway` (session, validation API, IPN, risk_level), `TestGateway` (শুধু `.env` এ `PAYMENT_TEST_GATEWAY=true`)
    - সব গেটওয়ে শুরুতে বন্ধ, sandbox চালু; গোপন তথ্য (password, secret, private key) এনক্রিপ্টেড, সেটিংসে শুধু "সংরক্ষিত আছে" দেখায়; bKash এর "সংযোগ পরীক্ষা"
    - sandbox এ নেওয়া টাকার পেমেন্টে নোট থাকে "স্যান্ডবক্স — আসল টাকা নয়"
  - **পেমেন্টের পথ (`OnlinePaymentService`):**
    - শুরু → `payment_gateway_transactions` (initiated, নিজের ref যেমন OP261223WNQAPR) → গেটওয়ের পেজে → ফেরা (callback) বা IPN → গেটওয়েতে যাচাই → সফল হলে `BillingService::pay` (বিল শোধ, মেয়াদ বাড়ে, রসিদ SMS) → ফলাফলের পেজ
    - নিরাপত্তা: ফেরার ঠিকানা শুধু নিজের host বা sanctum stateful domain; অঙ্ক না মিললে, TrxID না দিলে বা TrxID আগেই জমা থাকলে ব্যর্থ + সতর্কতা অ্যালার্ট; SSLCommerz risk_level 1 হলে ব্যর্থ (হাতে দেখার জন্য)
    - `payments:verify` (প্রতি ৫ মিনিট): callback না এলেও গেটওয়েতে জিজ্ঞেস করে; ২৪ ঘণ্টা পরে মেয়াদ শেষ
    - সীমা ৳১০–৳৫০,০০০ (সেটিংস থেকে বদলানো যায়); কাস্টমারের কাছ থেকে বাড়তি চার্জ নেই
  - **কাস্টমার পোর্টাল:** হোমের বোতাম এখন চালু ("বিল পরিশোধ করুন", বকেয়া না থাকলে "অগ্রিম পরিশোধ করুন"); `/account/pay` (বকেয়া, টাকার পরিমাণ (ডিফল্ট বকেয়া, না থাকলে মাসিক ফি), গেটওয়ে বাছাই) → `/account/pay/result`
  - **ওয়েবসাইট Quick Pay (`/pay`):** কাস্টমার আইডি দিলে নাম ঢেকে (ক***ম) ও বকেয়া দেখায় → টাকা ও গেটওয়ে → `/pay/result`; হেডারে ও হিরোতে "অনলাইনে বিল দিন"; পোর্টালের লগিন পেজে লিংক
  - **ফলাফলের পেজ (`PayResult`):** ৩ মিনিট পর্যন্ত ৪ সেকেন্ড পরপর অবস্থা দেখে; সফল (রসিদ নং, এখনকার বকেয়া), যাচাই চলছে, ব্যর্থ/বাতিল/মেয়াদ শেষ ("আবার চেষ্টা করুন")
  - **পার্সোনাল bKash/Nagad ইনবক্স (`MfsInbox`):**
    - Android ফোনের SMS forwarder অ্যাপ → `POST /api/v1/mfs/inbox` (হেডার `X-Device-Token`); ফোন যোগ করলে টোকেন একবারই দেখায় (ডাটাবেসে sha256)
    - bKash, Nagad, Rocket, Upay এর "টাকা এসেছে"/Cash In SMS থেকে TrxID, অঙ্ক, নম্বর, Ref বের করে; Ref এ কাস্টমার আইডি বা প্রেরকের মোবাইল দিয়ে কাস্টমার মেলায়
    - অফিসিয়াল প্রেরক (bKash, NAGAD, 16216, upay) ছাড়া অন্য নম্বর থেকে এলে "সন্দেহজনক"; একই wallet + TrxID দুবার আসে না
    - অনুমোদন (কাস্টমার বদলানো যায়, তখন "হাতে বাছা") → পেমেন্ট (তারিখ = SMS আসার সময়); বাতিল কারণসহ; চাইলে Ref মিললে ও অফিসিয়াল প্রেরক হলে নিজে জমা (শুরুতে বন্ধ)
  - **Studio:**
    - বিলিং → অনলাইন ট্রানজেকশন: আজ, এই মাস, অপেক্ষায়, আজ ব্যর্থ; স্যান্ডবক্স/গেটওয়ে নেই এর সতর্কতা; ফিল্টার (সার্চ, অবস্থা, গেটওয়ে, কোথা থেকে, তারিখ); অপেক্ষায় থাকলে "যাচাই করুন"
    - বিলিং → পার্সোনাল bKash/Nagad: সারাংশ ও ফোনের অবস্থা, অপেক্ষায়/সব SMS, অনুমোদন ও বাতিলের ড্রয়ার, SMS টেস্টার; মেনুতে অপেক্ষার সংখ্যা
    - সেটিংস → পেমেন্ট গেটওয়ে: সাধারণ (সীমা, ইনবক্সে নিজে অনুমোদন), তিন গেটওয়ের কার্ড, ফোনের তালিকা (যোগ, নতুন টোকেন, চালু/বন্ধ, মোছা) ও সেটআপের ধাপ, গেটওয়ের প্যানেলে বসানোর ঠিকানা
    - পেমেন্টের তালিকায় "অনলাইন" ট্যাগ ও সংগ্রাহকের জায়গায় "অনলাইনে নিজে"; পদ্ধতির ফিল্টারে SSLCommerz, Rocket, Upay
  - **রিপোর্ট ও সারাংশ:** কালেকশন রিপোর্ট ও Telegram সারাংশে নতুন পদ্ধতির নাম
  - **Rate limit:** `public` এখন মিনিটে ৬০ (একই NAT এর পেছনে অনেক কাস্টমার), ফলাফলের অবস্থা `pay-status` মিনিটে ২৪০, ফোন `device` মিনিটে ১২০
- **পরিবর্তিত ফাইল:**
  - নতুন backend: `Payment/` মডিউল (Models: GatewayTransaction, MfsDevice, MfsMessage · Services: Gateways/*, GatewaySettings, OnlinePaymentService, MfsInbox · Controllers: PayController, OnlineTransactionController, GatewaySettingsController, MfsController, MfsReceiveController · Console/VerifyOnlinePayments · `routes.php`); migration `2026_12_23_235000_create_online_payment_tables`; `tests/Feature/OnlinePaymentTest.php`
  - নতুন frontend: `components/payment/` (PayForm, PayResult, payApi), `portal/PortalPay.jsx`, `website/QuickPay.jsx`, `studio/pages/billing/OnlinePayments.jsx`, `studio/pages/billing/MfsInbox.jsx`, `studio/pages/settings/Gateways.jsx`
  - বদল backend: `PaymentResource` (`online`), `PortalController` (`online_payment`), `AuditLogger` (token_hash ঢাকা), `ReportService`, `DailySummary`, `AppServiceProvider` (limiter), `config/services.php`, `bootstrap/app.php`, `routes/api.php`, `routes/console.php`
  - বদল frontend: `PortalApp`, `PortalHome`, `PortalLogin`, `WebsiteApp`, `index.css`, `StudioApp`, `StudioLayout` (ইনবক্সের সংখ্যা), `menu.jsx`, `Payments`, `PaymentTable`, `customers/constants.js`, `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:** migration আসল ডাটাবেসে চালানো (৩টা নতুন টেবিল); সেটিংস গ্রুপ `payment` প্রথম সেভে তৈরি হয়; আসল সার্ভারে কোনো গেটওয়ে চালু নেই, টেস্ট গেটওয়েও বন্ধ
- **টেস্ট:**
  - `php artisan test`: ১৩৯ passed (৩৮৯৬ assertion)
  - নতুন `OnlinePaymentTest`: ১৮টা টেস্ট, ৪০২ assertion — পোর্টাল ও Quick Pay (টেস্ট গেটওয়ে), ভুল/বাতিল, ফেরার ঠিকানা ও নাম ঢাকা, bKash (Http::fake), SSLCommerz (validation, IPN, risk), Nagad (আসল RSA key দিয়ে এনক্রিপ্ট/ডিক্রিপ্ট), যাচাই ও মেয়াদ শেষ, ৮ ধরনের SMS পড়া, ইনবক্সে ফোন, মেলানো, অনুমোদন ও বাতিল, ব্রাঞ্চ ও অনুমতি, সেটিংসের গোপন তথ্য
  - আসল গেটওয়ের sandbox এ কোনো রিকোয়েস্ট পাঠানো হয়নি (merchant তথ্য নেই); শুধু Http::fake দিয়ে
  - lint পরিষ্কার, pint পরিষ্কার, i18n ১৪৭৪/১৪৭৪, build ঠিক
  - সাময়িক ডাটাবেস ও টেস্ট গেটওয়ে দিয়ে ব্রাউজারে দেখা (মোবাইল ও ডেস্কটপ): ওয়েবসাইট (হেডার, হিরো, Quick Pay → সফল), পোর্টাল (অগ্রিম বোতাম, পেমেন্ট পেজ, বাতিল → "আবার চেষ্টা করুন"), Studio (অনলাইন ট্রানজেকশন, ইনবক্সে অনুমোদন/হাতে বেছে অনুমোদন/কারণসহ বাতিল, SMS টেস্টার, মেনুর সংখ্যা, গেটওয়ে সেটিংস, ফোন যোগ ও টোকেন, অসম্পূর্ণ তথ্যে চালু করতে না দেওয়া)
  - ব্রাউজারে পাওয়া ও ঠিক করা: মোবাইলে হেডারের বোতাম কেটে যাওয়া, হিরোর বোতামের রং, ফলাফলের পেজের সাজানো ও দুটো নীল বোতাম, বাতিলের ড্রয়ারে দুই "বাতিল" বোতাম, ফোনের টেবিলের কেটে যাওয়া কলাম
  - সাময়িক ডাটাবেস, ফাইল ও সার্ভার মুছে ফেলা হয়েছে; আসল ডাটাবেস: ০ কাস্টমার, ১ ইউজার
- **পরবর্তী কাজ:** দফা ৩ — ধাপ ৬ (ফেজ ৯ক: ইনভেন্টরি ও প্রোডাক্ট বিক্রি), তারপর ধাপ ৭ (ফেজ ৯খ: অ্যাকাউন্টস)
- **সমস্যা/নোট:**
  - এখন ওয়েবসাইট HTTP তে public IP দিয়ে চলে, তাই ফোনের টোকেন ও পেমেন্টের তথ্য এনক্রিপ্ট না হয়ে যায়; আসল পেমেন্ট চালুর আগে ডোমেইন ও HTTPS দরকার (bKash/SSLCommerz লাইভে HTTPS চায়)
  - Hotspot ভাউচার ও রাউটারে reconnect ধাপ ৮ এর পর; অনলাইন পেমেন্টের জার্নাল ধাপ ৭ এ

## 2026-12-23 — ধাপ ৪: কাস্টমার পোর্টাল, SMS ও নোটিফিকেশন (ফেজ ৫ক)
- **ফেজ:** ৫ক (দফা ২ এর প্রথম ধাপ)
- **কী করা হয়েছে:**
  - **SMS প্রোভাইডার (সেটিংস → SMS):**
    - ড্রাইভার: টেস্ট মোড (ডিফল্ট; আসলে যায় না, লগে "টেস্ট"), BulkSMSBD, sms.net.bd, অথবা নিজের URL (`{api_key}` `{sender}` `{to}` `{message}` বসানো, GET/POST, উত্তরে কোন লেখা থাকলে সফল)
    - API key এনক্রিপ্টেড; ব্যালেন্স দেখা; যেকোনো নম্বরে টেস্ট SMS
    - নম্বর সবসময় 8801XXXXXXXXX করে নেওয়া হয়; বাংলা থাকলে ৭০ অক্ষরে এক ভাগ, শুধু ইংরেজি হলে ১৬০
    - সব SMS আলাদা `notifications` কিউতে যায়, যাতে লম্বা ব্যাকআপ চললেও SMS আটকে না থাকে; OTP সাথে সাথে যায়
  - **টেমপ্লেট:**
    - ৮টা অটো টেমপ্লেট: নতুন বিল, পেমেন্ট, মেয়াদ শেষের রিমাইন্ডার, লাইন বন্ধ, আবার চালু, অভিযোগ গ্রহণ, অভিযোগের সমাধান, OTP
    - প্রতিটা চালু/বন্ধ ও লেখা বদলানো যায়; OTP বন্ধ করা যায় না
    - নিজের টেমপ্লেট বানিয়ে বাল্কে ব্যবহার
    - চলক: {name} {code} {due} {expiry} {package} {amount} {invoice} {receipt} {due_date} {days} {ticket} {otp} {company} {hotline}
  - **অটো SMS (`CustomerNotifier`):**
    - অটো মাসিক বিল (অগ্রিম থেকে শোধ হয়ে গেলে যায় না), পেমেন্ট (মেয়াদ বাড়ার পরে), বকেয়ায় লাইন বন্ধ, আবার চালু
    - মেয়াদ শেষের ৩ দিন আগে রিমাইন্ডার (`sms:reminders`, রোজ ১০টায়; একই মেয়াদে একবার)
    - অভিযোগ গ্রহণ ও সমাধান (টেমপ্লেট শুরুতে বন্ধ)
    - ছেড়ে যাওয়া কাস্টমার বা মোবাইল না থাকলে যায় না; Excel ইমপোর্টের সময় বন্ধ থাকে
  - **SMS পাঠান (`/studio/sms/send`):**
    - কাস্টমার তালিকার ফিল্টার দিয়ে (ব্রাঞ্চ, জোন, এলাকা, প্যাকেজ, স্ট্যাটাস, রিসেলার, বকেয়া আছে), অথবা নম্বর লিখে (সর্বোচ্চ ১০০টা)
    - একবারে সর্বোচ্চ ২০,০০০ জন; ছেড়ে যাওয়ারা শুধু তাদের বাছলে
    - লেখার ঘরে চলকের বোতাম, অক্ষর ও ভাগ গোনা; পাঠানোর আগে কতজন ও একজনের নমুনা; নিশ্চিত করলে কিউতে যায়
    - কাস্টমার প্রোফাইল থেকে একজনকে SMS
  - **SMS লগ (`/studio/sms/logs`):**
    - আজ ও এই মাসের সংখ্যা; প্রতিটা SMS এর অবস্থা (অপেক্ষায়, গেছে, যায়নি, টেস্ট) ও কারণ
    - বাল্কের তালিকা: অগ্রগতি, বাতিল, বিস্তারিত
    - OTP এর কোড লগে ঢাকা থাকে (******)
    - ব্রাঞ্চ/এলাকায় সীমিত ইউজার শুধু নিজের কাস্টমারের আর নিজের পাঠানো SMS দেখেন
    - কাস্টমার প্রোফাইলে "SMS" ট্যাব
  - **মোবাইল OTP:**
    - পোর্টালে "মোবাইলে কোড দিয়ে লগিন" (প্রোভাইডার চালু থাকলে দেখায়); আইডি বা মোবাইল দিলে কোড যায়, নম্বর ঢেকে দেখায় (01******002)
    - কাস্টমার প্রোফাইলে মোবাইলের পাশে "যাচাই করুন": কাস্টমারের ফোনে কোড যায়, অফিস বসালে "যাচাই করা" ট্যাগ; মোবাইল বদলালে আবার যাচাই লাগে
    - নিয়ম: ৬ অঙ্ক, ৫ মিনিট, ৫ বার ভুল হলে বাতিল, একই নম্বরে মিনিটে ১টা আর দিনে ১০টা; ডাটাবেসে শুধু hash
  - **কাস্টমার পোর্টাল (`/account`):**
    - হোম: স্ক্রল নোটিশ, বকেয়া, "বিল দিন" বাটন (ধাপ ৫ পর্যন্ত বন্ধ, পাশে অফিসে দেওয়ার কথা), প্রতিটা কানেকশনের প্যাকেজ, মেয়াদ ও কত দিন বাকি, দ্রুত বোতাম, নোটিশ, মুভি/FTP সার্ভার, হটলাইন
    - বিল: ইনভয়েস, পেমেন্ট ও লেজার; ইনভয়েস ও রসিদ খুলে প্রিন্ট
    - অভিযোগ: চলমান/সব; নতুন অভিযোগ (ধরন, কানেকশন, বিবরণ, ছবি); উত্তর; সমাধান হলে আবার খোলা বা ১–৫ রেটিং
    - প্রোফাইল: তথ্য ("যাচাই করা" ট্যাগ), প্যাকেজ বদলের অনুরোধ, পাসওয়ার্ড
    - প্যাকেজ বদলের অনুরোধ "প্যাকেজ পরিবর্তন" ধরনের টিকেট হয়ে অফিসে যায়; একটা কানেকশনে একসাথে একটাই
  - **পোর্টাল নোটিশ ও সার্ভার (`/studio/portal`):**
    - নোটিশ বা স্ক্রল নোটিশ; কোথায় দেখাবে (পোর্টাল, রিসেলার প্যানেল, দুটোই); কারা দেখবে (সবাই, ব্রাঞ্চ, জোন বা এলাকা); কবে থেকে কবে
    - মুভি/FTP/লাইভ টিভি সার্ভারের লিংক — শুধু হেড অফিসের ইউজার বদলাতে পারেন
    - রিসেলার ড্যাশবোর্ডেও নোটিশ ও স্ক্রল নোটিশ
  - **নোটিফিকেশন (বেল):**
    - Studio, স্টাফ অ্যাপ ও রিসেলার প্যানেলের হেডারে; না পড়া সংখ্যা, প্রতি মিনিটে নতুন দেখে
    - কী আসে: টিকেট আপনাকে দেওয়া হলো, কাস্টমার/রিসেলারের উত্তর, অফিসের উত্তর (রিসেলারকে), অনুমোদন চাওয়া ও সিদ্ধান্ত, বাল্ক SMS শেষ
    - চাপলে সংশ্লিষ্ট পাতায় যায়; "সব পড়া হয়েছে"
    - আগের সার্ভার অ্যালার্টের বেল এখন আলাদা আইকনে (⚠)
  - **Telegram দৈনিক সারাংশ (সেটিংস → সার্ভার ও অ্যালার্ট):** আজকের কালেকশন (মাধ্যম ধরে), এই মাস, নতুন ও ছেড়ে যাওয়া কাস্টমার, বকেয়া ও বন্ধ, খোলা ও আজ সমাধান হওয়া টিকেট, আজকের SMS; চালু/বন্ধ, সময় (ডিফল্ট রাত ৯টা), "এখনই পাঠান"
  - **নতুন অনুমতি:** `sms.view` (ম্যানেজার, সাপোর্ট), `sms.send` ও `portal.manage` (ম্যানেজার); এডমিনের সব আছে
- **পরিবর্তিত ফাইল:**
  - নতুন backend:
    - `Notification/Services/`: SmsService, SmsSettings, Sms/ (SmsGateway, HttpGateway, LogGateway, BulkSmsBdGateway, SmsNetBdGateway, CustomGateway, SmsResult), CustomerNotifier, Notify, OtpService, DailySummary
    - `Notification/Models/`: SmsTemplate, SmsBatch, NotificationLog, OtpCode · `Notification/Jobs/`: SendSms, SendSmsBatch · `Notification/Notifications/PanelNotice`
    - `Notification/Http/Controllers/`: SmsController, SmsSettingsController, MobileVerifyController, NotificationController · `Notification/Console/`: SendReminders, SendDailySummary
    - `Portal/`: Models (PortalNotice, MediaServer), Controllers (PortalController, PortalTicketController, NoticeController), `routes.php`
    - migration `2026_12_23_230000_create_sms_portal_and_notification_tables`, `2026_12_23_230100_fix_otp_codes_expires_at`; `tests/Feature/SmsPortalTest.php`
  - নতুন frontend:
    - `portal/`: PortalBills, PortalSupport, PortalTicket, PortalProfile, PagedList
    - `studio/pages/sms/`: SmsSend, SmsLogs, SmsComposer, PortalNotices · `studio/pages/settings/Sms.jsx` · `studio/pages/customers/CustomerSms.jsx`
    - `components/NotificationBell.jsx`, `components/NoticeBoard.jsx`, `utils/sms.js`
  - বদল backend: `BillingService`, `CustomerImporter`, `TicketService`, `ApprovalService`, `Permissions`, `CustomerAuthController`, `CustomerController`, `Customer`, `CustomerResource`, `CustomerSelfResource`, Customer ও Notification `routes.php`, `TelegramController`, `bootstrap/app.php`, `routes/api.php`, `routes/console.php`, `tests/Feature/TicketTest.php`
  - বদল frontend: `AuthContext`, `LoginPage`, `ChangePasswordForm`, `MobileShell`, `DataTable`, `index.css`, `PortalApp`, `PortalHome`, `PortalLogin`, `InvoiceModal`, `AlertBell`, `StudioLayout`, `ResellerApp`, `StaffApp`, রিসেলার `Tickets` ও `Dashboard`, `menu.jsx`, `StudioApp.jsx`, `CustomerProfile`, `TelegramCard`, `i18n/bn.js`, `i18n/en.js`
- **ডাটাবেস:**
  - migration আসল ডাটাবেসে চালানো: ৭টা নতুন টেবিল, ২টা নতুন কলাম, ৮টা টেমপ্লেট, "প্যাকেজ পরিবর্তন" টিকেটের ধরন
  - `RoleSeeder` চালানো: নতুন তিনটা অনুমতি
  - আসল ডাটাবেস এখনো টেস্ট মোডে (SMS যায় না)
- **টেস্ট:**
  - `php artisan test`: ১২১ passed (৩৪৯৪ assertion)
  - নতুন `SmsPortalTest`: ৭টা টেস্ট, ২১৩ assertion। যাচাই করে: সেটিংস, তিন প্রোভাইডার ও টেমপ্লেট; বিল/পেমেন্ট/লাইন বন্ধ/টিকেট/রিমাইন্ডারের অটো SMS; বাল্ক ও লগ; OTP লগিন ও মোবাইল যাচাই; পোর্টালের হোম, বিল, অভিযোগ ও প্যাকেজের অনুরোধ; বেল ও রিসেলারের নোটিশ; Telegram সারাংশ
  - lint পরিষ্কার, pint পরিষ্কার, i18n ১৩০৯/১৩০৯, build ঠিক
  - সাময়িক ডাটাবেস ও একটা নকল SMS প্রোভাইডার দিয়ে ব্রাউজারে দেখা হয়েছে:
    - পোর্টাল: কোড দিয়ে লগিন (ভুল কোডের পর ঠিক কোড), হোম, বিল, রসিদ, লেজার, নতুন অভিযোগ ও উত্তর, পাসওয়ার্ড বসানো, প্যাকেজের অনুরোধ
    - Studio: বেল, বাল্ক SMS (৩ জনকে, প্রত্যেকের নাম বসানো লেখা নকল প্রোভাইডারে পৌঁছেছে), SMS লগ ও বাল্কের অগ্রগতি, SMS সেটিংস, পোর্টাল নোটিশ, প্রোফাইলের SMS ট্যাব ও মোবাইল যাচাই, Telegram সারাংশের ঘর
    - স্টাফ অ্যাপ ও রিসেলার প্যানেল: বেল, টিকেটে যাওয়া, রিসেলারের নোটিশ
    - পরে সাময়িক ডাটাবেস, ফাইল ও সার্ভার বন্ধ/মুছে ফেলা হয়েছে
  - ব্রাউজারে পাওয়া ও ঠিক করা:
    - **একবার ভুল কোড দিলে ঠিক কোডও আর চলত না।** MariaDB `otp_codes.expires_at` এ নিজে থেকে "ON UPDATE CURRENT_TIMESTAMP" বসিয়েছিল, তাই ভুলের গণনা বাড়ালেই মেয়াদ বদলে যেত। নতুন migration (`230100`) কলামটা `datetime` করেছে; আসল ডাটাবেসে আর কোনো কলামে এমন নেই
    - পোর্টালে প্যাকেজের অনুরোধ পাঠানোর পর তালিকা নতুন হচ্ছিল না, আবার চাপলে "আগেই আছে" আসত
    - স্টাফ অ্যাপের ছোট স্ক্রিনে বেলের তালিকা বাঁ দিকে কেটে যাচ্ছিল
    - নোটিশের তারিখ শিরোনামের সাথে লেগে যাচ্ছিল; বাল্ক SMS পেজের বোতাম মাঝখানে চলে যাচ্ছিল
- **পরবর্তী কাজ:** ধাপ ৫ (ফেজ ৫খ: অনলাইন পেমেন্ট ও পার্সোনাল bKash/Nagad), তারপর দফা ২ এর রিপোর্ট
- **সমস্যা/নোট:**
  - কাজের সময় নেওয়া সিদ্ধান্ত `chat_history.md` §২৪ এ
  - আসল SMS এর জন্য মালিকের প্রোভাইডার অ্যাকাউন্ট লাগবে; তার আগ পর্যন্ত সব SMS "টেস্ট" হিসেবে লগে থাকে, আর পোর্টালে কোড দিয়ে লগিনের বোতাম দেখায় না
  - আসল `storage/app/private/kyc/7001` এ ২০ ডিসেম্বরের KYC টেস্টের একটা ফাইল রয়ে গিয়েছিল; আসল ডাটাবেসে কোনো কাস্টমার বা ডকুমেন্ট নেই যাচাই করে মুছে ফেলা হয়েছে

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
