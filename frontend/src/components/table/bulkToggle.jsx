import { CheckCircleOutlined, StopOutlined } from '@ant-design/icons'

// DataTable এর bulk: একসাথে চালু ও বন্ধ। set(row, active) = API কল; isActive(row) = এখন চালু কি না; allowed(row) = বদলানো যায় কি না
export const bulkToggle = (t, set, isActive, help, allowed = () => true) => [
  { key: 'on', label: t('list.enable'), icon: <CheckCircleOutlined />, when: (r) => allowed(r) && !isActive(r), each: (r) => set(r, true) },
  { key: 'off', label: t('list.disable'), icon: <StopOutlined />, danger: true, help, when: (r) => allowed(r) && isActive(r), each: (r) => set(r, false) },
]
