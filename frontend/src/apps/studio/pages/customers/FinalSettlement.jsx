import { useState } from 'react'
import { Alert, Button, Card, Drawer, Empty, Form, Input, Result, Skeleton, Space, Table, Typography } from 'antd'
import { CheckCircleOutlined, DollarOutlined, PrinterOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PrintModal from '@/components/PrintModal'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import { AccDrawer, AmountField, NoteField } from '../accounts/shared'
import CollectButton from '../billing/CollectButton'
import PrintRows from '../billing/PrintRows'
import { DepositCell, DeviceActions, DeviceCell, DeviceStatus, OwnershipTag } from '../inventory/Devices'

function RefundDrawer({ customer, max, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={t('cust.refundAdvance')}
      submitText={t('cust.refundSubmit')}
      initialValues={{ amount: max }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/customers/${customer.id}/refund`, v)}
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('cust.refundHelp', { amount: money(max) })}
      </Typography.Paragraph>
      <AmountField large />
      <MoneyAccountField required label={t('acc.fromAccount')} />
      <Form.Item name="reference" label={t('inv.reference')}>
        <Input maxLength={100} placeholder={t('acc.referenceHint')} />
      </Form.Item>
      <NoteField max={300} />
    </AccDrawer>
  )
}

// কাস্টমার ছেড়ে গেলে কাগজে দেওয়ার শেষ হিসাব
function SettlementPrint({ customer, data, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintModal title={t('cust.finalSettlement')} width={680} onClose={onClose}>
      <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 16 }}>{t('cust.finalSettlement')}</div>
      <PrintRows
        rows={[
          [t('ticket.customer'), `${customer.name} (${customer.code})`, true],
          [t('login.mobile'), customer.mobile],
          [t('portal.address'), customer.address],
          [t('cust.leftAt'), data.left_at && <DateText key="l" value={data.left_at} withTime={false} />],
        ]}
      />
      <table className="print-table">
        <tbody>
          {data.invoices.map((i) => (
            <tr key={i.id}>
              <td>
                {t('bill.invoice')} {i.number}
              </td>
              <td className="num">{money(i.due)}</td>
            </tr>
          ))}
          {data.advance > 0 && (
            <tr>
              <td>{t('bill.advance')}</td>
              <td className="num">- {money(data.advance)}</td>
            </tr>
          )}
          {data.devices.map((d) => (
            <tr key={d.id}>
              <td>
                {d.product?.name} {d.serial?.serial} — {t(`inv.deviceStatus.${d.status}`)}
                {d.deposit > 0 && !d.deposit_refunded && ` (${t('inv.deposit')})`}
              </td>
              <td className="num">{d.deposit > 0 && !d.deposit_refunded ? `- ${money(d.deposit)}` : ''}</td>
            </tr>
          ))}
          <tr style={{ fontWeight: 700 }}>
            <td>{t(data.net < 0 ? 'cust.customerGets' : 'cust.customerPays')}</td>
            <td className="num">{money(Math.abs(data.net))}</td>
          </tr>
          {data.refunds.map((v) => (
            <tr key={v.id}>
              <td>
                {t('cust.refunded')} {v.voucher_no} · <DateText value={v.date} withTime={false} />
              </td>
              <td className="num">{money(v.amount)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, marginTop: 56, textAlign: 'center' }}>
        {['cust.customerSign', 'acc.authorizedSign'].map((label) => (
          <div key={label} style={{ width: 220, borderTop: '1px solid #8c8c8c', paddingTop: 4 }}>
            {t(label)}
          </div>
        ))}
      </div>
    </PrintModal>
  )
}

/** শেষ হিসাব: ডিভাইস ফেরত ও জামানত, বকেয়া আদায় বা অগ্রিম ফেরত — এক পাতায়। সব মিটলে "হিসাব শেষ" */
export default function FinalSettlement({ customer, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(null) // refund / print
  const { data, error } = useQuery({
    queryKey: ['studio', 'customer-settlement', customer.id],
    queryFn: async () => (await api.get(`/studio/customers/${customer.id}/settlement`)).data.data,
  })
  const done = data && data.net === 0 && data.due === 0 && data.advance === 0 && data.deposits === 0 && !data.devices.some((d) => d.status === 'installed')
  const block = { marginBottom: 16 }

  return (
    <Drawer
      open
      size={860}
      title={`${t('cust.finalSettlement')} — ${customer.name}`}
      onClose={onClose}
      extra={
        <Button icon={<PrinterOutlined />} disabled={!data} onClick={() => setAction('print')}>
          {t('common.print')}
        </Button>
      }
    >
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!data && !error && <Skeleton active />}
      {data && (
        <>
          {done ? (
            <Alert type="success" showIcon icon={<CheckCircleOutlined />} style={block} title={t('cust.allSettled')} />
          ) : (
            <Alert
              type={data.net > 0 ? 'warning' : 'info'}
              showIcon
              style={block}
              title={
                <span style={{ fontSize: 16 }}>
                  {t(data.net < 0 ? 'cust.customerGets' : data.net > 0 ? 'cust.customerPays' : 'cust.nothingToPay')}: <strong>{money(Math.abs(data.net))}</strong>
                </span>
              }
              description={t('cust.netHelp', { due: money(data.due), advance: money(data.advance), deposit: money(data.deposits) })}
            />
          )}
          {data.status !== 'left' && <Alert type="info" showIcon style={block} title={t('cust.notLeftYet')} />}

          <Card size="small" title={`1. ${t('cust.devicesAndDeposits')}`} style={block} styles={{ body: { padding: 0 } }}>
            <Table
              rowKey="id"
              size="small"
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={data.devices}
              locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('cust.noDeviceLeft')} /> }}
              columns={[
                { title: t('inv.device'), key: 'd', render: (_, d) => <DeviceCell device={d} /> },
                { title: t('inv.terms'), key: 'o', render: (_, d) => <OwnershipTag device={d} /> },
                { title: t('common.status'), key: 's', render: (_, d) => <DeviceStatus device={d} /> },
                { title: t('inv.deposit'), key: 'dp', align: 'right', render: (_, d) => <DepositCell device={d} /> },
                { title: '', key: 'a', align: 'right', render: (_, d) => <DeviceActions device={d} services={customer.services} /> },
              ]}
            />
          </Card>

          <Card size="small" title={`2. ${t('cust.dueOrAdvance')}`} style={block} styles={{ body: { padding: 0 } }}>
            {data.invoices.length > 0 && (
              <Table
                rowKey="id"
                size="small"
                pagination={false}
                scroll={{ x: 'max-content' }}
                dataSource={data.invoices}
                columns={[
                  { title: t('bill.invoiceNo'), dataIndex: 'number' },
                  { title: t('bill.dueDate'), dataIndex: 'due_date', render: (v) => <DateText value={v} withTime={false} /> },
                  { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} /> },
                  { title: t('bill.due'), dataIndex: 'due', align: 'right', render: (v) => <strong>{money(v)}</strong> },
                ]}
              />
            )}
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 12, alignItems: 'center', justifyContent: 'space-between', padding: 12 }}>
              <span>
                {t(data.balance < 0 ? 'bill.advance' : 'bill.due')}: <strong>{money(Math.abs(data.balance))}</strong>
              </span>
              <Space wrap>
                {data.due > 0 && <CollectButton customer={{ ...customer, balance: data.balance }} type="primary" />}
                {data.refundable > 0 && can('accounts.manage') && (
                  <Button type="primary" icon={<DollarOutlined />} onClick={() => setAction('refund')}>
                    {t('cust.refundAdvance')}
                  </Button>
                )}
              </Space>
            </div>
          </Card>

          {data.refunds.length > 0 && (
            <Card size="small" title={t('cust.refundsGiven')} styles={{ body: { padding: 0 } }}>
              <Table
                rowKey="id"
                size="small"
                pagination={false}
                scroll={{ x: 'max-content' }}
                dataSource={data.refunds}
                columns={[
                  { title: t('acc.voucherNo'), dataIndex: 'voucher_no' },
                  { title: t('inv.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
                  { title: t('acc.fromAccount'), dataIndex: ['money', 'name'] },
                  { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: money },
                  { title: t('acc.preparedBy'), dataIndex: 'by' },
                ]}
              />
            </Card>
          )}
        </>
      )}
      {action === 'refund' && <RefundDrawer customer={customer} max={data.refundable} onClose={() => setAction(null)} />}
      {action === 'print' && <SettlementPrint customer={customer} data={data} onClose={() => setAction(null)} />}
    </Drawer>
  )
}
