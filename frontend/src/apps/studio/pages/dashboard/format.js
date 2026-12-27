const BN = '০১২৩৪৫৬৭৮৯'

// বাংলায় দেখালে ০-৯
export const digits = (text, lang) => (lang === 'bn' ? String(text).replace(/\d/g, (d) => BN[d]) : String(text))

const UNITS = [
  [1e7, 'crore'],
  [1e5, 'lakh'],
  [1e3, 'thousand'],
]

// 56,40,000 → "56.4 লাখ"; গ্রাফের ছোট জায়গার জন্য
export function short(value, t) {
  const [size, name] = UNITS.find(([u]) => value >= u) ?? [1]
  const n = +(value / size).toFixed(1)
  return name ? `${n}${t(`dashboard.unit.${name}`)}` : String(Math.round(value))
}

// গ্রাফের বাম পাশের দাগ: 0 থেকে সবচেয়ে বড় মানের একটু উপর পর্যন্ত, গোল সংখ্যায়
export function ticks(max, count = 5) {
  if (max <= 0) return [0, 1]
  const raw = max / count
  const power = 10 ** Math.floor(Math.log10(raw))
  const step = [1, 2, 2.5, 5, 10].find((s) => s * power >= raw) * power
  return Array.from({ length: Math.ceil(max / step) + 1 }, (_, i) => i * step)
}

export const percent = (part, total) => (total > 0 ? +((part / total) * 100).toFixed(1) : 0)
