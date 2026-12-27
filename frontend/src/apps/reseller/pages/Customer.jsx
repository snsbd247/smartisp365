import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { App, Button, Card, Col, Descriptions, Form, Input, Result, Row, Skeleton, Space, Table, Typography } from 'antd'
import { EditOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import CustomerFields from '@/apps/studio/pages/customers/CustomerFields'
import PaymentTable from '@/apps/studio/pages/billing/PaymentTable'
import ReceiptModal from '@/apps/studio/pages/billing/ReceiptModal'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import OnlineTag from '@/components/OnlineTag'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { money, speed } from '@/utils/money'
import { useOptions } from './useOptions'

// রিসেলার → কাস্টমার: রিচার্জ, কানেকশন, আগের পেমেন্ট
export default function Customer() {
  const { id } = useParams()
  const { t } = useTranslation()
  const { modal } = App.useApp()
  const navigate = useNavigate()
  const { refresh } = useAuth()
  const { run, confirm } = useAction()
  const [drawer, setDrawer] = useState(null) // 'edit' বা কানেকশন
  const [receipt, setReceipt] = useState(null)
  const { data: customer, error } = useQuery({ queryKey: ['reseller', 'customer', id], queryFn: async () => (await api.get(`/reseller/customers/${id}`)).data.data })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} extra={<Button onClick={() => navigate('/reseller/customers')}>{t('common.backHome')}</Button>} />
  if (!customer) return <Skeleton active />

  const open = customer.open_invoices
  const total = open.reduce((sum, i) => sum + i.due, 0)
  const commission = open.reduce((sum, i) => sum + i.commission, 0)

  const recharge = (title, body) =>
    confirm({
      title,
      danger: false,
      okText: t('reseller.doRecharge'),
      request: () => api.post(`/reseller/customers/${id}/recharge`, body),
      onDone: (res) => {
        refresh() // হেডারের ব্যালেন্স
        setReceipt(res.data.data.id)
      },
    })

  async function showPassword(service) {
    const res = await run(() => api.get(`/reseller/services/${service.id}/password`))
    if (res) modal.info({ title: service.username, content: <Typography.Text copyable>{res.data.data.password || '—'}</Typography.Text>, okText: t('common.close') })
  }

  return (
    <Space orientation="vertical" size={16} style={{ width: '100%' }}>
      <Card styles={{ body: { padding: 16 } }}>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center' }}>
          <div style={{ flex: '1 1 240px' }}>
            <Space wrap>
              <Typography.Title level={4} style={{ margin: 0 }}>
                {customer.name}
              </Typography.Title>
              <StatusTag status={customer.status} />
            </Space>
            <div>
              {customer.code} · <a href={`tel:${customer.mobile}`}>{customer.mobile}</a>
            </div>
            <div>{customer.address}</div>
          </div>
          <div style={{ fontSize: 20 }}>
            <Balance value={customer.balance} strong />
          </div>
          <Button icon={<EditOutlined />} onClick={() => setDrawer('edit')}>
            {t('common.edit')}
          </Button>
        </div>
      </Card>

      {open.length > 0 && (
        <Card title={t('reseller.openBills')}>
          <Table
            rowKey="id"
            size="small"
            pagination={false}
            scroll={{ x: 'max-content' }}
            dataSource={open}
            columns={[
              { title: t('bill.invoiceNo'), dataIndex: 'number' },
              { title: t('bill.dueDate'), dataIndex: 'due_date', render: (v) => <DateText value={v} withTime={false} /> },
              { title: t('bill.due'), dataIndex: 'due', align: 'right', render: money },
              { title: t('reseller.types.commission'), dataIndex: 'commission', align: 'right', render: money },
              // পুরোনো বিল আগে শোধ হয়; প্রথমটা আলাদা দেওয়া যায়
              open.length > 1 && {
                title: '',
                key: 'pay',
                align: 'right',
                render: (_, inv, i) =>
                  i === 0 && (
                    <Button size="small" onClick={() => recharge(t('reseller.confirmRecharge', { amount: money(inv.due), net: money(inv.due - inv.commission) }), { invoice_id: inv.id })}>
                      {t('reseller.payOnlyThis')}
                    </Button>
                  ),
              },
            ].filter(Boolean)}
          />
          <Button type="primary" size="large" style={{ marginTop: 16 }} onClick={() => recharge(t('reseller.confirmRecharge', { amount: money(total), net: money(total - commission) }), { invoice_id: open.at(-1).id })}>
            {t('reseller.payAll', { amount: money(total) })}
          </Button>
        </Card>
      )}

      <Row gutter={[16, 16]}>
        {customer.services.map((s) => (
          <Col key={s.id} xs={24} xl={12}>
            <Card
              title={
                <Space wrap>
                  {s.package}
                  <StatusTag status={s.status} />
                  <OnlineTag online={s.is_online} />
                </Space>
              }
            >
              <Descriptions
                size="small"
                column={1}
                items={[
                  ['cust.username', s.username && <span className="latin">{s.username}</span>],
                  ['pkg.speed', s.speed.map(speed).join(' / ')],
                  ['cust.expiry', <DateText key="e" value={s.expiry_at} />],
                  ['cust.monthlyFee', money(s.fee)],
                  ['cust.ip', s.ip_address],
                  ['cust.mac', s.mac_address],
                ].map(([label, value]) => ({ key: label, label: t(label), children: value || '—' }))}
              />
              <Space wrap style={{ marginTop: 12 }}>
                {open.length === 0 && s.expiry_at && s.status !== 'disabled' && customer.status !== 'free' && (
                  <Button type="primary" onClick={() => recharge(t('reseller.confirmRenew', { package: s.package, amount: money(s.fee) }), { service_id: s.id, expiry_at: s.expiry_at })}>
                    {t('reseller.renew')}
                  </Button>
                )}
                <Button onClick={() => setDrawer(s)}>{t('common.edit')}</Button>
                {s.username && <Button onClick={() => showPassword(s)}>{t('cust.showPassword')}</Button>}
              </Space>
            </Card>
          </Col>
        ))}
      </Row>

      <PaymentTable customerId={customer.id} />

      {drawer === 'edit' && <EditDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer?.id && <ServiceDrawer service={drawer} onClose={() => setDrawer(null)} />}
      {receipt && <ReceiptModal id={receipt} onClose={() => setReceipt(null)} />}
    </Space>
  )
}

function EditDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useOptions()
  if (!options) return null
  return (
    <FormDrawer
      title={`${t('common.edit')} — ${customer.name}`}
      initialValues={customer}
      onClose={onClose}
      onSubmit={async ({ nid_number, ...values }) => {
        const body = withNulls(values)
        if (nid_number) body.nid_number = nid_number // ফাঁকা = আগেরটাই
        const res = await api.put(`/reseller/customers/${customer.id}`, body)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <CustomerFields options={{ ...options, all_branches: false, branches: options.branches.filter((b) => b.id === customer.branch_id) }} customer={customer} office={false} />
    </FormDrawer>
  )
}

function ServiceDrawer({ service, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const login = service.connection_type === 'pppoe' || service.connection_type === 'hotspot'
  return (
    <FormDrawer
      title={`${t('common.edit')} — ${service.package}`}
      initialValues={service}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put(`/reseller/services/${service.id}`, withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      {login && (
        <>
          <Form.Item name="username" label={t('cust.username')} rules={[{ required: true, message: t('login.required') }]}>
            <Input maxLength={100} autoComplete="off" />
          </Form.Item>
          <Form.Item name="password" label={t('login.password')} extra={t('cust.keepPassword')}>
            <Input.Password maxLength={100} autoComplete="new-password" />
          </Form.Item>
        </>
      )}
      <Form.Item name="mac_address" label={t('cust.mac')}>
        <Input placeholder="AA:BB:CC:DD:EE:FF" />
      </Form.Item>
      <Typography.Text type="secondary">{t('reseller.packageHelp')}</Typography.Text>
    </FormDrawer>
  )
}
