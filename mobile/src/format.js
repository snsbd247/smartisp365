// সংখ্যা, টাকা, তারিখ ও গতি পড়ার মতো করে দেখানো (বাংলা হলে বাংলা অঙ্কে)
import { getLanguage } from './i18n';

const BENGALI = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

/** বাংলা ভাষায় অঙ্কগুলো বাংলা করে দেয় */
export function digits(text) {
  const value = String(text ?? '');
  return getLanguage() === 'bn' ? value.replace(/\d/g, (one) => BENGALI[Number(one)]) : value;
}

/** ৳ সহ টাকা, দুই ঘর দশমিক শুধু দরকার হলে */
export function money(amount) {
  const number = Number(amount ?? 0);
  const text = Number.isInteger(number) ? String(number) : number.toFixed(2);
  return '৳' + digits(text.replace(/\B(?=(\d{3})+(?!\d))/g, ','));
}

/** ISO তারিখ → 09-01-2027 */
export function date(iso) {
  if (!iso) return '';
  const at = new Date(iso);
  const pad = (one) => String(one).padStart(2, '0');
  return digits(`${pad(at.getDate())}-${pad(at.getMonth() + 1)}-${at.getFullYear()}`);
}

/** ISO তারিখ+সময় → 09-01-2027, 02:15 PM */
export function dateTime(iso) {
  if (!iso) return '';
  const at = new Date(iso);
  const hour = at.getHours() % 12 || 12;
  const minute = String(at.getMinutes()).padStart(2, '0');
  return `${date(iso)}, ${digits(`${hour}:${minute}`)} ${at.getHours() < 12 ? 'AM' : 'PM'}`;
}

/** bps → "৮.৪" (Mbps এর সংখ্যাটুকু) */
export function mbps(bps) {
  const value = Number(bps ?? 0) / 1000000;
  return digits(value >= 100 ? value.toFixed(0) : value.toFixed(value >= 10 ? 1 : 2));
}

/** kbps (প্যাকেজের স্পিড) → "২০" */
export function kbpsToMbps(kbps) {
  return mbps(Number(kbps ?? 0) * 1000);
}

/** বাইট → "১.২ GB" */
export function bytes(amount) {
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  let value = Number(amount ?? 0);
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  return `${digits(value.toFixed(value >= 10 || unit === 0 ? 0 : 1))} ${units[unit]}`;
}

/** আজ থেকে কত দিন বাকি (ঋণাত্মক = পার হয়ে গেছে) */
export function daysLeft(iso) {
  if (!iso) return null;
  const day = 24 * 60 * 60 * 1000;
  return Math.ceil((new Date(iso).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) / day);
}
