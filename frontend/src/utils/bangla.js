import i18n from '@/i18n'

/**
 * বাংলা পর্দায় ইংরেজি অক্ষর না দেখানোর সাহায্য (UI.md §২)।
 * সংখ্যা (0-9) এখানে বদলানো লাগে না: `lang="bn"` থাকলে "SISP Bangla Digits" ফন্ট নিজেই ০-৯ দেখায় (index.css)।
 * কমান্ড, লিংক, ইমেইলের মতো যেগুলো হুবহু পড়তে হয় সেগুলোয় <code> বা className="latin"।
 */
export const isBangla = () => i18n.language === 'bn'

const MOBILE = '01XXXXXXXXX'

const TERMS = {
  Kbps: 'কেবিপিএস',
  Mbps: 'এমবিপিএস',
  Gbps: 'জিবিপিএস',
  bps: 'বিপিএস',
  B: 'বাইট',
  KB: 'কেবি',
  MB: 'এমবি',
  GB: 'জিবি',
  TB: 'টিবি',
  dBm: 'ডিবিএম',
  dB: 'ডিবি',
  km: 'কিমি',
  m: 'মি',
  ms: 'মি.সে.',
  IP: 'আইপি',
  IPv4: 'আইপিভি৪',
  MAC: 'ম্যাক',
  ONU: 'ওএনইউ',
  OLT: 'ওএলটি',
  PON: 'পন',
  NAT: 'ন্যাট',
  VAT: 'ভ্যাট',
  BIN: 'বিআইএন',
  NID: 'এনআইডি',
  SMS: 'এসএমএস',
  API: 'এপিআই',
  URL: 'ইউআরএল',
  OTP: 'ওটিপি',
  GPS: 'জিপিএস',
  CPU: 'সিপিইউ',
  RAM: 'র‍্যাম',
  SSL: 'এসএসএল',
  TLS: 'টিএলএস',
  SNMP: 'এসএনএমপি',
  OID: 'ওআইডি',
  MD5: 'এমডি৫',
  SHA: 'এসএইচএ',
  AES: 'এইএস',
  DES: 'ডিইএস',
  ICMP: 'আইসিএমপি',
  TCP: 'টিসিপি',
  UDP: 'ইউডিপি',
  VLAN: 'ভিল্যান',
  ARP: 'এআরপি',
  LOS: 'এলওএস',
  POP: 'পপ',
  PPPoE: 'পিপিপিওই',
  Hotspot: 'হটস্পট',
  DHCP: 'ডিএইচসিপি',
  Static: 'স্ট্যাটিক',
  Public: 'পাবলিক',
  Private: 'প্রাইভেট',
  RADIUS: 'রেডিয়াস',
  Syslog: 'সিসলগ',
  MySQL: 'মাইএসকিউএল',
  ClickHouse: 'ক্লিকহাউস',
  TrxID: 'ট্রানজেকশন আইডি',
  Ref: 'রেফারেন্স',
  Excel: 'এক্সেল',
  PDF: 'পিডিএফ',
  WhatsApp: 'হোয়াটসঅ্যাপ',
  Facebook: 'ফেসবুক',
  Telegram: 'টেলিগ্রাম',
  Google: 'গুগল',
  Drive: 'ড্রাইভ',
  bKash: 'বিকাশ',
  NAGAD: 'নগদ',
  Nagad: 'নগদ',
  Rocket: 'রকেট',
  Upay: 'উপায়',
  Gateway: 'গেটওয়ে',
  Username: 'ইউজারনেম',
  Password: 'পাসওয়ার্ড',
  Bot: 'বট',
  Chat: 'চ্যাট',
  ID: 'আইডি',
  token: 'টোকেন',
  App: 'অ্যাপ',
  key: 'চাবি',
  secret: 'সিক্রেট',
  Merchant: 'মার্চেন্ট',
  Store: 'স্টোর',
  Encryption: 'এনক্রিপশন',
  Latitude: 'অক্ষাংশ',
  Longitude: 'দ্রাঘিমাংশ',
  Zoom: 'জুম',
  Website: 'ওয়েবসাইট',
  SEO: 'এসইও',
  MikroTik: 'মাইক্রোটিক',
  Winbox: 'উইনবক্স',
  RouterOS: 'রাউটারওএস',
  Smart: 'স্মার্ট',
  ISP: 'আইএসপি',
  FA: 'এফএ',
  '2FA': 'টুএফএ',
  core: 'কোর',
  cable: 'ক্যাবল',
  Drop: 'ড্রপ',
  Home: 'হোম',
  max: 'সর্বোচ্চ',
  Core: 'মূল',
  OpenStreetMap: 'ওপেনস্ট্রিটম্যাপ',
  contributors: 'এর অবদানকারীরা',
  IPN: 'আইপিএন',
  SSLCommerz: 'এসএসএলকমার্জ',
  BDIX: 'বিডিআইএক্স',
  Token: 'টোকেন',
  Callback: 'কলব্যাক',
  Router: 'রাউটার',
  Switch: 'সুইচ',
  STARTTLS: 'স্টার্টটিএলএস',
}

/**
 * কোডে সরাসরি লেখা একক ও নাম বাংলা অক্ষরে: term('Mbps') → "এমবিপিএস", term('Public IP') → "পাবলিক আইপি"।
 * বাক্যের জন্য না, সেগুলো i18n এ। কম্পোনেন্টের ভেতরে ডাকতে হবে, না হলে ভাষা বদলালে পুরোনোটা থেকে যায়।
 */
export function term(text) {
  if (!isBangla()) return text
  if (text === MOBILE) return '01712345678'
  return text.replace(/[A-Za-z0-9]+/g, (w) => TERMS[w] ?? w)
}

/** দিনের কোন সময়; backend এর BanglaScript::period এর সাথে একই ভাগ */
export function period(hour) {
  if (hour < 4) return 'রাত'
  if (hour < 6) return 'ভোর'
  if (hour < 12) return 'সকাল'
  if (hour < 15) return 'দুপুর'
  if (hour < 18) return 'বিকাল'
  return hour < 20 ? 'সন্ধ্যা' : 'রাত'
}

/** তারিখ-সময় বাছার ঘর: বাংলায় AM/PM নেই, তাই ২৪ ঘণ্টার ঘড়ি */
export const pickerTime = () => (isBangla() ? 'DD-MM-YYYY HH:mm' : 'DD-MM-YYYY hh:mm A')
