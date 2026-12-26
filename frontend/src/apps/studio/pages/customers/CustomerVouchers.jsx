import { Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'

// প্রোফাইল → WiFi কোড: ওয়েবসাইট থেকে কেনা Hotspot ভাউচার
export default function CustomerVouchers({ customerId }) {
  const { t } = useTranslation()
  return (
    <DataTable
      title={t('hotspot.codes')}
      url={`/studio/customers/${customerId}/vouchers`}
      queryKey={['studio', 'customer-vouchers', customerId]}
      columns={[
        { title: t('hotspot.code'), dataIndex: 'code', render: (code) => <Typography.Text copyable strong>{code}</Typography.Text> },
        { title: t('cust.package'), dataIndex: 'package' },
        { title: t('pay.amount'), dataIndex: 'price', align: 'right', render: money },
        { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} label={t(`net.voucherStatus.${s}`)} /> },
        { title: t('hotspot.boughtAt'), dataIndex: 'bought_at', render: (v) => <DateText value={v} /> },
        { title: t('portal.expiry'), dataIndex: 'expires_at', render: (v) => (v ? <DateText value={v} /> : '—') },
      ]}
    />
  )
}
