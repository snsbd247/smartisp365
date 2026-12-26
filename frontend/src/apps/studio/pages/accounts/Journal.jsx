import { useState } from 'react'
import { Button, DatePicker, Input, Select, Tag } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import { EntryLines } from './JournalEntry'
import { Sub } from './shared'
import { accountGroups, DAY, ENTRY_TYPES, rangePresets, useAccountOptions } from './utils'
import { JournalDrawer } from './VoucherDrawers'
import { EntryModal } from './JournalEntry'

// Studio → অ্যাকাউন্টস → জার্নাল: নিজে থেকে ও হাতে লেখা সব এন্ট্রি; সারিতে চাপলে ডেবিট-ক্রেডিট
export default function Journal() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useAccountOptions()
  const [filters, setFilters, view] = useFilters('journal')
  const [creating, setCreating] = useState(false)
  const [open, setOpen] = useState(null) // { type: view / print, entry }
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
        view={view}
        expandable={{ expandedRowRender: (e) => <EntryLines lines={e.lines} />, expandRowByClick: true }}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('acc.searchEntry')} style={{ width: 230 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select allowClear placeholder={t('common.type')} style={{ width: 170 }} value={filters.type} onChange={(type) => set({ type })} options={ENTRY_TYPES.map((value) => ({ value, label: t(`acc.entryTypes.${value}`) }))} />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('acc.category')}
              style={{ width: 220 }}
              value={filters.account_id}
              onChange={(account_id) => set({ account_id })}
              options={accountGroups(options?.accounts, t, { manual: false, cash: true })}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" presets={rangePresets(t)} value={rangeOf(filters)} onChange={(r) => set({ from: r?.[0]?.format(DAY), to: r?.[1]?.format(DAY) })} />
          </>
        }
        columns={[
          { title: t('acc.entry'), dataIndex: 'entry_no', render: (v, e) => <><strong>{v}</strong><Sub><DateText value={e.date} withTime={false} /></Sub></> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{t(`acc.entryTypes.${v}`, v)}</Tag> },
          { title: t('bill.description'), dataIndex: 'narration' },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('acc.preparedBy'), dataIndex: 'by', render: (v) => v || t('acc.auto') },
          actionsColumn(t, (e) => <RowActions onView={() => setOpen({ type: 'view', entry: e })} onPrint={() => setOpen({ type: 'print', entry: e })} />),
        ]}
      />
      {open?.type === 'view' && <EntryModal id={open.entry.id} onClose={() => setOpen(null)} />}
      {open?.type === 'print' && <EntryPrint entry={open.entry} onClose={() => setOpen(null)} />}
      {creating && <JournalDrawer onClose={() => setCreating(false)} />}
    </>
  )
}

function EntryPrint({ entry, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintDoc
      title={`${t('acc.entry')} ${entry.entry_no}`}
      url={`/studio/accounts/journal/${entry.id}`}
      onClose={onClose}
      signs={[t('acc.preparedBy'), t('cust.companySign')]}
      build={(e) => ({
        rows: [
          [t('inv.date'), <DateText key="d" value={e.date} withTime={false} />],
          [t('common.type'), t(`acc.entryTypes.${e.type}`, e.type)],
          [t('bill.description'), e.narration],
          [t('acc.preparedBy'), e.by || t('acc.auto')],
        ],
        columns: [
          { title: t('acc.code'), render: (l) => l.code },
          { title: t('acc.category'), render: (l) => [l.account, l.party].filter(Boolean).join(' · ') },
          { title: t('acc.debit'), num: true, render: (l) => (l.debit ? money(l.debit) : '') },
          { title: t('acc.credit'), num: true, render: (l) => (l.credit ? money(l.credit) : '') },
        ],
        lines: e.lines,
      })}
    />
  )
}
