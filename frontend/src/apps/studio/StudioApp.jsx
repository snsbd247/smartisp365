import { lazy } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { Result } from 'antd'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import ThemeModeProvider from '@/components/ThemeModeProvider'
import StudioLayout from './layout/StudioLayout'
import TwoFactorGate from './TwoFactorGate'
import Login from './pages/Login'
import Dashboard from './pages/Dashboard'
import Profile from './pages/Profile'
import { leafPages } from './menu'

const HOME = '/studio/dashboard'

// তৈরি হওয়া পেজ (menu.jsx এর key → component)। এখানে না থাকলে "পরবর্তী ফেজে তৈরি হবে" দেখায়।
const PAGES = {
  '/studio/customers': lazy(() => import('./pages/customers/CustomerList')),
  '/studio/customers/new': lazy(() => import('./pages/customers/CustomerNew')),
  '/studio/customers/kyc': lazy(() => import('./pages/customers/KycList')),
  '/studio/customers/referrals': lazy(() => import('./pages/customers/Referrals')),
  '/studio/resellers': lazy(() => import('./pages/customers/Resellers')),
  '/studio/packages': lazy(() => import('./pages/Packages')),
  '/studio/billing/invoices': lazy(() => import('./pages/billing/Invoices')),
  '/studio/billing/payments': lazy(() => import('./pages/billing/Payments')),
  '/studio/billing/dues': lazy(() => import('./pages/billing/Dues')),
  '/studio/billing/approvals': lazy(() => import('./pages/billing/Approvals')),
  '/studio/billing/online': lazy(() => import('./pages/billing/OnlinePayments')),
  '/studio/billing/mfs-inbox': lazy(() => import('./pages/billing/MfsInbox')),
  '/studio/billing/coupons': lazy(() => import('./pages/billing/Coupons')),
  '/studio/connection-requests': lazy(() => import('./pages/support/ConnectionRequests')),
  '/studio/service-requests': lazy(() => import('./pages/customers/ServiceRequests')),
  '/studio/support/work-orders': lazy(() => import('./pages/support/WorkOrders')),
  '/studio/support/outages': lazy(() => import('./pages/support/Outages')),
  '/studio/network/monitoring': lazy(() => import('./pages/network/Noc')),
  '/studio/hrm/employees': lazy(() => import('./pages/hrm/Employees')),
  '/studio/hrm/attendance': lazy(() => import('./pages/hrm/Attendance')),
  '/studio/hrm/leave': lazy(() => import('./pages/hrm/Leave')),
  '/studio/hrm/payroll': lazy(() => import('./pages/hrm/Payroll')),
  '/studio/gis/map': lazy(() => import('./pages/gis/NetworkMap')),
  '/studio/gis/cables': lazy(() => import('./pages/gis/Cables')),
  '/studio/gis/splitters': lazy(() => import('./pages/gis/Splitters')),
  '/studio/gis/diagram': lazy(() => import('./pages/gis/Diagram')),
  '/studio/support/tickets': lazy(() => import('./pages/support/Tickets')),
  '/studio/accounts/cash-bank': lazy(() => import('./pages/accounts/CashBank')),
  '/studio/accounts/expenses': lazy(() => import('./pages/accounts/Vouchers')),
  '/studio/accounts/wallets': lazy(() => import('./pages/accounts/Wallets')),
  '/studio/accounts/vendors': lazy(() => import('./pages/accounts/Vendors')),
  '/studio/accounts/dedicated': lazy(() => import('./pages/accounts/Dedicated')),
  '/studio/accounts/reports': lazy(() => import('./pages/accounts/AccountReports')),
  '/studio/accounts/mushak': lazy(() => import('./pages/accounts/Mushak')),
  '/studio/accounts/journal': lazy(() => import('./pages/accounts/Journal')),
  '/studio/network/routers': lazy(() => import('./pages/network/Routers')),
  '/studio/network/services': lazy(() => import('./pages/network/Services')),
  '/studio/network/vouchers': lazy(() => import('./pages/network/Vouchers')),
  '/studio/network/ip-pools': lazy(() => import('./pages/network/IpPools')),
  '/studio/network/olt': lazy(() => import('./pages/network/Olt')),
  '/studio/network/switches': lazy(() => import('./pages/network/Switches')),
  '/studio/accounts/chart': lazy(() => import('./pages/accounts/Chart')),
  '/studio/inventory/stock': lazy(() => import('./pages/inventory/Stock')),
  '/studio/inventory/products': lazy(() => import('./pages/inventory/Products')),
  '/studio/inventory/purchases': lazy(() => import('./pages/inventory/Purchases')),
  '/studio/inventory/sales': lazy(() => import('./pages/inventory/Sales')),
  '/studio/inventory/devices': lazy(() => import('./pages/inventory/Devices')),
  '/studio/inventory/reports': lazy(() => import('./pages/inventory/InventoryReports')),
  '/studio/sms/send': lazy(() => import('./pages/sms/SmsSend')),
  '/studio/sms/logs': lazy(() => import('./pages/sms/SmsLogs')),
  '/studio/portal': lazy(() => import('./pages/sms/PortalNotices')),
  '/studio/settings/sms': lazy(() => import('./pages/settings/Sms')),
  '/studio/settings/gateways': lazy(() => import('./pages/settings/Gateways')),
  '/studio/executive': lazy(() => import('./pages/reports/Executive')),
  '/studio/btrc/lookup': lazy(() => import('./pages/btrc/IpLookup')),
  '/studio/btrc/customer': lazy(() => import('./pages/btrc/CustomerLog')),
  '/studio/btrc/nat-blocks': lazy(() => import('./pages/btrc/NatPlans')),
  '/studio/btrc/sources': lazy(() => import('./pages/btrc/Sources')),
  '/studio/btrc/archive': lazy(() => import('./pages/btrc/Archive')),
  '/studio/btrc/audit': lazy(() => import('./pages/btrc/SearchAudit')),
  '/studio/cms': lazy(() => import('./pages/cms/Cms')),
  '/studio/settings/integrations': lazy(() => import('./pages/settings/Integrations')),
  '/studio/reports': lazy(() => import('./pages/reports/Reports')),
  '/studio/settings/billing': lazy(() => import('./pages/settings/Billing')),
  '/studio/settings/tickets': lazy(() => import('./pages/settings/Tickets')),
  '/studio/settings/company': lazy(() => import('./pages/settings/Company')),
  '/studio/settings/branches': lazy(() => import('./pages/settings/Locations')),
  '/studio/settings/users': lazy(() => import('./pages/settings/Users')),
  '/studio/settings/security': lazy(() => import('./pages/settings/Security')),
  '/studio/settings/backup': lazy(() => import('./pages/settings/Backup')),
  '/studio/settings/health': lazy(() => import('./pages/settings/Health')),
  '/studio/settings/audit-log': lazy(() => import('./pages/settings/AuditLog')),
  '/studio/settings/trash': lazy(() => import('./pages/settings/Trash')),
}

const CustomerProfile = lazy(() => import('./pages/customers/CustomerProfile'))

// অনুমতি না থাকলে পেজের বদলে 403 (সরাসরি URL দিয়ে ঢুকলে)
function Guarded({ perm, children }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  return can(perm) ? children : <Result status="403" title="403" subTitle={t('common.noAccess')} />
}

// /studio/* — এডমিন প্যানেল। /studio = লগিন, বাকি সব লগিনের পরে।
export default function StudioApp() {
  return (
    <PanelProvider panel="studio">
      <ThemeModeProvider>
        {/* ফোনের হোম স্ক্রিনে অ্যাপ হিসেবে বসানো (HTTPS এ) */}
        <link rel="manifest" href={`${import.meta.env.BASE_URL}studio.json`} />
        <link rel="apple-touch-icon" href={`${import.meta.env.BASE_URL}studio-192.png`} />
        <meta name="theme-color" content="#0868DF" />
        <Routes>
          <Route index element={<Login />} />
          <Route
            element={
              <RequireAuth>
                <TwoFactorGate>
                  <StudioLayout />
                </TwoFactorGate>
              </RequireAuth>
            }
          >
            <Route path="dashboard" element={<Dashboard />} />
            <Route path="profile" element={<Profile />} />
            <Route
              path="customers/:id"
              element={
                <Guarded perm="customers.view">
                  <CustomerProfile />
                </Guarded>
              }
            />
            {leafPages
              .filter((p) => p.key !== HOME)
              .map((p) => {
                const Page = PAGES[p.key]
                return (
                  <Route
                    key={p.key}
                    path={p.key.replace('/studio/', '')}
                    element={
                      <Guarded perm={p.perm}>
                        {Page ? <Page /> : <ComingSoon title={p.label} phase={p.phase} home={HOME} />}
                      </Guarded>
                    }
                  />
                )
              })}
            <Route path="*" element={<Navigate to={HOME} replace />} />
          </Route>
        </Routes>
      </ThemeModeProvider>
    </PanelProvider>
  )
}
