# গোপনীয়তা নীতি — Smart ISP 365 (কাস্টমার অ্যাপ)

সর্বশেষ হালনাগাদ: ২ জানুয়ারি ২০২৭

এই অ্যাপটি Smart ISP 365 এর গ্রাহকদের জন্য। নিচে পরিষ্কারভাবে বলা হলো অ্যাপ কী তথ্য নেয়, কেন নেয় আর কার সাথে ভাগ করে।

## কী তথ্য নেওয়া হয়
- **লগিনের তথ্য:** গ্রাহক আইডি বা মোবাইল নম্বর ও পাসওয়ার্ড (অথবা SMS এ পাঠানো কোড)। পাসওয়ার্ড অ্যাপে জমা থাকে না — শুধু লগিনের সময় সার্ভারে পাঠানো হয়।
- **লগিন টোকেন:** লগিনের পর একটা টোকেন ফোনের নিরাপদ জায়গায় (Android Keystore) রাখা হয়, যাতে বারবার লগিন করতে না হয়। লগআউট করলে মুছে যায়।
- **অ্যাকাউন্টের তথ্য:** নাম, ঠিকানা, প্যাকেজ, মেয়াদ, বিল, পেমেন্ট, ডাটা ব্যবহার ও সাপোর্ট টিকিট — এগুলো অ্যাপ শুধু **দেখায়**, সার্ভার থেকে পড়ে। অ্যাপ নিজে কোনো কপি রাখে না।
- **নোটিফিকেশন টোকেন:** আপনি নোটিফিকেশন চালু করলে একটা ডিভাইস টোকেন সার্ভারে জমা হয়, যাতে বিল, মেয়াদ বা সাপোর্টের খবর পাঠানো যায়। বন্ধ করলে বা লগআউট করলে টোকেনটি মুছে ফেলা হয়।

## কী নেওয়া হয় না
অ্যাপ আপনার **লোকেশন, কনট্যাক্ট, ছবি, ফাইল, মাইক্রোফোন বা ক্যামেরা** ব্যবহার করে না। কোনো বিজ্ঞাপন বা ট্র্যাকিং SDK নেই।

## কীভাবে ব্যবহার করা হয়
তথ্য শুধু আপনার ইন্টারনেট সংযোগের সেবা দিতে ব্যবহৃত হয় — বিল দেখানো, পেমেন্ট নেওয়া, সাপোর্ট টিকিট চালানো ও জরুরি খবর জানানো।

## কার সাথে ভাগ করা হয়
কারও সাথে বিক্রি বা বিজ্ঞাপনের জন্য ভাগ করা হয় না। শুধু প্রয়োজন অনুযায়ী:
- **পেমেন্ট গেটওয়ে** (যেমন bKash) — অনলাইনে বিল দিলে লেনদেনের তথ্য।
- **নোটিফিকেশন সেবা** (Expo/Google FCM) — নোটিফিকেশন পৌঁছে দিতে।
- **আইনি বাধ্যবাধকতা** — BTRC বা আদালতের নির্দেশে যতটুকু দিতে হয়।

## নিরাপত্তা ও সংরক্ষণ
সব যোগাযোগ HTTPS দিয়ে এনক্রিপ্টেড। গ্রাহকের NID ও ক্রেডেনশিয়াল সার্ভারে এনক্রিপ্ট করে রাখা হয়। সংযোগ বন্ধ করার পর আইন অনুযায়ী প্রয়োজনীয় সময় পর্যন্ত হিসাব ও লগ রাখা হয়।

## আপনার অধিকার
- অ্যাপ থেকে লগআউট করলে ফোনের টোকেন ও নোটিফিকেশন নিবন্ধন মুছে যায়।
- অ্যাকাউন্ট বা তথ্য মুছে ফেলতে চাইলে অফিসে যোগাযোগ করুন — আইনে যতটুকু রাখা বাধ্যতামূলক নয়, তা মুছে দেওয়া হবে।

## যোগাযোগ
Smart ISP 365 · ওয়েবসাইট: https://smartispapp.com · হটলাইন ও ঠিকানা অ্যাপের "প্রোফাইল" অংশে দেওয়া আছে।

---

**ইংরেজি সংস্করণ / English:** This app is for Smart ISP 365 subscribers. It collects only the customer ID or mobile number and password used to sign in, a login token kept in the phone's secure storage, and — if you turn notifications on — a device push token. It reads your account, billing, usage and support data live from our server and keeps no copy. It does not access location, contacts, photos, files, microphone or camera, and contains no advertising or tracking SDKs. Data is shared only with the payment gateway when you pay online, with the push notification service to deliver alerts, and with authorities where the law requires. All traffic uses HTTPS. Logging out removes the token and the notification registration. To have your data deleted, contact our office.
