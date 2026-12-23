import { compressImage } from '@/utils/compressImage'

// backend Ticket::STATUSES / PRIORITIES / SOURCES এর সাথে মিল রাখতে হবে
export const TICKET_STATUSES = ['open', 'in_progress', 'resolved', 'closed']
export const ACTIVE_STATUSES = ['open', 'in_progress']
export const TICKET_PRIORITIES = ['low', 'medium', 'high', 'urgent']
export const PRIORITY_COLORS = { low: 'default', medium: 'blue', high: 'orange', urgent: 'red' }
export const TICKET_SOURCES = ['phone', 'office', 'staff', 'reseller', 'portal']
// Studio থেকে খোলার সময় কোথা থেকে এলো
export const OFFICE_SOURCES = ['phone', 'office', 'staff']
export const MAX_FILES = 5
export const FILE_ACCEPT = 'image/jpeg,image/png,image/webp,application/pdf'

export const isActiveTicket = (ticket) => ACTIVE_STATUSES.includes(ticket?.status)

// সময়ের দৈর্ঘ্য: "২ দিন ৩ ঘণ্টা" / "৩ ঘণ্টা ১০ মিনিট" / "১৫ মিনিট"
export function durationText(ms, t) {
  const minutes = Math.max(1, Math.floor(Math.abs(ms) / 60000))
  const d = Math.floor(minutes / 1440)
  const h = Math.floor((minutes % 1440) / 60)
  const m = minutes % 60
  if (d > 0) return h ? t('ticket.time.dh', { d, h }) : t('ticket.time.d', { d })
  if (h > 0) return m ? t('ticket.time.hm', { h, m }) : t('ticket.time.h', { h })
  return t('ticket.time.m', { m })
}

// antd Upload এর ফাইল তালিকা → FormData এর files[] (ছবি ছোট করে)
export async function appendFiles(body, fileList = []) {
  for (const item of fileList) {
    const file = item.originFileObj ?? item
    body.append('files[]', await compressImage(file))
  }
}

// ফর্মের মান → FormData (খালি মান বাদ, ফাইল আলাদা)
export async function toFormData(values) {
  const body = new FormData()
  for (const [key, value] of Object.entries(values)) {
    if (key !== 'files' && value !== undefined && value !== null && value !== '') body.append(key, value)
  }
  await appendFiles(body, values.files)
  return body
}

// অ্যাসাইনের তালিকা: মাঠের স্টাফ আর অফিসের লোক আলাদা গ্রুপে; টিকেটের ব্রাঞ্চের বাইরের কেউ বাদ
export function assigneeOptions(assignees = [], t, branchId = null) {
  const fits = (a) => !a.branch_id || !branchId || a.branch_id === branchId
  const option = (a) => ({ value: a.id, label: a.role ? `${a.name} (${a.role})` : a.name })
  const staff = assignees.filter((a) => a.panel === 'staff' && fits(a)).map(option)
  const office = assignees.filter((a) => a.panel !== 'staff' && fits(a)).map(option)
  return [
    staff.length && { label: t('ticket.fieldStaff'), options: staff },
    office.length && { label: t('ticket.officeStaff'), options: office },
  ].filter(Boolean)
}

// অবস্থা বদলের বাটনের নাম (খোলায় ফেরা: কাজ চলাকালে "থামান", শেষ হওয়ার পরে "আবার খুলুন")
export function moveLabel(from, to, t) {
  if (to === 'open') return t(ACTIVE_STATUSES.includes(from) ? 'ticket.moves.pause' : 'ticket.moves.reopen')
  return t(`ticket.moves.${to}`)
}
