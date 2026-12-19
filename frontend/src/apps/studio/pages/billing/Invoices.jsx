import { useState } from 'react'
import { DatePicker, Input, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import PageHeader from '@/components/PageHeader'
import InvoiceTable from './InvoiceTable'

// Studio → ইনভয়েস
export default function Invoices() {
  const { t } = useTranslation()
  const [filters, setFilters] = useState({})
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  return (
    <>
      <PageHeader title={t('menu.invoices')} />
      <InvoiceTable
        filters={filters}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('bill.searchInvoice')} style={{ width: 320 }} onSearch={(search) => set({ search })} />
            <Select
              allowClear
              style={{ width: 170 }}
              placeholder={t('common.status')}
              onChange={(v) => set(v === 'overdue' ? { status: undefined, overdue: 1 } : { status: v, overdue: undefined })}
              options={[...['unpaid', 'partial', 'paid', 'cancelled'].map((value) => ({ value, label: t(`status.${value}`) })), { value: 'overdue', label: t('bill.overdue') }]}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" onChange={(r) => set({ from: r?.[0].format('YYYY-MM-DD'), to: r?.[1].format('YYYY-MM-DD') })} />
          </>
        }
      />
    </>
  )
}
