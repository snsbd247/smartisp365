import { useState } from 'react'
import { DatePicker, Select, Tag, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import { money } from '@/utils/money'

const TYPES = { topup: 'success', recharge: 'processing', commission: 'cyan', refund: 'warning', adjustment: 'default' }

// রিসেলারের ব্যালেন্সের লেনদেন (Studio ও রিসেলার প্যানেল)
export default function ResellerLedger({ url, queryKey }) {
  const { t } = useTranslation()
  const [filters, setFilters] = useState({})
  return (
    <DataTable
      url={url}
      queryKey={queryKey}
      filters={filters}
      toolbar={
        <>
          <Select
            allowClear
            style={{ width: 170 }}
            placeholder={t('common.type')}
            onChange={(type) => setFilters((f) => ({ ...f, type }))}
            options={Object.keys(TYPES).map((value) => ({ value, label: t(`reseller.types.${value}`) }))}
          />
          <DatePicker.RangePicker format="DD-MM-YYYY" onChange={(r) => setFilters((f) => ({ ...f, from: r?.[0].format('YYYY-MM-DD'), to: r?.[1].format('YYYY-MM-DD') }))} />
        </>
      }
      columns={[
        { title: t('audit.time'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
        { title: t('common.type'), dataIndex: 'type', render: (type) => <Tag color={TYPES[type]}>{t(`reseller.types.${type}`)}</Tag> },
        {
          title: t('bill.description'),
          key: 'description',
          render: (_, r) =>
            [r.customer && `${r.customer.name} (${r.customer.code})`, r.method && t(`bill.methods.${r.method}`, r.method), r.reference, r.note].filter(Boolean).join(' · ') || '—',
        },
        {
          title: t('bill.amount'),
          key: 'amount',
          align: 'right',
          render: (_, r) => <Typography.Text type={r.credit ? 'success' : 'danger'}>{r.credit ? `+ ${money(r.credit)}` : `− ${money(r.debit)}`}</Typography.Text>,
        },
        { title: t('reseller.balance'), dataIndex: 'balance_after', align: 'right', render: money },
      ]}
    />
  )
}
