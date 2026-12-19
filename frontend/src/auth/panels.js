// চারটি লগিন প্যানেল (plan.md সিদ্ধান্ত ৬, architecture.md "লগিন প্যানেল ও URL ম্যাপ")
// api      = backend এর auth prefix (/api/v1 এর পরে)
// login    = লগিন পেজের route
// home     = লগিনের পর যেখানে যাবে
export const PANELS = {
  studio: { api: '/studio/auth', login: '/studio', home: '/studio/dashboard', twoFactor: true },
  staff: { api: '/staff/auth', login: '/staff', home: '/staff/home' },
  reseller: { api: '/reseller/auth', login: '/reseller', home: '/reseller/dashboard' },
  customer: { api: '/customer/auth', login: '/login', home: '/account' },
}

// বর্তমান route (basename বাদে) থেকে কোন প্যানেল
export function panelFromPath(pathname) {
  if (pathname.startsWith('/studio')) return 'studio'
  if (pathname.startsWith('/staff')) return 'staff'
  if (pathname.startsWith('/reseller')) return 'reseller'
  if (pathname.startsWith('/account') || pathname.startsWith('/login')) return 'customer'
  return null
}
