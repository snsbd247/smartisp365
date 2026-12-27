import { isBangla, term } from '@/utils/bangla'

// backend MapNode::TYPES এর সাথে মিল রাখতে হবে
export const NODE_TYPES = ['pop', 'olt', 'joint_box', 'splitter', 'pole', 'other']
export const NODE_COLORS = { pop: '#5E35B1', olt: '#1565C0', joint_box: '#EF6C00', splitter: '#00897B', pole: '#6D4C41', other: '#546E7A' }
const LETTERS = { pop: ['P', 'প'], olt: ['O', 'ও'], joint_box: ['J', 'জ'], splitter: ['S', 'স'], pole: ['|', '|'], other: ['•', '•'] }
export const nodeLetter = (type) => LETTERS[type]?.[isBangla() ? 1 : 0]
export const STATE_COLORS = { online: '#2E7D32', offline: '#D32F2F', suspended: '#F9A825', unknown: '#78909C' }
export const CORE_STATUSES = ['ok', 'reserved', 'broken']
export const CABLE_STATUSES = ['active', 'cut', 'planned']
export const RATIOS = [2, 4, 8, 16, 32, 64]
export const CORE_COUNTS = [1, 2, 4, 6, 8, 12, 24, 48, 72, 96, 144]

// TIA-598 এর ১২ রঙ; ১২ এর বেশি কোর হলে টিউব ধরে আবার প্রথম থেকে
const CORE_COLORS = [
  ['blue', '#1E88E5'], ['orange', '#FB8C00'], ['green', '#43A047'], ['brown', '#795548'], ['slate', '#90A4AE'], ['white', '#FFFFFF'],
  ['red', '#E53935'], ['black', '#212121'], ['yellow', '#FDD835'], ['violet', '#8E24AA'], ['rose', '#F48FB1'], ['aqua', '#4DD0E1'],
]
export const coreColor = (number) => {
  const [name, hex] = CORE_COLORS[(number - 1) % 12]
  return { name, hex }
}
export const coreTube = (number) => Math.ceil(number / 12)

// লাইনের রঙ: কাটা = লাল, প্ল্যান = ধূসর, সবাই বন্ধ = লাল, কেউ বন্ধ = কমলা
export function cableColor(cable) {
  if (cable.status === 'cut') return '#D32F2F'
  if (cable.status === 'planned') return '#90A4AE'
  if (cable.offline > 0) return cable.online === 0 ? '#D32F2F' : '#EF6C00'
  return cable.total > 0 ? '#2E7D32' : '#1565C0'
}

export const distance = (m) => (m >= 1000 ? `${(m / 1000).toFixed(2)} ${term('km')}` : `${m} ${term('m')}`)
