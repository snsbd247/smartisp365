import { Fragment, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Alert, Button, Card, Checkbox, Col, Descriptions, Dropdown, Form, Input, Result, Row, Segmented, Skeleton, Space, Switch, Tabs, Typography } from 'antd'
import { BarChartOutlined, BarcodeOutlined, CreditCardOutlined, CustomerServiceOutlined, DownOutlined, EditOutlined, EllipsisOutlined, HddOutlined, HistoryOutlined, HomeOutlined, IdcardOutlined, LeftOutlined, LinkOutlined, PlusOutlined, PrinterOutlined, SnippetsOutlined, WifiOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import Section from '@/components/Section'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { money, num } from '@/utils/money'
import InvoiceTable from '../billing/InvoiceTable'
import ManualInvoiceDrawer from '../billing/ManualInvoiceDrawer'
import PaymentTable from '../billing/PaymentTable'
import StatementModal from '../billing/StatementModal'
import CustomerInventory from '../inventory/CustomerInventory'
import CustomerTickets from '../support/CustomerTickets'
import CustomerWork from '../support/CustomerWork'
import { SmsLogTable } from '../sms/SmsLogs'
import CustomerFormModal from './CustomerFormModal'
import CustomerVouchers from './CustomerVouchers'
import EditCustomerDrawer from './EditCustomerDrawer'
import { SendSmsModal } from './CustomerSms'
import FinalSettlement from './FinalSettlement'
import KycCard from './KycCard'
import { ActivityTable } from './profile/Activity'
import { mainService } from './profile/helpers'
import NoteDrawer from './profile/NoteDrawer'
import ProfileBar from './profile/ProfileBar'
import Summary from './profile/Summary'
import UsageTab from './profile/Usage'
import ServicesTab from './ServicesTab'
import './profile/profile.css'

// Studio → কাস্টমার ডিটেইলস (নকশা: docs/Smart_ISP_365_Customer_Details_Single_File.html)
export default function CustomerProfile() {
  const { id } = useParams()
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const { confirm } = useAction()
  const [params, setParams] = useSearchParams()
  const [drawer, setDrawer] = useState(null) // edit / portal / invoice / statement / settlement / form / sms / note
  const [serviceId, setServiceId] = useState(null) // একাধিক কানেকশনের কোনটার তথ্য দেখাচ্ছে
  const { data: customer, error } = useQuery({
    queryKey: ['studio', 'customer', id],
    queryFn: async () => (await api.get(`/studio/customers/${id}`)).data.data,
  })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} extra={<Button onClick={() => navigate('/studio/customers')}>{t('common.backHome')}</Button>} />
  if (!customer) return <Skeleton active />

  const manage = can('customers.manage')
  const seesBills = can('billing.view')
  const service = customer.services.find((s) => s.id === serviceId) ?? mainService(customer.services)
  const go = (key) => setParams(key === 'overview' ? {} : { tab: key }, { replace: true })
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
      .filter((s) => (s === 'free' && customer.status === 'hotspot' ? false : s === 'active' ? ['free', 'left'].includes(customer.status) : s !== customer.status))
      .map((s) => ({ key: s, label: t(`cust.makeStatus.${s}`), danger: s === 'left', onClick: () => changeStatus(s) })),
    {
      key: 'delete',
      label: t('common.delete'),
      danger: true,
      onClick: () =>
        confirm({
          title: t('cust.deleteTitle', { name: customer.name }),
          content: t('trash.note'),
          okText: t('common.delete'),
          request: () => api.delete(`/studio/customers/${id}`),
          onDone: () => navigate('/studio/customers', { replace: true }),
        }),
    },
  ]

  const more = [
    can('billing.manage') && { key: 'invoice', label: t('bill.manualInvoice'), onClick: () => setDrawer('invoice') },
    can('sms.send') && { key: 'sms', label: t('cust.sendSms'), onClick: () => setDrawer('sms') },
    ...(manage ? actions : []),
  ].filter(Boolean)

  const printItems = [
    seesBills && { key: 'statement', label: t('bill.statement'), onClick: () => setDrawer('statement') },
    seesBills && { key: 'settlement', label: t('cust.finalSettlement'), onClick: () => setDrawer('settlement') },
    { key: 'form', label: t('cust.form'), onClick: () => setDrawer('form') },
  ].filter(Boolean)

  // উপরের ট্যাব; কয়েকটার ভেতরে ছোট ট্যাব আছে (বিল, পেমেন্ট, লেজার)। URL এ ?tab= এ থাকে ভেতরের নামটা
  const tabs = [
    {
      key: 'overview',
      icon: <HomeOutlined />,
      label: t('cust.summary'),
      children: <Summary customer={customer} service={service} onService={setServiceId} onAction={(a) => (a === 'left' ? changeStatus('left') : setDrawer(a))} go={go} />,
    },
    { key: 'profile', icon: <IdcardOutlined />, label: t('cust.profileKyc'), children: <Overview customer={customer} /> },
    {
      key: 'services',
      icon: <WifiOutlined />,
      label: `${t('cust.connections')} (${num(customer.services.length)})`,
      children: <ServicesTab customer={customer} openNew={params.has('connect')} onOpened={() => setParams({ tab: 'services' }, { replace: true })} />,
    },
    (customer.status === 'hotspot' || customer.wifi_codes > 0) && { key: 'wifi', icon: <BarcodeOutlined />, label: `${t('hotspot.codes')} (${num(customer.wifi_codes)})`, children: <CustomerVouchers customerId={customer.id} /> },
    seesBills && {
      key: 'billing',
      icon: <CreditCardOutlined />,
      label: t('cust.billsPayments'),
      parts: [
        { key: 'invoices', label: t('menu.invoices'), children: <InvoiceTable customerId={customer.id} /> },
        { key: 'payments', label: t('bill.payments'), children: <PaymentTable customerId={customer.id} /> },
        { key: 'ledger', label: t('bill.ledger'), children: <Ledger customerId={customer.id} /> },
      ],
    },
    { key: 'usage', icon: <BarChartOutlined />, label: t('cust.usage'), children: <UsageTab services={customer.services} /> },
    {
      key: 'support',
      icon: <CustomerServiceOutlined />,
      label: t('menu.tickets'),
      parts: [
        can('tickets.view') && { key: 'tickets', label: t('menu.tickets'), children: <CustomerTickets customer={customer} /> },
        can('field.view') && { key: 'work', label: t('menu.workOrders'), children: <CustomerWork customer={customer} /> },
      ].filter(Boolean),
    },
    can('inventory.view') && { key: 'devices', icon: <HddOutlined />, label: t('inv.devicesTab'), children: <CustomerInventory customer={customer} /> },
    {
      key: 'history',
      icon: <HistoryOutlined />,
      label: t('cust.notesHistory'),
      parts: [
        { key: 'activity', label: t('cust.activity'), children: <ActivityTable customerId={customer.id} /> },
        { key: 'notes', label: t('cust.notes'), children: <Notes customer={customer} onAdd={manage && (() => setDrawer('note'))} /> },
        can('sms.view') && { key: 'sms', label: t('cust.smsLog'), children: <SmsLogTable customerId={customer.id} /> },
      ].filter(Boolean),
    },
  ].filter((x) => x && (!x.parts || x.parts.length > 0))
  const current = tabs.find((x) => x.key === tab || x.parts?.some((p) => p.key === tab)) ?? tabs[0]
  const part = current.parts && (current.parts.find((p) => p.key === tab) ?? current.parts[0])

  return (
    <>
      <PageHeader
        title={t('cust.details')}
        crumbs={[{ to: '/studio/customers', label: t('menu.customers') }]}
        extra={
          <Space wrap>
            <Button icon={<LeftOutlined />} onClick={() => navigate('/studio/customers')}>
              {t('cust.backToList')}
            </Button>
            {manage && (
              <Button type="primary" icon={<EditOutlined />} onClick={() => setDrawer('edit')}>
                {t('cust.editInfo')}
              </Button>
            )}
            <Dropdown menu={{ items: printItems }} trigger={['click']}>
              <Button icon={<PrinterOutlined />}>
                {t('common.print')} <DownOutlined style={{ fontSize: 10 }} />
              </Button>
            </Dropdown>
            {more.length > 0 && (
              <Dropdown menu={{ items: more }} trigger={['click']}>
                <Button icon={<EllipsisOutlined />}>
                  {t('cust.more')} <DownOutlined style={{ fontSize: 10 }} />
                </Button>
              </Dropdown>
            )}
          </Space>
        }
      />
      <ProfileBar customer={customer} service={service} />
      {seesBills && customer.status === 'left' && (
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 14 }}
          title={t('cust.leftNotice')}
          action={
            <Button size="small" type="primary" onClick={() => setDrawer('settlement')}>
              {t('cust.finalSettlement')}
            </Button>
          }
        />
      )}
      <Tabs className="big-tabs" activeKey={current.key} items={tabs.map(({ key, icon, label }) => ({ key, icon, label }))} onChange={(key) => go(tabs.find((x) => x.key === key).parts?.[0].key ?? key)} />
      {current.parts?.length > 1 && <Segmented className="part-tabs" value={part.key} onChange={go} options={current.parts.map((p) => ({ value: p.key, label: p.label }))} />}
      <Fragment key={part?.key ?? current.key}>{(part ?? current).children}</Fragment>
      {drawer === 'edit' && <EditCustomerDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'portal' && <PortalDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'invoice' && <ManualInvoiceDrawer customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'statement' && <StatementModal customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'settlement' && <FinalSettlement customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'form' && <CustomerFormModal customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'sms' && <SendSmsModal customer={customer} onClose={() => setDrawer(null)} />}
      {drawer === 'note' && <NoteDrawer customerId={customer.id} onClose={() => setDrawer(null)} />}
    </>
  )
}

function Notes({ customer, onAdd }) {
  const { t } = useTranslation()
  return (
    <Section
      icon={<SnippetsOutlined />}
      title={t('cust.notes')}
      extra={
        onAdd && (
          <Button type="primary" size="small" icon={<PlusOutlined />} onClick={onAdd}>
            {t('cust.addNote')}
          </Button>
        )
      }
    >
      {customer.notes ? <div className="cd-note full">{customer.notes}</div> : <div className="cd-none">{t('cust.noNotes')}</div>}
    </Section>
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
    ['cust.portal', t(!customer.portal_enabled ? 'cust.portalNotSet' : customer.has_portal_password ? 'cust.portalOwn' : 'cust.portalMobile')],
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
      {customer.has_portal_password && (
        <Form.Item name="use_mobile" valuePropName="checked">
          <Checkbox>{t('cust.portalUseMobile', { mobile: customer.mobile })}</Checkbox>
        </Form.Item>
      )}
    </FormDrawer>
  )
}
