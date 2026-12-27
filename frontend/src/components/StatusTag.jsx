import { Tag } from 'antd'
import { useTranslation } from 'react-i18next'

// UI.md §২ "স্ট্যাটাস ট্যাগ" — সব জায়গায় একই রঙ
const COLORS = {
  active: 'success',
  inactive: 'default',
  suspended: 'error',
  pending: 'warning',
  left: 'default',
  free: 'processing',
  disabled: 'default',
  unpaid: 'error',
  partial: 'warning',
  paid: 'success',
  cancelled: 'default',
  verified: 'success',
  rejected: 'error',
  approved: 'success',
  void: 'default',
  // টিকেট
  open: 'gold',
  in_progress: 'processing',
  resolved: 'success',
  closed: 'default',
  completed: 'success',
  // শুধু অনলাইনে WiFi কোড কেনা কাস্টমার
  hotspot: 'cyan',
  // ভাউচার
  unused: 'default',
  sold: 'processing',
  expired: 'default',
}

export default function StatusTag({ status, label }) {
  const { t } = useTranslation()
  return <Tag className="state" variant="filled" color={COLORS[status]}>{label ?? t(`status.${status}`, status)}</Tag>
}
