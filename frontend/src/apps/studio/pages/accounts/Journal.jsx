import { useState } from 'react'
import { Button, DatePicker, Input, Select, Tag } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { money } from '@/utils/money'
import { EntryLines } from './JournalEntry'
import { Sub } from './shared'
import { accountGroups, DAY, ENTRY_TYPES, rangePresets, useAccountOptions } from './utils'
import { JournalDrawer } from './VoucherDrawers'

// Studio → অ্যাকাউন্টস → জার্নাল: নিজে থেকে ও হাতে লেখা সব এন্ট্রি; সারিতে চাপলে ডেবিট-ক্রেডিট
export default function Journal() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useAccountOptions()
  const [filters, setFilters] = useState({})
  const [creating, setCreating] = useState(false)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <PageHeader
        title={t('menu.journal')}
        extra={
          can('accounts.manage') && (
            <Button icon={<PlusOutlined />} onClick={() => setCreating(true)}>
              {t('acc.newJournal')}
            </Button>
          )
        }
      />
      <DataTable
        url="/studio/accounts/journal"
        queryKey={['studio', 'journal']}
        filters={filters}
        expandable={{ expandedRowRender: (e) => <EntryLines lines={e.lines} />, expandRowByClick: true }}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('acc.searchEntry')} style={{ width: 230 }} onSearch={(v) => set({ search: v.trim() })} />
            <Select allowClear placeholder={t('common.type')} style={{ width: 170 }} onChange={(type) => set({ type })} options={ENTRY_TYPES.map((value) => ({ value, label: t(`acc.entryTypes.${value}`) }))} />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('acc.category')}
              style={{ width: 220 }}
              onChange={(account_id) => set({ account_id })}
              options={accountGroups(options?.accounts, t, { manual: false, cash: true })}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" presets={rangePresets(t)} onChange={(r) => set({ from: r?.[0]?.format(DAY), to: r?.[1]?.format(DAY) })} />
          </>
        }
        columns={[
          { title: t('acc.entry'), dataIndex: 'entry_no', render: (v, e) => <><strong>{v}</strong><Sub><DateText value={e.date} withTime={false} /></Sub></> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{t(`acc.entryTypes.${v}`, v)}</Tag> },
          { title: t('bill.description'), dataIndex: 'narration' },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('acc.preparedBy'), dataIndex: 'by', render: (v) => v || t('acc.auto') },
        ]}
      />
      {creating && <JournalDrawer onClose={() => setCreating(false)} />}
    </>
  )
}
