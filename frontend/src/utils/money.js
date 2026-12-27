import { term } from './bangla'

// ৳ 1,23,456 বা ৳ 1,234.50 (লাখ-কোটি ভাগ)
export function money(value) {
  const n = Number(value || 0)
  return `৳ ${n.toLocaleString('en-IN', { minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2 })}`
}

// সংখ্যা (জন, টি): 1,23,456
export const num = (value) => Number(value || 0).toLocaleString('en-IN')

export const speed = (kbps) => (kbps >= 1000 ? `${+(kbps / 1000).toFixed(2)} ${term('Mbps')}` : `${kbps} ${term('Kbps')}`)
