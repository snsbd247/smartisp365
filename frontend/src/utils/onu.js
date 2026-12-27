import { term } from './bangla'

// ONU এর অবস্থা ও সিগন্যালের রঙ (UI.md §২)
export const ONU_COLORS = { online: 'success', offline: 'default', los: 'error', dying_gasp: 'warning', unknown: 'default' }
export const LEVEL_COLORS = { good: '#2E7D32', weak: '#B26A00', bad: '#C62828' }

export const dbm = (v) => (v === null || v === undefined ? '—' : `${Number(v).toFixed(2)} ${term('dBm')}`)
export const meters = (m) => (m === null || m === undefined ? null : m >= 1000 ? `${(m / 1000).toFixed(2)} ${term('km')}` : `${m} ${term('m')}`)
export const onuName = (o) => o.serial || o.mac || o.name || `${o.port}:${o.onu_no}`
