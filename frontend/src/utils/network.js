import { term } from './bangla'
import { formatBytes } from './formatBytes'

export const UP = '#1565C0'
export const DOWN = '#2E7D32'

// 9000000 → "9 Mbps"
export function bps(value) {
  const n = Number(value || 0)
  if (n >= 1e9) return `${+(n / 1e9).toFixed(2)} ${term('Gbps')}`
  if (n >= 1e6) return `${+(n / 1e6).toFixed(1)} ${term('Mbps')}`
  if (n >= 1e3) return `${Math.round(n / 1e3)} ${term('Kbps')}`
  return `${Math.round(n)} ${term('bps')}`
}

// 93784 → "1d 2h 3m" (ভাষা অনুযায়ী একক)
export function duration(seconds, t) {
  const d = Math.floor(seconds / 86400)
  const h = Math.floor((seconds % 86400) / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  return [d && `${d} ${t('net.unitDay')}`, h && `${h} ${t('net.unitHour')}`, !d && `${m} ${t('net.unitMinute')}`].filter(Boolean).join(' ')
}

export const traffic = (up, down) => `↓ ${formatBytes(down)} · ↑ ${formatBytes(up)}`
