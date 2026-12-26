import { useState } from 'react'
import { Alert, App, Button, Col, Descriptions, Drawer, Form, Input, InputNumber, Modal, Radio, Result, Row, Select, Skeleton, Space, Table, Tag, Typography, Upload } from 'antd'
import { CloseCircleOutlined, DeleteOutlined, DownloadOutlined, PaperClipOutlined, PlusOutlined, PrinterOutlined, UploadOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PrintModal from '@/components/PrintModal'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useBlobUrl } from '@/hooks/useBlobUrl'
import { compressImage } from '@/utils/compressImage'
import { money } from '@/utils/money'
import PrintRows from '../billing/PrintRows'
import ReasonDrawer from '../billing/ReasonDrawer'
import { AccDrawer, AmountField, NoteField, Sub } from './shared'
import { accountGroups, amount, noFuture, today, useAccountOptions, useAccountSettings, VOUCHER_COLORS } from './utils'

// খরচে আগে খরচের খাত, আয়ে আগে আয়ের খাত; ঋণ, মূলধন, সম্পদ কেনা ইত্যাদি তার নিচে
const GROUPS = { expense: ['expense', 'asset', 'liability', 'equity'], income: ['income', 'liability', 'equity', 'asset'] }

async function sendFile(id, file) {
  const body = new FormData()
  body.append('file', await compressImage(file))
  return api.post(`/studio/accounts/vouchers/${id}/attachment`, body)
}

// সীমার বেশি হলে অনুমোদন লাগবে — যার নিজের অনুমোদনের অনুমতি নেই তাকে আগেই জানানো
function ApprovalHint() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data } = useAccountSettings()
  if (!data || can('accounts.approve')) return null
  return <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('acc.approvalHint', { amount: money(data.expense_approval_above) })} />
}

function WalletSelect(props) {
  const { t } = useTranslation()
  const { data, isLoading } = useQuery({ queryKey: ['studio', 'wallets'], queryFn: async () => (await api.get('/studio/accounts/wallets')).data })
  return (
    <Select
      loading={isLoading}
      placeholder={t('acc.pickStaff')}
      showSearch={{ optionFilterProp: 'label' }}
      options={(data?.data ?? []).filter((w) => w.balance > 0).map((w) => ({ value: w.id, label: `${w.name} (${money(w.balance)})` }))}
      {...props}
    />
  )
}

// খরচ বা আয় লেখা
export function MoneyVoucherDrawer({ type, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { data: options } = useAccountOptions()
  const expense = type === 'expense'

  async function submit({ file, ...values }) {
    const res = await api.post('/studio/accounts/vouchers', { ...values, type, source: undefined })
    const picked = file?.[0]?.originFileObj
    if (picked) {
      try {
        await sendFile(res.data.data.id, picked)
      } catch (e) {
        message.warning(`${t('acc.attachFailed')} ${apiErrorMessage(e)}`) // ভাউচার হয়ে গেছে, রসিদ পরে যোগ করা যায়
      }
    }
    return res
  }

  return (
    <AccDrawer title={t(expense ? 'acc.newExpense' : 'acc.newIncome')} initialValues={{ date: today(), source: 'office' }} onClose={onClose} onSubmit={submit}>
      {expense && <ApprovalHint />}
      <AmountField large />
      <Form.Item name="account_id" label={t('acc.category')} rules={[{ required: true, message: t('acc.pickCategory') }]}>
        <Select showSearch={{ optionFilterProp: 'label' }} placeholder={t('acc.pickCategory')} options={accountGroups(options?.accounts, t, { types: GROUPS[type] })} />
      </Form.Item>
      {expense && (
        <Form.Item name="source" label={t('acc.paidFrom')}>
          <Radio.Group optionType="button" options={['office', 'wallet'].map((value) => ({ value, label: t(`acc.sources.${value}`) }))} />
        </Form.Item>
      )}
      <Form.Item noStyle dependencies={['source']}>
        {({ getFieldValue }) =>
          getFieldValue('source') === 'wallet' ? (
            <Form.Item name="wallet_user_id" label={t('acc.staff')} extra={t('acc.walletExpenseHelp')} rules={[{ required: true, message: t('acc.pickStaff') }]}>
              <WalletSelect />
            </Form.Item>
          ) : (
            <MoneyAccountField required accounts={options?.money} label={t(expense ? 'acc.fromAccount' : 'acc.toAccount')} />
          )
        }
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <DateField name="date" label={t('inv.date')} allowClear={false} disabledDate={noFuture} rules={[{ required: true, message: t('login.required') }]} />
        </Col>
        <Col span={12}>
          <Form.Item name="reference" label={t('inv.reference')}>
            <Input maxLength={100} placeholder={t('acc.referenceHint')} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="payee" label={t(expense ? 'acc.payee' : 'acc.payer')}>
        <Input maxLength={150} />
      </Form.Item>
      <NoteField />
      <Form.Item name="file" label={t('acc.attachment')} valuePropName="fileList" getValueFromEvent={(e) => e?.fileList}>
        <Upload accept="image/jpeg,image/png,image/webp,application/pdf" maxCount={1} beforeUpload={() => false}>
          <Button icon={<UploadOutlined />}>{t('acc.pickFile')}</Button>
        </Upload>
      </Form.Item>
    </AccDrawer>
  )
}

// এক হিসাব থেকে আরেক হিসাবে টাকা সরানো (ক্যাশ ব্যাংকে জমা, bKash থেকে ক্যাশ আউট…)
export function TransferDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  return (
    <AccDrawer title={t('acc.transfer')} initialValues={{ date: today() }} onClose={onClose} onSubmit={(v) => api.post('/studio/accounts/vouchers', { type: 'transfer', ...v })}>
      <MoneyAccountField required accounts={options?.money} label={t('acc.fromAccount')} />
      <MoneyAccountField required prefer={null} accounts={options?.money} name="to_money_account_id" label={t('acc.toAccount')} />
      <AmountField label={t('acc.transferAmount')} large />
      <AmountField name="fee" label={t('acc.fee')} extra={t('acc.feeHelp')} required={false} min={0} />
      <Row gutter={12}>
        <Col span={12}>
          <DateField name="date" label={t('inv.date')} allowClear={false} disabledDate={noFuture} rules={[{ required: true, message: t('login.required') }]} />
        </Col>
        <Col span={12}>
          <Form.Item name="reference" label={t('inv.reference')}>
            <Input maxLength={100} placeholder={t('acc.referenceHint')} />
          </Form.Item>
        </Col>
      </Row>
      <NoteField />
    </AccDrawer>
  )
}

function JournalTotals() {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const lines = Form.useWatch('lines', form) ?? []
  const sum = (key) => Math.round(lines.reduce((s, l) => s + Number(l?.[key] || 0), 0) * 100) / 100
  const [debit, credit] = [sum('debit'), sum('credit')]
  const ok = debit > 0 && debit === credit
  return (
    <Alert
      type={ok ? 'success' : 'warning'}
      showIcon
      style={{ marginBottom: 16 }}
      title={`${t('acc.debit')} ${money(debit)} · ${t('acc.credit')} ${money(credit)}`}
      description={ok ? undefined : t('acc.mustBalance')}
    />
  )
}

// হাতে লেখা জার্নাল: অ্যাকাউন্ট্যান্টের জন্য (অবচয়, সংশোধন ইত্যাদি)
export function JournalDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  const groups = accountGroups(options?.accounts, t, { cash: true })
  return (
    <AccDrawer
      title={t('acc.newJournal')}
      size={640}
      initialValues={{ date: today(), lines: [{}, {}] }}
      onClose={onClose}
      onSubmit={(v) => api.post('/studio/accounts/vouchers', { type: 'journal', ...v })}
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.journalHelp')}
      </Typography.Paragraph>
      <ApprovalHint />
      <DateField name="date" label={t('inv.date')} allowClear={false} disabledDate={noFuture} rules={[{ required: true, message: t('login.required') }]} />
      <Form.List name="lines">
        {(fields, { add, remove }) => (
          <>
            {fields.map((field) => (
              <Row key={field.key} gutter={8} align="top">
                <Col xs={24} sm={10}>
                  <Form.Item name={[field.name, 'account_id']} rules={[{ required: true, message: t('acc.pickCategory') }]} style={{ marginBottom: 12 }}>
                    <Select showSearch={{ optionFilterProp: 'label' }} placeholder={t('acc.category')} options={groups} />
                  </Form.Item>
                </Col>
                <Col xs={10} sm={6}>
                  <Form.Item name={[field.name, 'debit']} style={{ marginBottom: 12 }}>
                    <InputNumber min={0} precision={2} placeholder={t('acc.debit')} style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                <Col xs={10} sm={6}>
                  <Form.Item name={[field.name, 'credit']} style={{ marginBottom: 12 }}>
                    <InputNumber min={0} precision={2} placeholder={t('acc.credit')} style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                <Col xs={4} sm={2}>
                  {fields.length > 2 && <Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(field.name)} />}
                </Col>
              </Row>
            ))}
            <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({})} style={{ marginBottom: 16 }}>
              {t('acc.addLine')}
            </Button>
          </>
        )}
      </Form.List>
      <JournalTotals />
      <NoteField label={t('acc.journalNote')} required />
    </AccDrawer>
  )
}

function AttachmentModal({ voucher, onClose }) {
  const { t } = useTranslation()
  const src = useBlobUrl(`/studio/accounts/vouchers/${voucher.id}/attachment`)
  const pdf = /\.pdf$/i.test(voucher.attachment_name)
  return (
    <Modal
      open
      width={820}
      title={voucher.attachment_name}
      onCancel={onClose}
      footer={
        src && (
          <Button icon={<DownloadOutlined />} href={src} download={voucher.attachment_name}>
            {t('ticket.download')}
          </Button>
        )
      }
    >
      {src === false ? (
        <Result status="warning" title={t('ticket.fileError')} />
      ) : !src ? (
        <Skeleton active />
      ) : pdf ? (
        <iframe title={voucher.attachment_name} src={src} style={{ width: '100%', height: '70vh', border: 0 }} />
      ) : (
        <img src={src} alt={voucher.attachment_name} style={{ maxWidth: '100%', display: 'block', margin: '0 auto' }} />
      )}
    </Modal>
  )
}

const between = (v) => (v.type === 'transfer' ? `${v.money?.name} → ${v.to_money?.name}` : (v.money?.name ?? v.wallet_user?.name))

function VoucherPrint({ voucher: v, autoPrint, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintModal autoPrint={autoPrint} title={v.voucher_no} onClose={onClose} width={680}>
      <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 16 }}>{t(`acc.voucherTitles.${v.type}`)}</div>
      <PrintRows
        rows={[
          [t('acc.voucherNo'), v.voucher_no, true],
          [t('inv.date'), <DateText key="d" value={v.date} withTime={false} />],
          [t('acc.category'), v.account?.name],
          [t(v.type === 'income' ? 'acc.toAccount' : 'acc.whichAccount'), between(v)],
          [t(v.type === 'income' ? 'acc.payer' : 'acc.payee'), v.customer ? `${v.customer.name} (${v.customer.code})` : v.payee],
          [t('inv.reference'), v.reference],
          [t('inv.note'), v.note],
          [t('acc.fee'), v.fee > 0 && money(v.fee)],
          [t('bill.amount'), money(v.amount), true],
        ]}
      />
      {v.type === 'journal' && (
        <table className="print-table">
          <thead>
            <tr>
              <th>{t('acc.category')}</th>
              <th className="num">{t('acc.debit')}</th>
              <th className="num">{t('acc.credit')}</th>
            </tr>
          </thead>
          <tbody>
            {v.lines.map((l, i) => (
              <tr key={i}>
                <td>{l.account}</td>
                <td className="num">{amount(l.debit)}</td>
                <td className="num">{amount(l.credit)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, marginTop: 56, textAlign: 'center' }}>
        {[v.by, v.decided_by, null].map((name, i) => (
          <div key={i} style={{ flex: 1 }}>
            <div style={{ minHeight: 22 }}>{name}</div>
            <div style={{ borderTop: '1px solid #8c8c8c', paddingTop: 4 }}>{t(['acc.preparedBy', 'acc.approvedBy', 'acc.receivedBy'][i])}</div>
          </div>
        ))}
      </div>
    </PrintModal>
  )
}

// ভাউচারের পাতা: বিবরণ, জার্নালের লাইন, রসিদের ছবি, প্রিন্ট ও বাতিল
export function VoucherView({ id, start = null, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const [action, setAction] = useState(start) // print / file / cancel; start = তালিকা থেকে সরাসরি
  const { data: v, error } = useQuery({ queryKey: ['studio', 'voucher', id], queryFn: async () => (await api.get(`/studio/accounts/vouchers/${id}`)).data.data })
  const manage = can('accounts.manage')
  return (
    <Drawer
      open
      size={640}
      title={v ? v.voucher_no : t('acc.voucher')}
      onClose={onClose}
      extra={
        v && (
          <Space wrap>
            <Button icon={<PrinterOutlined />} onClick={() => setAction('print')}>
              {t('common.print')}
            </Button>
            {manage && v.type !== 'refund' && ['approved', 'pending'].includes(v.status) && (
              <Button danger icon={<CloseCircleOutlined />} onClick={() => setAction('cancel')}>
                {t('acc.cancelVoucher')}
              </Button>
            )}
          </Space>
        )
      }
    >
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!v && !error && <Skeleton active />}
      {v && (
        <>
          <Descriptions
            size="small"
            column={{ xs: 1, md: 2 }}
            style={{ marginBottom: 16 }}
            items={[
              { key: 't', label: t('common.type'), children: <Tag color={VOUCHER_COLORS[v.type]}>{t(`acc.voucherTypes.${v.type}`)}</Tag> },
              { key: 's', label: t('common.status'), children: <StatusTag status={v.status} /> },
              { key: 'd', label: t('inv.date'), children: <DateText value={v.date} withTime={false} /> },
              { key: 'a', label: t('bill.amount'), children: <strong>{money(v.amount)}</strong> },
              v.fee > 0 && { key: 'f', label: t('acc.fee'), children: money(v.fee) },
              v.account && { key: 'c', label: t('acc.category'), children: v.account.name },
              between(v) && { key: 'm', label: t(v.wallet_user ? 'acc.staffWallet' : 'acc.whichAccount'), children: between(v) },
              v.payee && { key: 'p', label: t(v.type === 'income' ? 'acc.payer' : 'acc.payee'), children: v.payee },
              v.reference && { key: 'r', label: t('inv.reference'), children: v.reference },
              { key: 'by', label: t('acc.preparedBy'), children: <div>{v.by || '—'}<Sub><DateText value={v.created_at} /></Sub></div> },
              v.decided_by && { key: 'dby', label: t('approval.decidedBy'), children: <div>{v.decided_by}<Sub><DateText value={v.decided_at} /></Sub></div> },
              v.note && { key: 'n', label: t('inv.note'), children: v.note, span: 'filled' },
              v.decision_note && { key: 'dn', label: t('bill.reason'), children: v.decision_note, span: 'filled' },
            ].filter(Boolean)}
          />
          <Space wrap style={{ marginBottom: 16 }}>
            {v.attachment_name && (
              <Button icon={<PaperClipOutlined />} onClick={() => setAction('file')}>
                {t('acc.seeAttachment')}
              </Button>
            )}
            {manage && ['approved', 'pending'].includes(v.status) && (
              <Upload
                accept="image/jpeg,image/png,image/webp,application/pdf"
                showUploadList={false}
                beforeUpload={(file) => {
                  run(() => sendFile(v.id, file))
                  return false
                }}
              >
                <Button icon={<UploadOutlined />}>{t(v.attachment_name ? 'acc.replaceAttachment' : 'acc.addAttachment')}</Button>
              </Upload>
            )}
          </Space>
          {v.lines.length > 0 && (
            <>
              <Typography.Title level={5}>
                {t('acc.entryLines')} {v.entry_no && <Typography.Text type="secondary">{v.entry_no}</Typography.Text>}
              </Typography.Title>
              <Table
                rowKey="_i"
                size="small"
                pagination={false}
                dataSource={v.lines.map((l, i) => ({ ...l, _i: i }))}
                columns={[
                  { title: t('acc.category'), dataIndex: 'account', render: (a, l) => <>{a}<Sub>{l.party}</Sub></> },
                  { title: t('acc.debit'), dataIndex: 'debit', align: 'right', render: amount },
                  { title: t('acc.credit'), dataIndex: 'credit', align: 'right', render: amount },
                ]}
              />
            </>
          )}
        </>
      )}
      {v && action === 'print' && <VoucherPrint voucher={v} autoPrint={start === 'print'} onClose={() => setAction(null)} />}
      {v && action === 'file' && <AttachmentModal voucher={v} onClose={() => setAction(null)} />}
      {v && action === 'cancel' && (
        <ReasonDrawer
          title={t('acc.cancelVoucher')}
          help={t('acc.cancelVoucherHelp')}
          request={(values) => api.post(`/studio/accounts/vouchers/${v.id}/cancel`, values)}
          onClose={() => setAction(null)}
        />
      )}
    </Drawer>
  )
}
