import { useEffect, useState } from 'react'
import { Select } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'

const label = (c) => `${c.code} — ${c.name}${c.mobile ? ` (${c.mobile})` : ''}`

// কাস্টমার খোঁজা (আইডি, নাম, মোবাইল, ইউজারনেম) — সার্ভারে সার্চ, কমপক্ষে ২ অক্ষর।
// onChange(id, customer) — customer এ তালিকার সারি (services সহ)। initial = আগে থেকে বাছা কাস্টমার।
export default function CustomerSearchSelect({ url = '/studio/customers', value, onChange, initial, ...props }) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const [term, setTerm] = useState('')
  const [picked, setPicked] = useState(initial ?? null)

  useEffect(() => {
    const timer = setTimeout(() => setTerm(search.trim()), 300)
    return () => clearTimeout(timer)
  }, [search])

  const { data, isFetching } = useQuery({
    queryKey: ['customer-search', url, term],
    queryFn: async () => (await api.get(url, { params: { per_page: 20, filter: { search: term } } })).data.data,
    enabled: term.length >= 2,
    staleTime: 30_000,
  })

  const list = term.length >= 2 ? (data ?? []) : []
  const all = picked && !list.some((c) => c.id === picked.id) ? [picked, ...list] : list
  const options = all.map((c) => ({ value: c.id, label: label(c), customer: c }))

  return (
    <Select
      allowClear
      value={value}
      placeholder={t('ticket.searchCustomer')}
      showSearch={{ filterOption: false, onSearch: setSearch }}
      loading={isFetching}
      notFoundContent={term.length >= 2 && !isFetching ? t('ticket.noCustomer') : null}
      options={options}
      onChange={(id, option) => {
        const customer = option?.customer ?? null
        setPicked(customer)
        onChange?.(id, customer)
      }}
      {...props}
    />
  )
}
