// backend WorkOrder::TYPES / ConnectionRequest::STATUSES এর সাথে মিল রাখতে হবে
export const WORK_TYPES = ['survey', 'installation', 'repair', 'shifting', 'pickup', 'other']
export const WORK_COLORS = { survey: 'purple', installation: 'green', repair: 'orange', shifting: 'cyan', pickup: 'volcano', other: 'default' }
export const REQUEST_STATUSES = ['new', 'survey', 'approved', 'installing', 'completed', 'rejected']
export const REQUEST_ACTIVE = ['new', 'survey', 'approved', 'installing']
export const REQUEST_SOURCES = ['website', 'phone', 'office', 'staff']

export const isActiveOrder = (order) => ['open', 'in_progress'].includes(order?.status)

// Google Maps এ রাস্তা দেখানো: জায়গা জানা থাকলে সেটা, না হলে ঠিকানা
export function mapsUrl({ lat, lng, address }) {
  if (lat != null && lng != null) return `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`
  return address ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}` : null
}

// ফোনের GPS (শুধু HTTPS বা localhost এ ব্রাউজার দেয়) — না পেলে null
export function currentPosition() {
  return new Promise((resolve) => {
    if (!window.isSecureContext || !navigator.geolocation) {
      resolve(null)
      return
    }
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => resolve({ lat: +coords.latitude.toFixed(7), lng: +coords.longitude.toFixed(7), accuracy: Math.round(coords.accuracy) }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    )
  })
}

// কার হাতে কয়টা কাজ তা নামের পাশে
export function workerOptions(assignees = [], t, branchId = null) {
  const fits = (a) => !a.branch_id || !branchId || a.branch_id === branchId
  const option = (a) => ({ value: a.id, label: `${a.name}${a.role ? ` (${a.role})` : ''}${a.open ? ` · ${t('field.openN', { n: a.open })}` : ''}` })
  const staff = assignees.filter((a) => a.panel === 'staff' && fits(a)).map(option)
  const office = assignees.filter((a) => a.panel !== 'staff' && fits(a)).map(option)
  return [staff.length && { label: t('ticket.fieldStaff'), options: staff }, office.length && { label: t('ticket.officeStaff'), options: office }].filter(Boolean)
}
