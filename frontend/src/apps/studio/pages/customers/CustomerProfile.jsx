import { useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Alert, Button, Card, Col, Descriptions, Dropdown, Form, Input, Result, Row, Skeleton, Space, Statistic, Switch, Tabs, Typography } from 'antd'
import { DownOutlined, EditOutlined, LinkOutlined, MessageOutlined, PrinterOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import CollectButton from '../billing/CollectButton'
import InvoiceTable from '../billing/InvoiceTable'
import ManualInvoiceDrawer from '../billing/ManualInvoiceDrawer'
import PaymentTable from '../billing/PaymentTable'
import StatementModal from '../billing/StatementModal'
import CustomerInventory from '../inventory/CustomerInventory'
import CustomerTickets from '../support/CustomerTickets'
import CustomerWork from '../support/CustomerWork'
import { SmsLogTable } from '../sms/SmsLogs'
import CustomerFields from './CustomerFields'
import CustomerFormModal from './CustomerFormModal'
import { MobileVerify, SendSmsModal } from './CustomerSms'
import FinalSettlement from './FinalSettlement'
import KycCard from './KycCard'
import ServicesTab from './ServicesTab'

// Studio → কাস্টমার প্রোফাইল: তথ্য, কানেকশন, বিল, পেমেন্ট, লেজার
export default function CustomerProfile() {
  const { id } = useParams()
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const { confirm } = useAction()
  const [params, setParams] = useSearchParams()
  const [drawer, setDrawer] = useState(null) // edit / portal / invoice / statement / form / sms
  const { data: customer, error } = useQuery({
    queryKey: ['studio', 'customer', id],
    queryFn: async () => (await api.get(`/studio/customers/${id}`)).data.data,
  })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} extra={<Button onClick={() => navigate('/studio/customers')}>{t('common.backHome')}</Button>} />
  if (!customer) return <Skeleton active />

  const manage = can('customers.manage')
  const seesBills = can('billing.view')
  const tab = params.get('tab') || (params.has('connect') ? 'services' : 'overview')
  const changeStatus = (status) =>
    confirm({
      title: t(`cust.statusConfirm.${status}`, { name: customer.name }),
      content: t(`cust.statusHelp.${status}`),
      danger: status === 'left',
      request: () => api.put(`/studio/customers/${id}/status`, { status }),
    })

  const actions = [
    { key: 'portal', label: t('cust.portal'), onClick: () => setDrawer('portal') },
    ...['active', 'free', 'left']
      .filter((s) => (s === 'active' ? ['free', 'left'].includes(customer.status) : s !== customer.status))
      .map((s) => ({ key: s, label: t(`cust.makeStatus.${s}`), danger: s === 'left', onClick: () => changeStatus(s) })),
    {
      key: 'delete',
      label: t('common.delete'),
      danger: true,
      onClick: () =>
        confirm({
          title: t('cust.deleteTitle', { name: customer.name }),
          content: t('common.cannotUndo'),
          okText: t('common.delete'),
          request: () => api.delete(`/studio/customers/${id}`),
          onDone: () => navigate('/studio/customers', { replace: true }),
        }),
    },
  ]

  const printItems = [
    seesBills && { key: 'statement', label: t('bill.statement'), onClick: () => setDrawer('statement') },
    seesBills && { key: 'settlement', label: t('cust.finalSettlement'), onClick: () => setDrawer('settlement') },
    { key: 'form', label: t('cust.form'), onClick: () => setDrawer('form') },
  ].filter(Boolean)

  const items = [
    { key: 'overview', label: t('cust.overview'), children: <Overview customer={customer} /> },
    {
      key: 'services',
      label: `${t('cust.connections')} (${customer.services.length})`,
      children: <ServicesTab customer={customer} openNew={params.has('connect')} onOpened={() => setParams({ tab: 'services' }, { replace: true })} />,
    },
    seesBills && { key: 'invoices', label: t('menu.invoices'), children: <InvoiceTable customerId={customer.id} /> },
    seesBills && { key: 'payments', label: t('bill.payments'), children: <PaymentTable customerId={customer.id} /> },
    seesBills && { key: 'ledger', label: t('bill.ledger'), children: <Ledger customerId={customer.id} /> },
    can('tickets.view') && { key: 'tickets', label: t('menu.tickets'), children: <CustomerTickets customer={customer} /> },
    can('field.view') && { key: 'work', label: t('menu.workOrders'), children: <CustomerWork customer={customer} /> },
    can('inventory.view') && { key: 'devices', label: t('inv.devicesTab'), children: <CustomerInventory customer={customer} /> },
    can('sms.view') && { key: 'sms', label: 'SMS', children: <SmsLogTable customerId={customer.id} /> },
  ].filter(Boolean)

  return (
    <>
      <Card style={{ marginBottom: 16 }} styles={{ body: { padding: 16 } }}>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center' }}>
          <div style={{ flex: '1 1 260px' }}>
            <Space wrap>
              <Typography.Title level={4} style={{ margin: 0 }}>
                {customer.name}
              </Typography.Title>
              <StatusTag status={customer.status} />
            </Space>
            <div>
              {customer.code} · <a href={`tel:${customer.mobile}`}>{customer.mobile}</a> <MobileVerify customer={customer} />
            </div>
          </div>
          <Statistic title={t(customer.balance < 0 ? 'bill.advance' : 'bill.due')} valueRender={() => <Balance value={customer.balance} strong />} />
          <Space wrap>
            <CollectButton customer={customer} type="primary" />
            {can('billing.manage') && <Button onClick={() => setDrawer('invoice')}>{t('bill.manualInvoice')}</Button>}
            {can('sms.send') && (
              <Button icon={<MessageOutlined />} onClick={() => setDrawer('sms')}>
                SMS
              </Button>
            )}
            <Dropdown menu={{ items: printItems }} trigger={['click']}>
              <Button icon={<PrinterOutlined />}>
                {t('common.print_pdf')} <DownOutlined />
              </Button>
            </Dropdown>
            {manage && (
              <Button icon={<EditOutlined />} onClick={() => setDrawer('edit')}>
                {t('common.edit')}
              </Button>
            )}
            {manage && (
              <Dropdown menu={{ items: actions }} trigger={['click']}>
                <Button>
                  {t('cust.more')} <DownOutlined />
                </Button>
              </Dropdown>
            )}
          </Space>
        </div>
      </Card>
      {seesBills && customer.status === 'left' && (
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
          title={t('cust.leftNotice')}
          action={
            <Button size="small" type="primary" onClick={() => setDrawer('settlement')}>
              {t('cust.finalSettlement')}
            </Button>
          }
        />
      )}
      <Tabs activeKey={tab} items={items} destroyOnHidden onChange={(key) => setParams(key === 'overview' ? {} : { tab: key }, { replace: true })} />
      {drawer === 'edit' && <EditDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'portal' && <PortalDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'invoice' && <ManualInvoiceDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'statement' && <StatementModal customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'settlement' && <FinalSettlement customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'form' && <CustomerFormModal customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'sms' && <SendSmsModal customer={customer} onClose={() => setDrawer(null)} />}
    </>
  )
}

function Overview({ customer }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const rows = [
    ['cust.fatherName', customer.father_name],
    ['cust.altMobile', customer.alt_mobile],
    ['profile.email', customer.email],
    ['cust.dob', customer.dob && <DateText value={customer.dob} withTime={false} />],
    ['portal.address', customer.address],
    ['cust.area', [customer.area, customer.zone, customer.branch].filter(Boolean).join(', ')],
    [
      'cust.gps',
      customer.lat && (
        <a href={`https://www.google.com/maps?q=${customer.lat},${customer.lng}`} target="_blank" rel="noreferrer">
          {customer.lat}, {customer.lng} <LinkOutlined />
        </a>
      ),
    ],
    ['cust.connectionDate', customer.connection_date && <DateText value={customer.connection_date} withTime={false} />],
    ['menu.resellers', customer.reseller],
    ['cust.referrer', customer.referrer],
    ['cust.portal', t(customer.portal_enabled && customer.has_portal_password ? 'profile.on' : 'cust.portalNotSet')],
    ['cust.notes', customer.notes && <span style={{ whiteSpace: 'pre-wrap' }}>{customer.notes}</span>],
  ]
  return (
    <Row gutter={[16, 16]}>
      <Col xs={24} lg={can('kyc.view') ? 14 : 24}>
        <Card title={t('cust.info')}>
          <Descriptions column={1} size="small" items={rows.map(([label, value]) => ({ key: label, label: t(label), children: value || '—' }))} />
        </Card>
      </Col>
      {can('kyc.view') && (
        <Col xs={24} lg={10}>
          <KycCard customer={customer} />
        </Col>
      )}
    </Row>
  )
}

function Ledger({ customerId }) {
  const { t } = useTranslation()
  const amount = (value) => (value ? money(value) : '')
  return (
    <DataTable
      url={`/studio/customers/${customerId}/ledger`}
      queryKey={['studio', 'ledger', customerId]}
      columns={[
        { title: t('audit.time'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
        { title: t('bill.description'), dataIndex: 'note' },
        { title: t('bill.debit'), dataIndex: 'debit', align: 'right', render: amount },
        { title: t('bill.credit'), dataIndex: 'credit', align: 'right', render: amount },
        { title: t('bill.balance'), dataIndex: 'balance_after', align: 'right', render: (v) => <Balance value={v} /> },
      ]}
    />
  )
}

function EditDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  if (!options) return null

  async function submit({ nid_number, ...values }) {
    const body = withNulls(values)
    if (nid_number) body.nid_number = nid_number // ফাঁকা = আগেরটাই
    const res = await api.put(`/studio/customers/${customer.id}`, body)
    queryClient.invalidateQueries()
    return { data: { message: res.data.message || t('cust.saved') } }
  }

  return (
    <FormDrawer title={`${t('common.edit')} — ${customer.name}`} initialValues={customer} onSubmit={submit} onClose={onClose}>
      <CustomerFields options={options} customer={customer} />
    </FormDrawer>
  )
}

function PortalDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('cust.portal')}
      initialValues={{ portal_enabled: customer.portal_enabled }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put(`/studio/customers/${customer.id}/portal`, withNulls(values))
        queryClient.invalidateQueries({ queryKey: ['studio', 'customer'] })
        return res
      }}
    >
      <Typography.Paragraph type="secondary">{t('cust.portalHelp', { code: customer.code, mobile: customer.mobile })}</Typography.Paragraph>
      <Form.Item name="portal_enabled" label={t('cust.portalEnabled')} valuePropName="checked">
        <Switch />
      </Form.Item>
      <Form.Item
        name="password"
        label={t('profile.newPassword')}
        extra={customer.has_portal_password && t('cust.keepPassword')}
        rules={[{ min: 6, message: t('profile.passwordMin', { min: 6 }) }]}
      >
        <Input.Password autoComplete="new-password" />
      </Form.Item>
    </FormDrawer>
  )
}
