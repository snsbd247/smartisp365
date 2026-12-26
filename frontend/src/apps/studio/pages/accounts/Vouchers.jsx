import { useState } from 'react'
import { Button, DatePicker, Dropdown, Input, Select, Space, Tag, Typography } from 'antd'
import { DownOutlined, PaperClipOutlined, PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import { Sub } from './shared'
import { accountGroups, DAY, rangePresets, useAccountOptions, VOUCHER_COLORS, VOUCHER_STATUSES, VOUCHER_TYPES } from './utils'
import { JournalDrawer, MoneyVoucherDrawer, TransferDrawer, VoucherView } from './VoucherDrawers'

// Studio → অ্যাকাউন্টস → আয় ও খরচ: খরচ, আয়, টাকা সরানো, হাতে লেখা জার্নাল আর কাস্টমারকে ফেরত — সব ভাউচার
export default function Vouchers() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useAccountOptions()
  const [filters, setFilters, view] = useFilters('vouchers')
  const [creating, setCreating] = useState(null)
  const [viewing, setViewing] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const close = () => setCreating(null)

  return (
    <>
      <PageHeader
        title={t('menu.expenses')}
        extra={
          can('accounts.manage') && (
            <Space wrap>
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating('expense')}>
                {t('acc.newExpense')}
              </Button>
              <Button icon={<PlusOutlined />} onClick={() => setCreating('income')}>
                {t('acc.newIncome')}
              </Button>
              <Dropdown
                trigger={['click']}
                menu={{
                  items: [
                    { key: 'transfer', label: t('acc.transfer'), onClick: () => setCreating('transfer') },
                    { key: 'journal', label: t('acc.newJournal'), onClick: () => setCreating('journal') },
                  ],
                }}
              >
                <Button>
                  {t('cust.more')} <DownOutlined />
                </Button>
              </Dropdown>
            </Space>
          )
        }
      />
      <DataTable
        url="/studio/accounts/vouchers"
        queryKey={['studio', 'vouchers']}
        filters={filters}
        view={view}
        onRow={(r) => ({ onClick: () => setViewing({ id: r.id }), style: { cursor: 'pointer' } })}
        summaryFor={(meta) => (
          <Typography.Text>
            {t('acc.approvedTotal')}: <strong>{money(meta.amount)}</strong>
          </Typography.Text>
        )}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('acc.searchVoucher')} style={{ width: 220 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select allowClear placeholder={t('common.type')} style={{ width: 160 }} value={filters.type} onChange={(type) => set({ type })} options={VOUCHER_TYPES.map((value) => ({ value, label: t(`acc.voucherTypes.${value}`) }))} />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('acc.category')}
              style={{ width: 200 }}
              value={filters.account_id}
              onChange={(account_id) => set({ account_id })}
              options={accountGroups(options?.accounts, t, { types: ['expense', 'income', 'asset', 'liability', 'equity'] })}
            />
            <Select
              allowClear
              placeholder={t('acc.whichAccount')}
              style={{ width: 160 }}
              value={filters.money_account_id}
              onChange={(money_account_id) => set({ money_account_id })}
              options={(options?.money ?? []).map((a) => ({ value: a.id, label: a.name }))}
            />
            <Select allowClear placeholder={t('common.status')} style={{ width: 140 }} value={filters.status} onChange={(status) => set({ status })} options={VOUCHER_STATUSES.map((value) => ({ value, label: t(`status.${value}`) }))} />
            <DatePicker.RangePicker format="DD-MM-YYYY" presets={rangePresets(t)} value={rangeOf(filters)} onChange={(r) => set({ from: r?.[0]?.format(DAY), to: r?.[1]?.format(DAY) })} />
          </>
        }
        columns={[
          { title: t('acc.voucherNo'), dataIndex: 'voucher_no', render: (v, r) => <><strong>{v}</strong><Sub><DateText value={r.date} withTime={false} /></Sub></> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag color={VOUCHER_COLORS[v]}>{t(`acc.voucherTypes.${v}`)}</Tag> },
          {
            title: t('acc.category'),
            key: 'account',
            render: (_, r) => (
              <>
                {r.type === 'transfer' ? `${r.money?.name} → ${r.to_money?.name}` : (r.account?.name ?? (r.customer ? `${r.customer.name} (${r.customer.code})` : '—'))}
                <Sub>{[r.payee, r.note].filter(Boolean).join(' · ').slice(0, 80)}</Sub>
              </>
            ),
          },
          { title: t('acc.whichAccount'), key: 'money', render: (_, r) => (r.type === 'transfer' ? '—' : (r.money?.name ?? (r.wallet_user ? t('acc.walletOf', { name: r.wallet_user.name }) : '—'))) },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} /> },
          { title: t('acc.preparedBy'), dataIndex: 'by', render: (v, r) => <>{v || '—'} {r.attachment_name && <PaperClipOutlined title={r.attachment_name} />}</> },
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => setViewing({ id: r.id })}
              onPrint={() => setViewing({ id: r.id, start: 'print' })}
              more={[can('accounts.manage') && r.type !== 'refund' && ['approved', 'pending'].includes(r.status) && { key: 'cancel', label: t('acc.cancelVoucher'), danger: true, onClick: () => setViewing({ id: r.id, start: 'cancel' }) }]}
            />
          )),
        ]}
      />
      {(creating === 'expense' || creating === 'income') && <MoneyVoucherDrawer type={creating} onClose={close} />}
      {creating === 'transfer' && <TransferDrawer onClose={close} />}
      {creating === 'journal' && <JournalDrawer onClose={close} />}
      {viewing && <VoucherView {...viewing} onClose={() => setViewing(null)} />}
    </>
  )
}
