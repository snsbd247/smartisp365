import {
  DashboardOutlined,
  TeamOutlined,
  AppstoreOutlined,
  CreditCardOutlined,
  WifiOutlined,
  EnvironmentOutlined,
  SafetyCertificateOutlined,
  CustomerServiceOutlined,
  MessageOutlined,
  AccountBookOutlined,
  InboxOutlined,
  IdcardOutlined,
  GlobalOutlined,
  BarChartOutlined,
  LineChartOutlined,
  SettingOutlined,
} from '@ant-design/icons'
import { Badge } from 'antd'

// UI.md §৩ এর Sidebar মেনু। `phase` = কোন ফেজে পেজটি তৈরি হবে (plan.md)।
// key = route path (সব /studio এর নিচে)। `perm` = যে অনুমতি ছাড়া মেনু ও পেজ দেখা যাবে না (backend Permissions.php)।
export const menuTree = [
  { key: '/studio/dashboard', label: 'menu.dashboard', icon: <DashboardOutlined />, phase: 1 },
  { key: '/studio/executive', label: 'menu.executive', icon: <LineChartOutlined />, phase: 10, perm: 'reports.view' },
  {
    key: 'customers', label: 'menu.customers', icon: <TeamOutlined />,
    children: [
      { key: '/studio/customers', label: 'menu.customerList', phase: 2, perm: 'customers.view' },
      { key: '/studio/customers/new', label: 'menu.customerNew', phase: 2, perm: 'customers.manage' },
      { key: '/studio/customers/kyc', label: 'menu.kyc', phase: 2, perm: 'kyc.view' },
      { key: '/studio/connection-requests', label: 'menu.connectionRequests', phase: 8, perm: 'field.view' },
      { key: '/studio/service-requests', label: 'menu.serviceRequests', phase: 8, perm: 'field.view' },
      { key: '/studio/customers/referrals', label: 'menu.referrals', phase: 8, perm: 'customers.view' },
      { key: '/studio/resellers', label: 'menu.resellers', phase: 2, perm: 'resellers.view' },
    ],
  },
  { key: '/studio/packages', label: 'menu.packages', icon: <AppstoreOutlined />, phase: 2, perm: 'packages.view' },
  {
    key: 'billing', label: 'menu.billing', icon: <CreditCardOutlined />,
    children: [
      { key: '/studio/billing/invoices', label: 'menu.invoices', phase: 2, perm: 'billing.view' },
      { key: '/studio/billing/payments', label: 'menu.payments', phase: 2, perm: 'billing.view' },
      { key: '/studio/billing/dues', label: 'menu.dues', phase: 2, perm: 'billing.view' },
      { key: '/studio/billing/approvals', label: 'menu.approvals', phase: 2, perm: 'billing.view' },
      { key: '/studio/billing/online', label: 'menu.onlineTransactions', phase: 5, perm: 'billing.view' },
      { key: '/studio/billing/mfs-inbox', label: 'menu.mfsInbox', phase: 5, perm: 'billing.view' },
      { key: '/studio/billing/coupons', label: 'menu.coupons', phase: 8, perm: 'billing.manage' },
    ],
  },
  {
    key: 'network', label: 'menu.network', icon: <WifiOutlined />,
    children: [
      { key: '/studio/network/routers', label: 'menu.routers', phase: 3, perm: 'network.view' },
      { key: '/studio/network/services', label: 'menu.services', phase: 3, perm: 'network.view' },
      { key: '/studio/network/vouchers', label: 'menu.vouchers', phase: 3, perm: 'network.view' },
      { key: '/studio/network/ip-pools', label: 'menu.ipPools', phase: 3, perm: 'network.view' },
      { key: '/studio/network/olt', label: 'menu.olt', phase: 6, perm: 'network.view' },
      { key: '/studio/network/switches', label: 'menu.switches', phase: 6, perm: 'network.view' },
      { key: '/studio/network/monitoring', label: 'menu.monitoring', phase: 8, perm: 'network.view' },
    ],
  },
  {
    key: 'gis', label: 'menu.gis', icon: <EnvironmentOutlined />,
    children: [
      { key: '/studio/gis/map', label: 'menu.networkMap', phase: 7, perm: 'gis.view' },
      { key: '/studio/gis/cables', label: 'menu.fiberCables', phase: 7, perm: 'gis.view' },
      { key: '/studio/gis/splitters', label: 'menu.splitters', phase: 7, perm: 'gis.view' },
      { key: '/studio/gis/diagram', label: 'menu.diagram', phase: 7, perm: 'gis.view' },
    ],
  },
  {
    key: 'btrc', label: 'menu.btrc', icon: <SafetyCertificateOutlined />,
    children: [
      { key: '/studio/btrc/lookup', label: 'menu.ipLookup', phase: 4, perm: 'btrc.search' },
      { key: '/studio/btrc/customer', label: 'menu.customerLog', phase: 4, perm: 'btrc.search' },
      { key: '/studio/btrc/nat-blocks', label: 'menu.natBlocks', phase: 4, perm: 'btrc.view' },
      { key: '/studio/btrc/sources', label: 'menu.logSources', phase: 4, perm: 'btrc.view' },
      { key: '/studio/btrc/archive', label: 'menu.logArchive', phase: 4, perm: 'btrc.view' },
      { key: '/studio/btrc/audit', label: 'menu.logAudit', phase: 4, perm: 'btrc.search' },
    ],
  },
  {
    key: 'support', label: 'menu.support', icon: <CustomerServiceOutlined />,
    children: [
      { key: '/studio/support/tickets', label: 'menu.tickets', phase: 8, perm: 'tickets.view' },
      { key: '/studio/support/work-orders', label: 'menu.workOrders', phase: 8, perm: 'field.view' },
      { key: '/studio/support/outages', label: 'menu.outages', phase: 8, perm: 'outages.view' },
    ],
  },
  {
    key: 'sms', label: 'menu.smsGroup', icon: <MessageOutlined />,
    children: [
      { key: '/studio/sms/send', label: 'menu.smsSend', phase: 5, perm: 'sms.send' },
      { key: '/studio/sms/logs', label: 'menu.smsLogs', phase: 5, perm: 'sms.view' },
      { key: '/studio/portal', label: 'menu.portalNotices', phase: 5, perm: 'portal.manage' },
    ],
  },
  {
    key: 'accounts', label: 'menu.accounts', icon: <AccountBookOutlined />,
    children: [
      { key: '/studio/accounts/cash-bank', label: 'menu.cashBank', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/expenses', label: 'menu.expenses', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/wallets', label: 'menu.wallets', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/vendors', label: 'menu.vendors', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/dedicated', label: 'menu.dedicated', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/reports', label: 'menu.accountReports', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/mushak', label: 'menu.mushak', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/journal', label: 'menu.journal', phase: 9, perm: 'accounts.view' },
      { key: '/studio/accounts/chart', label: 'menu.chartOfAccounts', phase: 9, perm: 'accounts.view' },
    ],
  },
  {
    key: 'inventory', label: 'menu.inventory', icon: <InboxOutlined />,
    children: [
      { key: '/studio/inventory/stock', label: 'menu.invStock', phase: 9, perm: 'inventory.view' },
      { key: '/studio/inventory/products', label: 'menu.invProducts', phase: 9, perm: 'inventory.view' },
      { key: '/studio/inventory/purchases', label: 'menu.invPurchases', phase: 9, perm: 'inventory.view' },
      { key: '/studio/inventory/sales', label: 'menu.invSales', phase: 9, perm: 'inventory.view' },
      { key: '/studio/inventory/devices', label: 'menu.invDevices', phase: 9, perm: 'inventory.view' },
      { key: '/studio/inventory/reports', label: 'menu.invReports', phase: 9, perm: 'inventory.view' },
    ],
  },
  {
    key: 'hrm', label: 'menu.hrm', icon: <IdcardOutlined />,
    children: [
      { key: '/studio/hrm/employees', label: 'menu.employees', phase: 10, perm: 'hrm.view' },
      { key: '/studio/hrm/attendance', label: 'menu.attendance', phase: 10, perm: 'hrm.view' },
      { key: '/studio/hrm/leave', label: 'menu.leave', phase: 10, perm: 'hrm.view' },
      { key: '/studio/hrm/payroll', label: 'menu.payroll', phase: 10, perm: 'payroll.view' },
    ],
  },
  { key: '/studio/cms', label: 'menu.cms', icon: <GlobalOutlined />, phase: 10, perm: 'cms.view' },
  { key: '/studio/reports', label: 'menu.reports', icon: <BarChartOutlined />, phase: 2, perm: 'reports.view' },
  {
    key: 'settings', label: 'menu.settings', icon: <SettingOutlined />,
    children: [
      { key: '/studio/settings/company', label: 'menu.company', phase: 1, perm: 'settings.view' },
      { key: '/studio/settings/branches', label: 'menu.branches', phase: 1, perm: 'branches.view' },
      { key: '/studio/settings/users', label: 'menu.users', phase: 1, perm: 'users.view' },
      { key: '/studio/settings/security', label: 'menu.security', phase: 2, perm: ['users.view', 'audit.view'] },
      { key: '/studio/settings/billing', label: 'menu.billingSettings', phase: 2, perm: 'billing.view' },
      { key: '/studio/settings/tickets', label: 'menu.ticketSettings', phase: 8, perm: 'settings.manage' },
      { key: '/studio/settings/sms', label: 'menu.smsSettings', phase: 5, perm: 'settings.manage' },
      { key: '/studio/settings/gateways', label: 'menu.gateways', phase: 5, perm: 'settings.manage' },
      { key: '/studio/settings/integrations', label: 'menu.integrations', phase: 10, perm: 'settings.manage' },
      { key: '/studio/settings/backup', label: 'menu.backup', phase: 1, perm: 'backup.view' },
      { key: '/studio/settings/health', label: 'menu.health', phase: 1, perm: 'health.view' },
      { key: '/studio/settings/audit-log', label: 'menu.auditLog', phase: 1, perm: 'audit.view' },
      // যে যেটা মুছতে পারে সে সেটা এখানে দেখে (backend Trash::TYPES)
      { key: '/studio/settings/trash', label: 'menu.trash', phase: 10, perm: ['customers.manage', 'packages.manage', 'users.manage', 'branches.manage', 'network.manage', 'inventory.manage', 'gis.manage', 'accounts.manage', 'hrm.manage', 'cms.manage', 'portal.manage', 'settings.manage'] },
    ],
  },
]

// সব leaf পেজ (রাউট তৈরির জন্য)
export const leafPages = menuTree.flatMap((item) => (item.children ? item.children : [item]))

// Ant Design Menu এর items ফরম্যাটে রূপান্তর; অনুমতি না থাকলে বাদ, সব child বাদ গেলে গ্রুপও বাদ।
// badges = { key: সংখ্যা } — যেমন অনুমোদনের অপেক্ষায় কয়টা
export function toAntdItems(tree, t, can, badges = {}) {
  return tree
    .filter((item) => can(item.perm) && (!item.children || item.children.some((c) => can(c.perm))))
    .map((item) => {
      // বন্ধ গ্রুপে ভেতরের সংখ্যার যোগফল; খোলা থাকলে CSS এ লুকায় (.st-group-count)
      const count = item.children ? item.children.reduce((sum, c) => sum + ((can(c.perm) && badges[c.key]) || 0), 0) : badges[item.key]
      return {
        key: item.key,
        icon: item.icon,
        label: count ? (
          <span className="st-item">
            <span className="st-cut">{t(item.label)}</span>
            <Badge count={count} size="small" className={item.children ? 'st-group-count' : undefined} />
          </span>
        ) : (
          t(item.label)
        ),
        title: t(item.label),
        children: item.children ? toAntdItems(item.children, t, can, badges) : undefined,
      }
    })
}

export function findParentKey(path) {
  const parent = menuTree.find((item) => item.children?.some((c) => c.key === path))
  return parent?.key
}
