import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Button, Card, Drawer, Empty, Form, Input, InputNumber, Radio, Result, Table, Typography } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import ResellerLedger from '@/components/ResellerLedger'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import ListTable from '@/components/table/ListTable'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { PAYMENT_METHODS } from './constants'

const KEY = ['studio', 'resellers']

// Studio → রিসেলার: ব্যালেন্স, রিচার্জ, লেনদেন
export default function Resellers() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [drawer, setDrawer] = useState(null) // { type: topup / adjust / ledger, reseller }
  const { data, error, isLoading } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/resellers')).data.data })
  const close = () => setDrawer(null)
  const newReseller = can('users.manage') && (
    <Link to="/studio/settings/users">
      <Button type="primary">{t('reseller.add')}</Button>
    </Link>
  )

  return (
    <>
      <PageHeader title={t('menu.resellers')} extra={data?.length > 0 && newReseller} />
      <Card styles={{ body: { padding: 16 } }}>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <ListTable
            name="resellers"
            rowKey="id"
            size="middle"
            scroll={{ x: 'max-content' }}
            loading={isLoading}
            dataSource={data}
            pagination={false}
            locale={{ emptyText: <Empty description={t('reseller.empty')}>{newReseller}</Empty> }}
            columns={[
              {
                title: t('common.name'),
                dataIndex: 'name',
                render: (name, r) => (
                  <>
                    <strong>{name}</strong>
                    <div>{r.mobile}</div>
                  </>
                ),
              },
              { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || t('common.allBranches') },
              {
                title: t('menu.customers'),
                dataIndex: 'customers_count',
                align: 'right',
                render: (n, r) => <Link to={`/studio/customers?reseller_id=${r.id}`}>{t('reseller.customerCount', { n, active: r.active_count })}</Link>,
              },
              {
                title: t('reseller.commissionRate'),
                key: 'commission',
                render: (_, r) => (r.commission_type === 'percent' ? `${r.commission_value}%` : t('reseller.perBill', { amount: money(r.commission_value) })),
              },
              { title: t('reseller.balance'), dataIndex: 'balance', align: 'right', render: (v) => <Typography.Text strong type={v > 0 ? 'success' : 'danger'}>{money(v)}</Typography.Text> },
              { title: t('reseller.creditLimit'), dataIndex: 'credit_limit', align: 'right', render: money },
              { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} /> },
              actionsColumn(t, (reseller) => (
                <RowActions
                  onEdit={can('users.manage') && (() => navigate(`/studio/settings/users?q=${reseller.mobile}`))}
                  toggle={can('users.manage') && reseller.user_id && { active: reseller.status === 'active', name: reseller.name, url: `/studio/users/${reseller.user_id}/status`, help: t('users.statusHelp') }}
                  more={[
                    can('resellers.manage') && { key: 'adjust', label: t('reseller.adjust'), onClick: () => setDrawer({ type: 'adjust', reseller }) },
                    { key: 'rates', label: t('reseller.rates'), onClick: () => setDrawer({ type: 'rates', reseller }) },
                  ]}
                >
                  {can('resellers.manage') && (
                    <Button size="small" type="primary" onClick={() => setDrawer({ type: 'topup', reseller })}>
                      {t('reseller.topup')}
                    </Button>
                  )}
                  <Button size="small" onClick={() => setDrawer({ type: 'ledger', reseller })}>
                    {t('reseller.transactions')}
                  </Button>
                </RowActions>
              )),
            ]}
          />
        )}
      </Card>
      {drawer?.type === 'topup' && <TopUpDrawer reseller={drawer.reseller} onClose={close} />}
      {drawer?.type === 'adjust' && <AdjustDrawer reseller={drawer.reseller} onClose={close} />}
      {drawer?.type === 'rates' && <RatesDrawer reseller={drawer.reseller} editable={can('resellers.manage')} onClose={close} />}
      {drawer?.type === 'ledger' && (
        <Drawer open size={900} title={`${t('reseller.transactions')} — ${drawer.reseller.name}`} onClose={close}>
          <ResellerLedger url={`/studio/resellers/${drawer.reseller.id}/transactions`} queryKey={['studio', 'reseller-ledger', drawer.reseller.id]} />
        </Drawer>
      )}
    </>
  )
}

function TopUpDrawer({ reseller, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={`${t('reseller.topup')} — ${reseller.name}`}
      submitText={t('bill.collectSubmit')}
      initialValues={{ method: 'cash' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/resellers/${reseller.id}/topup`, values)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Typography.Paragraph>
        {t('reseller.balance')}: <strong>{money(reseller.balance)}</strong>
      </Typography.Paragraph>
      <Form.Item name="amount" label={t('bill.amount')} rules={required}>
        <InputNumber min={1} precision={2} prefix="৳" size="large" autoFocus style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="method" label={t('bill.method')}>
        <Radio.Group optionType="button" options={PAYMENT_METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={['method']}>
        {({ getFieldValue }) =>
          getFieldValue('method') !== 'cash' && (
            <Form.Item name="reference" label={t(getFieldValue('method') === 'bank' ? 'bill.bankReference' : 'bill.trxId')} rules={getFieldValue('method') === 'bank' ? [] : required}>
              <Input maxLength={100} />
            </Form.Item>
          )
        }
      </Form.Item>
      <MoneyAccountField label={t('acc.toAccount')} />
      <Form.Item name="note" label={t('cust.notes')}>
        <Input maxLength={200} />
      </Form.Item>
    </FormDrawer>
  )
}

function AdjustDrawer({ reseller, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={`${t('reseller.adjust')} — ${reseller.name}`}
      initialValues={{ direction: 1 }}
      onClose={onClose}
      onSubmit={async ({ direction, amount, reason, money_account_id }) => {
        const res = await api.post(`/studio/resellers/${reseller.id}/adjust`, { amount: direction * amount, reason, money_account_id })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Typography.Paragraph type="secondary">{t('reseller.adjustHelp')}</Typography.Paragraph>
      <Form.Item name="direction">
        <Radio.Group optionType="button" options={[1, -1].map((value) => ({ value, label: t(value > 0 ? 'reseller.increase' : 'reseller.decrease') }))} />
      </Form.Item>
      <Form.Item name="amount" label={t('bill.amount')} rules={required}>
        <InputNumber min={0.01} precision={2} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <MoneyAccountField label={t('reseller.adjustAccount')} placeholder={t('reseller.adjustNoMoney')} extra={t('reseller.adjustAccountHelp')} />
      <Form.Item name="reason" label={t('bill.reason')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={2} maxLength={200} />
      </Form.Item>
    </FormDrawer>
  )
}

// প্যাকেজভিত্তিক দাম: রেট থাকলে রিসেলার কমিশনের বদলে প্রতি মেয়াদে এই দাম দেয়; ফাঁকা = কমিশন
function RatesDrawer({ reseller, editable, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const url = `/studio/resellers/${reseller.id}/rates`
  const { data: packages, error } = useQuery({ queryKey: ['studio', 'reseller-rates', reseller.id], queryFn: async () => (await api.get(url)).data.data })
  if (error) return <Drawer open title={t('reseller.rates')} onClose={onClose}><Result status="warning" title={apiErrorMessage(error)} /></Drawer>
  if (!packages) return null

  return (
    <FormDrawer
      title={`${t('reseller.rates')} — ${reseller.name}`}
      initialValues={{ rates: Object.fromEntries(packages.map((p) => [p.id, p.rate])) }}
      onClose={onClose}
      onSubmit={async ({ rates }) => {
        const body = { rates: packages.map((p) => ({ package_id: p.id, rate: rates?.[p.id] ?? null })) }
        const res = await api.put(url, body)
        queryClient.invalidateQueries({ queryKey: ['studio', 'reseller-rates', reseller.id] })
        return res
      }}
    >
      <Typography.Paragraph type="secondary">{t('reseller.ratesHelp')}</Typography.Paragraph>
      <Table
        rowKey="id"
        size="small"
        pagination={false}
        dataSource={packages}
        columns={[
          {
            title: t('cust.package'),
            dataIndex: 'name',
            render: (name, p) => (
              <>
                {name} {p.status !== 'active' && <StatusTag status={p.status} />}
              </>
            ),
          },
          { title: t('reseller.packagePrice'), dataIndex: 'price', align: 'right', render: money },
          {
            title: t('reseller.rate'),
            key: 'rate',
            render: (_, p) => (
              <Form.Item name={['rates', String(p.id)]} style={{ margin: 0 }}>
                <InputNumber min={0} precision={2} prefix="৳" disabled={!editable} style={{ width: 140 }} />
              </Form.Item>
            ),
          },
        ]}
      />
    </FormDrawer>
  )
}
