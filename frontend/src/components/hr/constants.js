// backend AttendanceService::sheet() এর অবস্থাগুলো
export const DAY_COLORS = { present: 'green', late: 'orange', absent: 'red', leave: 'blue', unpaid: 'volcano', off: 'default', holiday: 'purple' }
export const DAY_FILL = { present: '#66BB6A', late: '#FFA726', absent: '#EF5350', leave: '#42A5F5', unpaid: '#FF7043', off: '#B0BEC5', holiday: '#AB47BC' }
export const DAY_KEYS = ['present', 'late', 'absent', 'leave', 'unpaid', 'holiday', 'off']
export const monthText = (m) => (m ? `${m.slice(5)}-${m.slice(0, 4)}` : '—')

// বেতনের একটা লাইনের নাম (PayrollService::calculate)
export function lineLabel(line, t) {
  if (line.key === 'item' || line.key === 'bonus' || line.key === 'cut') return line.name
  return t(`hr.lines.${line.key}`, line)
}

export function minutesText(minutes, t) {
  return minutes == null ? null : t('hr.workedFor', { h: Math.floor(minutes / 60), m: minutes % 60 })
}
