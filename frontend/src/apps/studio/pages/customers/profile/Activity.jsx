import { Table } from 'antd'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import { money } from '@/utils/money'

const MONEY = ['amount', 'total', 'monthly_fee', 'discount']

function show(t, type, field, value) {
  if (value === null || value === undefined || value === '') return '—'
  if (MONEY.includes(field)) return money(value)
  if (field === 'expiry_at') return dayjs(value).format('DD-MM-YYYY')
  if (field === 'status') return t(type === 'payment' ? `bill.paymentStatus.${value}` : `status.${value}`, value)
  if (field === 'kyc_status') return t(`cust.kycStatus.${value}`, value)
  if (field === 'method') return t(`bill.methods.${value}`, value)
  if (field === 'type') return t(`cust.documentTypes.${value}`, value)
  return String(value)
}

const columns = (t) => [
  { title: t('cust.dateTime'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
  {
    title: t('audit.action'),
    dataIndex: 'action',
    render: (action, r) => <strong>{['created', 'updated', 'deleted'].includes(action) && r.type ? `${t(`audit.types.${r.type}`)} ${t(`cust.did.${action}`)}` : t(`audit.actions.${action}`, action)}</strong>,
  },
  {
    title: t('bill.description'),
    dataIndex: 'changes',
    render: (changes, r) =>
      changes
        .filter((c) => c.new !== null || c.old !== null)
        .map((c) => `${t(`cust.fields.${c.field}`)}: ${r.action === 'updated' || r.action === 'package_changed' ? `${show(t, r.type, c.field, c.old)} → ` : ''}${show(t, r.type, c.field, c.new)}`)
        .join(' · ') || '—',
  },
  { title: t('cust.by'), dataIndex: 'user', render: (v) => v || t('cust.system') },
]

export function RecentActivity({ customerId }) {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: ['studio', 'customer-activity', customerId, 'recent'],
    queryFn: async () => (await api.get(`/studio/customers/${customerId}/activity`, { params: { per_page: 5 } })).data.data,
  })
  return <Table className="cd-table" rowKey="id" size="small" pagination={false} loading={!data} dataSource={data} columns={columns(t)} scroll={{ x: 'max-content' }} />
}

export function ActivityTable({ customerId }) {
  const { t } = useTranslation()
  return <DataTable url={`/studio/customers/${customerId}/activity`} queryKey={['studio', 'customer-activity', customerId]} title={t('cust.activity')} columns={columns(t)} />
}
