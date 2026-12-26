import { useState } from 'react'
import { Alert, App, Button, Card, Col, DatePicker, Descriptions, Drawer, Empty, Form, Input, InputNumber, Result, Row, Select, Skeleton, Space, Statistic, Switch, Table, Tabs, Tag, Typography } from 'antd'
import { CalendarOutlined, DeleteOutlined, DollarOutlined, EditOutlined, PlusOutlined, PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import ReasonDrawer from '../billing/ReasonDrawer'
import { ChallanPrint, DedicatedStatement, InvoicePrint } from './DedicatedPrints'
import { AccDrawer, AmountField, NoteField, Sub } from './shared'
import { noFuture, today, useAccountOptions } from './utils'

const BASE = '/studio/accounts/dedicated'
const METHODS = ['cash', 'bank', 'bkash', 'nagad']
const linkLabel = (l, t) => (l.mbps ? t('acc.linkRate', { mbps: l.mbps, rate: money(l.rate) }) : t('acc.linkFixed'))

// লিংকের ঘরগুলো: Mbps দিলে রেট প্রতি Mbps, না দিলে মাসে মোট
function LinkFields({ prefix = [], withEnd }) {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <>
      <Form.Item name={[...prefix, 'name']} label={t('acc.linkName')} rules={required}>
        <Input maxLength={150} placeholder={t('acc.linkNameHint')} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name={[...prefix, 'mbps']} label="Mbps" extra={t('acc.mbpsHelp')}>
            <InputNumber min={0.01} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name={[...prefix, 'rate']} label={t('acc.rate')} extra={t('acc.rateHelp')} rules={required}>
            <InputNumber min={0} precision={2} prefix="৳" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Row gutter={12}>
        <Col span={12}>
          <DateField name={[...prefix, 'start_date']} label={t('acc.startDate')} allowClear={false} rules={required} />
        </Col>
        {withEnd && (
          <Col span={12}>
            <DateField name={[...prefix, 'end_date']} label={t('acc.endDate')} extra={t('acc.endDateHelp')} />
          </Col>
        )}
      </Row>
    </>
  )
}

function ClientDrawer({ client, onCreated, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  const editing = !!client
  return (
    <AccDrawer
      title={t(editing ? 'acc.editClient' : 'acc.newClient')}
      size={560}
      initialValues={editing ? client : { vat_rate: 5, vat_included: false, ait_rate: 0, due_days: 15, links: [{ start_date: today() }] }}
      onClose={onClose}
      onSubmit={async (v) => {
        const res = await (editing ? api.put(`${BASE}/clients/${client.id}`, v) : api.post(`${BASE}/clients`, v))
        if (!editing) onCreated(res.data.data.id)
        return res
      }}
    >
      <Form.Item name="name" label={t('acc.clientName')} rules={[{ required: true, message: t('login.required') }]}>
        <Input maxLength={150} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="contact_person" label={t('acc.contactPerson')}>
            <Input maxLength={100} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="mobile" label={t('login.mobile')}>
            <Input maxLength={20} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="email" label={t('profile.email')} rules={[{ type: 'email', message: t('acc.badEmail') }]}>
            <Input maxLength={100} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="bin" label="BIN">
            <Input maxLength={30} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="address" label={t('portal.address')}>
        <Input maxLength={255} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={8}>
          <Form.Item name="vat_rate" label={t('acc.vatRate')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={0} max={50} suffix="%" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={8}>
          <Form.Item name="ait_rate" label={t('acc.aitRate')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={0} max={50} suffix="%" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={8}>
          <Form.Item name="due_days" label={t('acc.dueDays')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={0} max={180} precision={0} suffix={t('acc.daysCol')} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Typography.Paragraph type="secondary" style={{ marginTop: -8 }}>
        {t('acc.aitHelp')}
      </Typography.Paragraph>
      <Form.Item name="vat_included" label={t('acc.vatIncluded')} extra={t('acc.vatIncludedHelp')} valuePropName="checked">
        <Switch checkedChildren={t('common.yes')} unCheckedChildren={t('common.no')} />
      </Form.Item>
      {options?.branches?.length > 0 && (
        <Form.Item name="branch_id" label={t('profile.branch')}>
          <Select allowClear placeholder={t('common.allBranches')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
        </Form.Item>
      )}
      {!editing && (
        <>
          <Typography.Title level={5}>{t('acc.links')}</Typography.Title>
          <Form.List name="links">
            {(fields, { add, remove }) => (
              <>
                {fields.map((field) => (
                  <Card
                    key={field.key}
                    size="small"
                    style={{ marginBottom: 12 }}
                    title={`${t('acc.link')} ${field.name + 1}`}
                    extra={<Button type="text" danger size="small" icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(field.name)} />}
                  >
                    <LinkFields prefix={[field.name]} />
                  </Card>
                ))}
                <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({ start_date: today() })} style={{ marginBottom: 16 }}>
                  {t('acc.addLink')}
                </Button>
              </>
            )}
          </Form.List>
          <AmountField name="opening_due" label={t('acc.openingDue')} extra={t('acc.openingDueHelp')} required={false} min={0} />
        </>
      )}
      <NoteField />
      {editing && (
        <Form.Item name="status" label={t('common.status')} extra={t('acc.closeClientHelp')}>
          <Select options={['active', 'closed'].map((value) => ({ value, label: t(`status.${value}`) }))} />
        </Form.Item>
      )}
    </AccDrawer>
  )
}

function LinkDrawer({ client, link, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={t(link ? 'acc.editLink' : 'acc.addLink')}
      initialValues={link ?? { start_date: today() }}
      onClose={onClose}
      onSubmit={(v) => (link ? api.put(`${BASE}/clients/${client.id}/links/${link.id}`, v) : api.post(`${BASE}/clients/${client.id}/links`, v))}
    >
      {link?.billed && <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('acc.linkBilledHelp')} />}
      <LinkFields withEnd />
      <NoteField max={255} />
    </AccDrawer>
  )
}

function PaymentDrawer({ client, onClose }) {
  const { t } = useTranslation()
  const [initialValues] = useState(() => {
    // উৎসে কর কাটলে: VAT ছাড়া দামের উপর হিসাব করে প্রস্তাব, পরে বদলানো যায়
    const due = Math.max(0, client.balance)
    const ait = client.ait_rate > 0 ? Math.round((due / (1 + client.vat_rate / 100)) * client.ait_rate) / 100 : undefined
    return { method: 'bank', date: today(), amount: due ? Math.round((due - (ait ?? 0)) * 100) / 100 : undefined, ait }
  })
  return (
    <AccDrawer title={t('acc.takePayment', { name: client.name })} submitText={t('bill.collectSubmit')} initialValues={initialValues} onClose={onClose} onSubmit={(v) => api.post(`${BASE}/clients/${client.id}/payments`, v)}>
      <Descriptions size="small" column={1} style={{ marginBottom: 16 }} items={[{ key: 'b', label: t('acc.allDue'), children: <Balance value={client.balance} strong /> }]} />
      <AmountField label={t('acc.receivedAmount')} large />
      <AmountField name="ait" label={t('acc.ait')} extra={t('acc.aitPaymentHelp')} required={false} min={0} />
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="method" label={t('bill.method')}>
            <Select options={METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <DateField name="date" label={t('bill.paidAt')} allowClear={false} disabledDate={noFuture} rules={[{ required: true, message: t('login.required') }]} />
        </Col>
      </Row>
      <MoneyAccountField label={t('acc.toAccount')} />
      <Form.Item name="reference" label={t('bill.bankReference')}>
        <Input maxLength={100} />
      </Form.Item>
      <NoteField />
    </AccDrawer>
  )
}

function ManualBillDrawer({ client, onClose }) {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <AccDrawer title={t('acc.otherBill', { name: client.name })} size={560} initialValues={{ items: [{}] }} onClose={onClose} onSubmit={(v) => api.post(`${BASE}/clients/${client.id}/invoices`, v)}>
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.otherBillHelp', { rate: client.vat_rate })}
      </Typography.Paragraph>
      <Form.List name="items">
        {(fields, { add, remove }) => (
          <>
            {fields.map((field) => (
              <Row key={field.key} gutter={8}>
                <Col flex="auto">
                  <Form.Item name={[field.name, 'description']} rules={required} style={{ marginBottom: 12 }}>
                    <Input maxLength={200} placeholder={t('bill.description')} />
                  </Form.Item>
                </Col>
                <Col flex="150px">
                  <Form.Item name={[field.name, 'amount']} rules={required} style={{ marginBottom: 12 }}>
                    <InputNumber min={0.01} precision={2} prefix="৳" style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                {fields.length > 1 && (
                  <Col flex="none">
                    <Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(field.name)} />
                  </Col>
                )}
              </Row>
            ))}
            <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({})} style={{ marginBottom: 16 }}>
              {t('bill.addItem')}
            </Button>
          </>
        )}
      </Form.List>
      <AmountField name="discount" label={t('bill.discount')} required={false} min={0} />
      <NoteField />
    </AccDrawer>
  )
}

// কোন মাসে কার কত বিল হবে আগে দেখে, বাছাই করে তৈরি
function GenerateDrawer({ onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [month, setMonth] = useState(() => dayjs().subtract(1, 'month').startOf('month'))
  const [picked, setPicked] = useState(null) // null = যাদের বিল হয়নি সবাই
  const [saving, setSaving] = useState(false)
  const key = month.format('YYYY-MM')
  const { data, isFetching, error } = useQuery({ queryKey: ['studio', 'dedicated-preview', key], queryFn: async () => (await api.get(`${BASE}/preview`, { params: { month: key } })).data.data })
  const open = (data ?? []).filter((r) => !r.done)
  const ids = picked ?? open.map((r) => r.id)
  const total = open.filter((r) => ids.includes(r.id)).reduce((sum, r) => sum + r.amount, 0)

  async function generate() {
    setSaving(true)
    try {
      const res = await api.post(`${BASE}/generate`, { month: key, client_ids: ids })
      message.success(res.data.message)
      queryClient.invalidateQueries()
      onClose()
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Drawer
      open
      size={720}
      title={t('acc.generate')}
      onClose={onClose}
      footer={
        <Space style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <span>
            {t('acc.beforeVat')}: <strong>{money(total)}</strong>
          </span>
          <Button onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="primary" loading={saving} disabled={!ids.length || isFetching} onClick={generate}>
            {t('acc.generateN', { n: ids.length })}
          </Button>
        </Space>
      }
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.generateHelp')}
      </Typography.Paragraph>
      <DatePicker
        picker="month"
        format="MM-YYYY"
        allowClear={false}
        value={month}
        disabledDate={(d) => d.isAfter(dayjs(), 'month')}
        onChange={(d) => {
          setMonth(d.startOf('month'))
          setPicked(null)
        }}
        style={{ marginBottom: 16 }}
      />
      {error ? (
        <Result status="warning" title={apiErrorMessage(error)} />
      ) : (
        <Table
          rowKey="id"
          size="small"
          loading={isFetching}
          dataSource={data}
          pagination={false}
          rowSelection={{ selectedRowKeys: ids, onChange: setPicked, getCheckboxProps: (r) => ({ disabled: r.done }) }}
          columns={[
            {
              title: t('acc.clientName'),
              dataIndex: 'name',
              render: (v, r) => (
                <>
                  {v} {r.done && <Tag color="success">{t('acc.alreadyBilled')}</Tag>}
                  {r.items.map((item, i) => (
                    <Sub key={i}>
                      {item.description}: {money(item.amount)}
                    </Sub>
                  ))}
                </>
              ),
            },
            { title: 'VAT', key: 'vat', render: (_, r) => (r.vat_rate > 0 ? `${r.vat_rate}% ${t(r.vat_included ? 'acc.inside' : 'acc.extra')}` : '—') },
            { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          ]}
        />
      )}
    </Drawer>
  )
}

function LinksTab({ client, manage, onEdit }) {
  const { t } = useTranslation()
  const { confirm } = useAction()
  return (
    <>
      {manage && client.status === 'active' && (
        <Button type="primary" icon={<PlusOutlined />} style={{ marginBottom: 12 }} onClick={() => onEdit(null)}>
          {t('acc.addLink')}
        </Button>
      )}
      <Table
        rowKey="id"
        size="small"
        pagination={false}
        dataSource={client.links}
        scroll={{ x: 'max-content' }}
        columns={[
          { title: t('acc.link'), dataIndex: 'name', render: (v, l) => <>{v}<Sub>{[linkLabel(l, t), l.note].filter(Boolean).join(' · ')}</Sub></> },
          { title: t('acc.monthlyBill'), dataIndex: 'monthly', align: 'right', render: money },
          { title: t('acc.startDate'), dataIndex: 'start_date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('acc.endDate'), dataIndex: 'end_date', render: (v) => (v ? <DateText value={v} withTime={false} /> : <Tag color="success">{t('acc.running')}</Tag>) },
          manage && {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, l) => (
              <Space size={0}>
                <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => onEdit(l)} />
                {!l.billed && (
                  <Button
                    type="text"
                    danger
                    icon={<DeleteOutlined />}
                    aria-label={t('common.delete')}
                    onClick={() => confirm({ title: t('acc.deleteLink', { name: l.name }), okText: t('common.delete'), request: () => api.delete(`${BASE}/clients/${client.id}/links/${l.id}`) })}
                  />
                )}
              </Space>
            ),
          },
        ].filter(Boolean)}
      />
    </>
  )
}

function ClientView({ id, start = null, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(start) // { type, ... }; start = তালিকা থেকে সরাসরি
  const { data: c, error } = useQuery({ queryKey: ['studio', 'dedicated-client', id], queryFn: async () => (await api.get(`${BASE}/clients/${id}`)).data.data })
  const manage = can('accounts.manage')
  const close = () => setAction(null)
  return (
    <Drawer
      open
      size={920}
      title={c ? <Space>{c.name}<StatusTag status={c.status} /></Space> : t('menu.dedicated')}
      onClose={onClose}
      extra={
        c && (
          <Space wrap>
            {manage && (
              <Button type="primary" icon={<DollarOutlined />} onClick={() => setAction({ type: 'pay' })}>
                {t('bill.collect')}
              </Button>
            )}
            {manage && c.status === 'active' && <Button onClick={() => setAction({ type: 'bill' })}>{t('bill.manualInvoice')}</Button>}
            <Button icon={<PrinterOutlined />} onClick={() => setAction({ type: 'statement' })}>
              {t('bill.statement')}
            </Button>
            {manage && <Button icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setAction({ type: 'edit' })} />}
          </Space>
        )
      }
    >
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!c && !error && <Skeleton active />}
      {c && (
        <>
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 32, marginBottom: 16 }}>
            <Statistic title={t(c.balance < 0 ? 'bill.advance' : 'bill.due')} valueRender={() => <Balance value={c.balance} strong />} />
            <Statistic title={t('acc.monthlyBill')} value={money(c.monthly)} />
            <Statistic title={t('acc.runningMbps')} value={c.mbps || '—'} />
          </div>
          <Descriptions
            size="small"
            column={{ xs: 1, md: 2 }}
            style={{ marginBottom: 8 }}
            items={[
              c.contact_person && { key: 'c', label: t('acc.contactPerson'), children: c.contact_person },
              c.mobile && { key: 'm', label: t('login.mobile'), children: <a href={`tel:${c.mobile}`}>{c.mobile}</a> },
              c.email && { key: 'e', label: t('profile.email'), children: c.email },
              c.bin && { key: 'b', label: 'BIN', children: c.bin },
              c.address && { key: 'a', label: t('portal.address'), children: c.address },
              { key: 'v', label: 'VAT', children: c.vat_rate > 0 ? `${c.vat_rate}% (${t(c.vat_included ? 'acc.inside' : 'acc.extra')})` : '—' },
              c.ait_rate > 0 && { key: 'ai', label: t('acc.aitRate'), children: `${c.ait_rate}%` },
              { key: 'd', label: t('acc.dueDays'), children: `${c.due_days} ${t('acc.daysCol')}` },
              c.branch && { key: 'br', label: t('profile.branch'), children: c.branch },
              c.note && { key: 'n', label: t('inv.note'), children: c.note, span: 'filled' },
            ].filter(Boolean)}
          />
          <Tabs
            items={[
              { key: 'links', label: `${t('acc.links')} (${c.links.length})`, children: <LinksTab client={c} manage={manage} onEdit={(link) => setAction({ type: 'link', link })} /> },
              {
                key: 'invoices',
                label: `${t('menu.invoices')} (${c.invoices.length})`,
                children: (
                  <Table
                    rowKey="id"
                    size="small"
                    dataSource={c.invoices}
                    pagination={{ pageSize: 12, hideOnSinglePage: true }}
                    scroll={{ x: 'max-content' }}
                    columns={[
                      {
                        title: t('bill.invoiceNo'),
                        dataIndex: 'number',
                        render: (v, i) => (
                          <>
                            <Button type="link" style={{ padding: 0, height: 'auto' }} onClick={() => setAction({ type: 'invoice', invoice: i })}>
                              {v}
                            </Button>
                            <Sub>{['auto', 'month'].includes(i.generated_by) ? dayjs(i.period_start).format('MM-YYYY') : i.items[0]?.description}</Sub>
                          </>
                        ),
                      },
                      { title: t('bill.invoiceDate'), dataIndex: 'issue_date', render: (v) => <DateText value={v} withTime={false} /> },
                      {
                        title: t('bill.dueDate'),
                        dataIndex: 'due_date',
                        render: (v, i) => (
                          <>
                            <DateText value={v} withTime={false} />
                            {i.due > 0 && dayjs(v).isBefore(dayjs(), 'day') && <Sub><Typography.Text type="danger" style={{ fontSize: 12 }}>{t('bill.overdue')}</Typography.Text></Sub>}
                          </>
                        ),
                      },
                      { title: t('bill.total'), dataIndex: 'total', align: 'right', render: (v, i) => <>{money(v)}{i.vat > 0 && <Sub>VAT {money(i.vat)}</Sub>}</> },
                      { title: t('bill.due'), dataIndex: 'due', align: 'right', render: (v) => (v > 0 ? <strong>{money(v)}</strong> : '—') },
                      { title: t('common.status'), dataIndex: 'status', render: (v, i) => <><StatusTag status={v} /><Sub>{i.challan_no && `${t('acc.challan')} ${i.challan_no}`}</Sub><Sub>{i.cancel_reason}</Sub></> },
                      {
                        title: '',
                        key: 'a',
                        align: 'right',
                        render: (_, i) =>
                          manage &&
                          i.status !== 'cancelled' &&
                          !i.paid && (
                            <Button size="small" type="text" danger onClick={() => setAction({ type: 'cancel', invoice: i })}>
                              {t('acc.cancelRow')}
                            </Button>
                          ),
                      },
                    ]}
                  />
                ),
              },
              {
                key: 'payments',
                label: `${t('bill.payments')} (${c.payments.length})`,
                children: (
                  <Table
                    rowKey="id"
                    size="small"
                    dataSource={c.payments}
                    pagination={{ pageSize: 12, hideOnSinglePage: true }}
                    scroll={{ x: 'max-content' }}
                    columns={[
                      { title: t('bill.receiptNo'), dataIndex: 'receipt_no', render: (v, p) => <>{v}<Sub><DateText value={p.date} withTime={false} /></Sub></> },
                      { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v, p) => <><strong>{money(v)}</strong>{p.ait > 0 && <Sub>AIT {money(p.ait)}</Sub>}</> },
                      { title: t('bill.method'), dataIndex: 'method', render: (v, p) => <>{t(`bill.methods.${v}`, v)}<Sub>{[p.money, p.reference].filter(Boolean).join(' · ')}</Sub></> },
                      { title: t('acc.preparedBy'), dataIndex: 'by', render: (v) => v || '—' },
                      { title: t('common.status'), dataIndex: 'status', render: (v, p) => <><StatusTag status={v === 'valid' ? 'verified' : v} label={v === 'valid' ? t('bill.paymentStatus.verified') : undefined} /><Sub>{p.void_reason}</Sub></> },
                      {
                        title: '',
                        key: 'a',
                        align: 'right',
                        render: (_, p) =>
                          manage &&
                          p.status === 'valid' && (
                            <Button size="small" type="text" danger onClick={() => setAction({ type: 'void', payment: p })}>
                              {t('acc.cancelRow')}
                            </Button>
                          ),
                      },
                    ]}
                  />
                ),
              },
            ]}
          />
        </>
      )}
      {c && action?.type === 'pay' && <PaymentDrawer client={c} onClose={close} />}
      {c && action?.type === 'bill' && <ManualBillDrawer client={c} onClose={close} />}
      {c && action?.type === 'edit' && <ClientDrawer client={c} onClose={close} />}
      {action?.type === 'link' && <LinkDrawer client={c} link={action.link} onClose={close} />}
      {c && action?.type === 'statement' && <DedicatedStatement client={c} onClose={close} />}
      {action?.type === 'invoice' && <InvoicePrint id={action.invoice.id} onChallan={(invoice) => setAction({ type: 'challan', invoice })} onClose={close} />}
      {action?.type === 'challan' && <ChallanPrint id={action.invoice.id} onClose={() => setAction({ type: 'invoice', invoice: action.invoice })} />}
      {action?.type === 'cancel' && (
        <ReasonDrawer
          title={`${t('bill.cancelInvoice')} — ${action.invoice.number}`}
          help={t('bill.cancelHelp', { due: money(action.invoice.due) })}
          request={(v) => api.post(`${BASE}/invoices/${action.invoice.id}/cancel`, v)}
          onClose={close}
        />
      )}
      {action?.type === 'void' && (
        <ReasonDrawer
          title={`${t('bill.voidPayment')} — ${action.payment.receipt_no}`}
          help={t('acc.voidDedicatedHelp', { amount: money(action.payment.amount) })}
          request={(v) => api.post(`${BASE}/payments/${action.payment.id}/void`, v)}
          onClose={close}
        />
      )}
    </Drawer>
  )
}

// Studio → অ্যাকাউন্টস → ডেডিকেটেড ক্লায়েন্ট: লিংক (Mbps × রেট), মাসিক বিল, পেমেন্ট, VAT/AIT, মূসক-৬.৩
export default function Dedicated() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [filters, setFilters, view] = useFilters('dedicated', { status: 'active' })
  const [drawer, setDrawer] = useState(null) // new / generate
  const [viewing, setViewing] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const { data, error, isFetching } = useQuery({
    queryKey: ['studio', 'dedicated-clients', filters],
    queryFn: async () => (await api.get(`${BASE}/clients`, { params: { filter: filters } })).data,
    placeholderData: (previous) => previous,
  })
  const meta = data?.meta
  const manage = can('accounts.manage')

  return (
    <>
      <PageHeader
        title={t('menu.dedicated')}
        extra={
          manage && (
            <Space wrap>
              <Button icon={<CalendarOutlined />} onClick={() => setDrawer('generate')}>
                {t('acc.generate')}
              </Button>
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setDrawer('new')}>
                {t('acc.newClient')}
              </Button>
            </Space>
          )
        }
      />
      <Row gutter={[12, 12]} style={{ marginBottom: 16 }}>
        {[
          ['acc.monthlyTotal', money(meta?.monthly)],
          ['acc.allDue', <Balance key="b" value={meta?.balance} />],
          ['bill.overdue', <Typography.Text key="o" type={meta?.overdue > 0 ? 'danger' : undefined} style={{ fontSize: 'inherit' }}>{money(meta?.overdue)}</Typography.Text>],
        ].map(([label, value]) => (
          <Col key={label} xs={24} sm={8}>
            <Card size="small">
              <Statistic title={t(label)} valueRender={() => <span style={{ fontSize: 20 }}>{value}</span>} />
            </Card>
          </Col>
        ))}
      </Row>
      <Card styles={{ body: { padding: 16 } }}>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>
          <Input.Search allowClear placeholder={t('acc.searchClient')} style={{ width: 240 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() || undefined })} />
          <Select allowClear placeholder={t('common.status')} style={{ width: 140 }} value={filters.status} onChange={(status) => set({ status })} options={['active', 'closed'].map((value) => ({ value, label: t(`status.${value}`) }))} />
        </div>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <ListTable
            name="dedicated"
            view={view}
            rowKey="id"
            size="middle"
            loading={isFetching}
            dataSource={data?.data}
            pagination={{ pageSize: 50, hideOnSinglePage: true }}
            scroll={{ x: 'max-content' }}
            onRow={(c) => ({ onClick: () => setViewing({ id: c.id }), style: { cursor: 'pointer' } })}
            locale={{ emptyText: <Empty description={t('acc.noClient')} /> }}
            columns={[
              { title: t('acc.clientName'), dataIndex: 'name', render: (v, c) => <><strong>{v}</strong> {c.status !== 'active' && <StatusTag status={c.status} />}<Sub>{[c.contact_person, c.mobile].filter(Boolean).join(' · ')}</Sub></> },
              { title: t('acc.links'), dataIndex: 'link_count', align: 'right' },
              { title: 'Mbps', dataIndex: 'mbps', align: 'right', render: (v) => v || '—' },
              { title: t('acc.monthlyBill'), dataIndex: 'monthly', align: 'right', render: money },
              { title: t('bill.due'), dataIndex: 'balance', align: 'right', render: (v) => <Balance value={v} strong /> },
              { title: t('bill.overdue'), dataIndex: 'overdue', align: 'right', render: (v) => (v > 0 ? <Typography.Text type="danger">{money(v)}</Typography.Text> : '—') },
              { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || t('common.allBranches') },
              actionsColumn(t, (c) => (
                <RowActions
                  onView={() => setViewing({ id: c.id })}
                  onEdit={can('accounts.manage') && (() => setViewing({ id: c.id, start: { type: 'edit' } }))}
                  onPrint={() => setViewing({ id: c.id, start: { type: 'statement' } })}
                  toggle={can('accounts.manage') && { active: c.status === 'active', name: c.name, url: `/studio/toggle/dedicated-clients/${c.id}`, help: t('acc.disableClientHelp') }}
                  more={[can('accounts.manage') && { key: 'pay', label: t('bill.collect'), onClick: () => setViewing({ id: c.id, start: { type: 'pay' } }) }]}
                />
              )),
            ]}
          />
        )}
      </Card>
      {drawer === 'new' && <ClientDrawer onCreated={(id) => setViewing({ id })} onClose={() => setDrawer(null)} />}
      {drawer === 'generate' && <GenerateDrawer onClose={() => setDrawer(null)} />}
      {viewing && <ClientView {...viewing} onClose={() => setViewing(null)} />}
    </>
  )
}
