import { DatePicker, Input, Select } from 'antd'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { useFilters } from '@/hooks/useFilters'
import { rangeOf } from '@/utils/range'
import { ALL_PAYMENT_METHODS } from '../customers/constants'
import PaymentTable from './PaymentTable'

const day = (d) => d?.format('YYYY-MM-DD')

// Studio → পেমেন্ট / কালেকশন: কে কবে কত তুলেছে
export default function Payments() {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('payments')
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const { data: collectors } = useQuery({ queryKey: ['studio', 'collectors'], queryFn: async () => (await api.get('/studio/billing/collectors')).data.data })
  const today = dayjs()

  return (
    <>
      <PageHeader title={t('menu.payments')} />
      <PaymentTable
        filters={filters}
        view={view}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('bill.searchPayment')} style={{ width: 320 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              presets={[
                { label: t('cust.today'), value: [today, today] },
                { label: t('bill.thisMonth'), value: [today.startOf('month'), today] },
                { label: t('bill.lastMonth'), value: [today.subtract(1, 'month').startOf('month'), today.subtract(1, 'month').endOf('month')] },
              ]}
              value={rangeOf(filters)}
              onChange={(r) => set({ from: day(r?.[0]), to: day(r?.[1]) })}
            />
            <Select allowClear style={{ width: 150 }} placeholder={t('bill.method')} value={filters.method} onChange={(method) => set({ method })} options={ALL_PAYMENT_METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
            <Select allowClear style={{ width: 180 }} placeholder={t('bill.collector')} value={filters.collected_by} onChange={(collected_by) => set({ collected_by })} options={collectors?.map((c) => ({ value: c.id, label: c.name }))} />
          </>
        }
      />
    </>
  )
}
