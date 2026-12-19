import {
  DashboardOutlined,
  TeamOutlined,
  AppstoreOutlined,
  CreditCardOutlined,
  WifiOutlined,
  EnvironmentOutlined,
  SafetyCertificateOutlined,
  CustomerServiceOutlined,
  AccountBookOutlined,
  InboxOutlined,
  IdcardOutlined,
  GlobalOutlined,
  BarChartOutlined,
  SettingOutlined,
} from '@ant-design/icons'

// UI.md §৩ এর Sidebar মেনু। `phase` = কোন ফেজে পেজটি তৈরি হবে (plan.md)।
// key = route path।
export const menuTree = [
  { key: '/', label: 'menu.dashboard', icon: <DashboardOutlined />, phase: 1 },
  {
    key: 'customers', label: 'menu.customers', icon: <TeamOutlined />,
    children: [
      { key: '/customers', label: 'menu.customerList', phase: 2 },
      { key: '/customers/new', label: 'menu.customerNew', phase: 2 },
      { key: '/customers/kyc', label: 'menu.kyc', phase: 2 },
      { key: '/connection-requests', label: 'menu.connectionRequests', phase: 8 },
      { key: '/resellers', label: 'menu.resellers', phase: 2 },
    ],
  },
  { key: '/packages', label: 'menu.packages', icon: <AppstoreOutlined />, phase: 2 },
  {
    key: 'billing', label: 'menu.billing', icon: <CreditCardOutlined />,
    children: [
      { key: '/billing/invoices', label: 'menu.invoices', phase: 2 },
      { key: '/billing/payments', label: 'menu.payments', phase: 2 },
      { key: '/billing/dues', label: 'menu.dues', phase: 2 },
      { key: '/billing/online', label: 'menu.onlineTransactions', phase: 5 },
    ],
  },
  {
    key: 'network', label: 'menu.network', icon: <WifiOutlined />,
    children: [
      { key: '/network/routers', label: 'menu.routers', phase: 3 },
      { key: '/network/services', label: 'menu.services', phase: 3 },
      { key: '/network/vouchers', label: 'menu.vouchers', phase: 3 },
      { key: '/network/ip-pools', label: 'menu.ipPools', phase: 3 },
      { key: '/network/olt', label: 'menu.olt', phase: 6 },
      { key: '/network/switches', label: 'menu.switches', phase: 6 },
      { key: '/network/monitoring', label: 'menu.monitoring', phase: 8 },
    ],
  },
  {
    key: 'gis', label: 'menu.gis', icon: <EnvironmentOutlined />,
    children: [
      { key: '/gis/map', label: 'menu.networkMap', phase: 7 },
      { key: '/gis/cables', label: 'menu.fiberCables', phase: 7 },
      { key: '/gis/splitters', label: 'menu.splitters', phase: 7 },
      { key: '/gis/diagram', label: 'menu.diagram', phase: 7 },
    ],
  },
  {
    key: 'btrc', label: 'menu.btrc', icon: <SafetyCertificateOutlined />,
    children: [
      { key: '/btrc/lookup', label: 'menu.ipLookup', phase: 4 },
      { key: '/btrc/customer', label: 'menu.customerLog', phase: 4 },
      { key: '/btrc/nat-blocks', label: 'menu.natBlocks', phase: 4 },
      { key: '/btrc/sources', label: 'menu.logSources', phase: 4 },
      { key: '/btrc/archive', label: 'menu.logArchive', phase: 4 },
      { key: '/btrc/audit', label: 'menu.logAudit', phase: 4 },
    ],
  },
  {
    key: 'support', label: 'menu.support', icon: <CustomerServiceOutlined />,
    children: [
      { key: '/support/tickets', label: 'menu.tickets', phase: 8 },
      { key: '/support/work-orders', label: 'menu.workOrders', phase: 8 },
    ],
  },
  {
    key: 'accounts', label: 'menu.accounts', icon: <AccountBookOutlined />,
    children: [
      { key: '/accounts/chart', label: 'menu.chartOfAccounts', phase: 9 },
      { key: '/accounts/journal', label: 'menu.journal', phase: 9 },
      { key: '/accounts/expenses', label: 'menu.expenses', phase: 9 },
      { key: '/accounts/cash-bank', label: 'menu.cashBank', phase: 9 },
      { key: '/accounts/vendors', label: 'menu.vendors', phase: 9 },
      { key: '/accounts/reports', label: 'menu.accountReports', phase: 9 },
    ],
  },
  { key: '/inventory', label: 'menu.inventory', icon: <InboxOutlined />, phase: 9 },
  {
    key: 'hrm', label: 'menu.hrm', icon: <IdcardOutlined />,
    children: [
      { key: '/hrm/employees', label: 'menu.employees', phase: 10 },
      { key: '/hrm/attendance', label: 'menu.attendance', phase: 10 },
      { key: '/hrm/leave', label: 'menu.leave', phase: 10 },
      { key: '/hrm/payroll', label: 'menu.payroll', phase: 10 },
    ],
  },
  { key: '/cms', label: 'menu.cms', icon: <GlobalOutlined />, phase: 10 },
  { key: '/reports', label: 'menu.reports', icon: <BarChartOutlined />, phase: 10 },
  {
    key: 'settings', label: 'menu.settings', icon: <SettingOutlined />,
    children: [
      { key: '/settings/company', label: 'menu.company', phase: 1 },
      { key: '/settings/branches', label: 'menu.branches', phase: 1 },
      { key: '/settings/users', label: 'menu.users', phase: 1 },
      { key: '/settings/gateways', label: 'menu.gateways', phase: 5 },
      { key: '/settings/backup', label: 'menu.backup', phase: 1 },
      { key: '/settings/audit-log', label: 'menu.auditLog', phase: 1 },
    ],
  },
]

// সব leaf পেজ (রাউট তৈরির জন্য)
export const leafPages = menuTree.flatMap((item) => (item.children ? item.children : [item]))

// Ant Design Menu এর items ফরম্যাটে রূপান্তর
export function toAntdItems(tree, t) {
  return tree.map((item) => ({
    key: item.key,
    icon: item.icon,
    label: t(item.label),
    children: item.children ? toAntdItems(item.children, t) : undefined,
  }))
}

export function findParentKey(path) {
  const parent = menuTree.find((item) => item.children?.some((c) => c.key === path))
  return parent?.key
}
