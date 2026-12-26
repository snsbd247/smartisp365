import { DatePicker, Input, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import PageHeader from '@/components/PageHeader'
import { useFilters } from '@/hooks/useFilters'
import { rangeOf } from '@/utils/range'
import InvoiceTable from './InvoiceTable'

// Studio → ইনভয়েস
export default function Invoices() {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('invoices')
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  return (
    <>
      <PageHeader title={t('menu.invoices')} />
      <InvoiceTable
        filters={filters}
        view={view}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('bill.searchInvoice')} style={{ width: 320 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <Select
              allowClear
              style={{ width: 170 }}
              placeholder={t('common.status')}
              value={filters.overdue ? 'overdue' : filters.status}
              onChange={(v) => set(v === 'overdue' ? { status: undefined, overdue: 1 } : { status: v, overdue: undefined })}
              options={[...['unpaid', 'partial', 'paid', 'cancelled'].map((value) => ({ value, label: t(`status.${value}`) })), { value: 'overdue', label: t('bill.overdue') }]}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" value={rangeOf(filters)} onChange={(r) => set({ from: r?.[0].format('YYYY-MM-DD'), to: r?.[1].format('YYYY-MM-DD') })} />
          </>
        }
      />
    </>
  )
}
