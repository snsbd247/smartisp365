import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Card, Checkbox, Col, Dropdown, Form, Input, InputNumber, Modal, Row, Select, Space, Statistic, Switch, Table, Tag, Typography } from 'antd'
import { CalculatorOutlined, EditOutlined, HistoryOutlined, MoreOutlined, PlusOutlined, SettingOutlined, SwapOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import { AccDrawer, AmountField, NoteField, Signed, Sub } from './shared'
import { MONEY_METHODS, MONEY_TYPES, noFuture, today, useAccountOptions, useAccountSettings } from './utils'
import { TransferDrawer, VoucherView } from './VoucherDrawers'

const ledgerLink = (accountId) => `/studio/accounts/reports?report=ledger&account_id=${accountId}`

function MoneyDrawer({ account, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  const editing = !!account?.id
  return (
    <AccDrawer
      title={t(editing ? 'acc.editMoney' : 'acc.newMoney')}
      initialValues={editing ? account : { type: 'bank', methods: [], opening_balance: 0, opening_date: today() }}
      onClose={onClose}
      onSubmit={(v) => (editing ? api.put(`/studio/accounts/money/${account.id}`, v) : api.post('/studio/accounts/money', v))}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, message: t('login.required') }]}>
        <Input maxLength={100} placeholder={t('acc.moneyNameHint')} />
      </Form.Item>
      <Form.Item name="type" label={t('common.type')}>
        <Select options={MONEY_TYPES.map((value) => ({ value, label: t(`acc.moneyTypes.${value}`) }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={['type']}>
        {({ getFieldValue }) =>
          getFieldValue('type') !== 'cash' && (
            <Space.Compact block>
              <Form.Item name="bank_name" label={t('acc.bankName')} style={{ width: '50%' }}>
                <Input maxLength={100} />
              </Form.Item>
              <Form.Item name="account_number" label={t('acc.accountNumber')} style={{ width: '50%' }}>
                <Input maxLength={50} />
              </Form.Item>
            </Space.Compact>
          )
        }
      </Form.Item>
      <Form.Item name="methods" label={t('acc.methodsLabel')} extra={t('acc.methodsHelp')}>
        <Select mode="multiple" allowClear options={MONEY_METHODS.map((value) => ({ value, label: t(`acc.moneyMethods.${value}`) }))} />
      </Form.Item>
      {options?.branches?.length > 0 && (
        <Form.Item name="branch_id" label={t('profile.branch')} extra={t('acc.branchHelp')}>
          <Select allowClear placeholder={t('common.allBranches')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
        </Form.Item>
      )}
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="opening_balance" label={t('acc.openingBalance')}>
            <InputNumber prefix="৳" precision={2} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <DateField name="opening_date" label={t('acc.openingDate')} disabledDate={noFuture} />
        </Col>
      </Row>
      <Typography.Paragraph type="secondary" style={{ marginTop: -8 }}>
        {t('acc.openingHelp')}
      </Typography.Paragraph>
      <NoteField max={255} />
      {editing && (
        <Form.Item name="is_active" label={t('common.status')} valuePropName="checked">
          <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
        </Form.Item>
      )}
    </AccDrawer>
  )
}

// দিনের শেষে গোনা: সফটওয়্যারে কত থাকার কথা আর হাতে কত আছে
function CountDrawer({ account, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={t('acc.countTitle', { name: account.name })}
      submitText={t('acc.countSubmit')}
      initialValues={{ adjust: false }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/accounts/money/${account.id}/counts`, v)}
    >
      <Statistic title={t('acc.systemBalance')} value={money(account.balance)} style={{ marginBottom: 16 }} />
      <AmountField name="counted" label={t(account.type === 'cash' ? 'acc.countedCash' : 'acc.countedBank')} min={0} large />
      <Form.Item noStyle dependencies={['counted']}>
        {({ getFieldValue }) => {
          const counted = getFieldValue('counted')
          if (counted === undefined || counted === null) return null
          const diff = Math.round((counted - account.balance) * 100) / 100
          if (!diff) return <Alert type="success" showIcon style={{ marginBottom: 16 }} title={t('acc.countMatch')} />
          return (
            <>
              <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t(diff < 0 ? 'acc.countShort' : 'acc.countOver', { amount: money(Math.abs(diff)) })} />
              <Form.Item name="adjust" valuePropName="checked" extra={t('acc.adjustHelp')}>
                <Checkbox>{t(diff < 0 ? 'acc.adjustShort' : 'acc.adjustOver')}</Checkbox>
              </Form.Item>
            </>
          )
        }}
      </Form.Item>
      <NoteField />
    </AccDrawer>
  )
}

function CountsModal({ account, onClose }) {
  const { t } = useTranslation()
  const [voucher, setVoucher] = useState(null)
  return (
    <Modal open width={860} title={t('acc.countHistory', { name: account.name })} footer={null} onCancel={onClose}>
      <DataTable
        url={`/studio/accounts/money/${account.id}/counts`}
        queryKey={['studio', 'cash-counts', account.id]}
        columns={[
          { title: t('audit.time'), dataIndex: 'at', render: (v, r) => <><DateText value={v} /><Sub>{r.by}</Sub></> },
          { title: t('acc.systemBalance'), dataIndex: 'system_balance', align: 'right', render: money },
          { title: t('acc.counted'), dataIndex: 'counted', align: 'right', render: money },
          { title: t('acc.difference'), dataIndex: 'difference', align: 'right', render: (v) => <Signed value={v} strong /> },
          {
            title: t('inv.note'),
            dataIndex: 'note',
            render: (v, r) => (
              <>
                {v}
                {r.voucher_id && (
                  <Button type="link" size="small" style={{ padding: 0 }} onClick={() => setVoucher(r.voucher_id)}>
                    {t('acc.adjusted')}
                  </Button>
                )}
              </>
            ),
          },
        ]}
      />
      {voucher && <VoucherView id={voucher} onClose={() => setVoucher(null)} />}
    </Modal>
  )
}

function SettingsDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data } = useAccountSettings()
  if (!data) return null
  return (
    <AccDrawer title={t('acc.settings')} initialValues={data} onClose={onClose} onSubmit={(v) => api.put('/studio/accounts/settings', v)}>
      <Form.Item name="expense_approval_above" label={t('acc.approvalAbove')} extra={t('acc.approvalAboveHelp')} rules={[{ required: true, message: t('login.required') }]}>
        <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="wallet_scope" label={t('acc.walletScope')} extra={t('acc.walletScopeHelp')}>
        <Select options={['staff', 'all'].map((value) => ({ value, label: t(`acc.walletScopes.${value}`) }))} />
      </Form.Item>
      <DateField name="locked_until" label={t('acc.lockedUntil')} extra={t('acc.lockedUntilHelp')} disabledDate={(d) => !d.isBefore(today(), 'day')} />
      <Form.Item name="dedicated_auto" label={t('acc.autoBills')} extra={t('acc.autoBillsHelp')} valuePropName="checked">
        <Switch />
      </Form.Item>
      <Form.Item name="vat_signatory" label={t('acc.vatSignatory')} extra={t('acc.vatSignatoryHelp')}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="vat_signatory_title" label={t('acc.vatSignatoryTitle')}>
        <Input maxLength={100} />
      </Form.Item>
    </AccDrawer>
  )
}

function Stat({ title, value, to, tone, sub }) {
  return (
    <Col xs={12} md={8} xl={6}>
      <Card size="small" style={{ height: '100%' }}>
        <Statistic title={to ? <Link to={to}>{title}</Link> : title} valueRender={() => <span style={{ fontSize: 20 }}>{tone ? <Signed value={value} strong /> : money(value)}</span>} />
        {sub && <Typography.Text type="secondary" style={{ fontSize: 12 }}>{sub}</Typography.Text>}
      </Card>
    </Col>
  )
}

// Studio → অ্যাকাউন্টস → ক্যাশ ও ব্যাংক: কোথায় কত টাকা, পাওনা-দেনা, টাকা সরানো, ক্যাশ গোনা, সেটিংস
export default function CashBank() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const [action, setAction] = useState(null) // { type, account }
  const { data, isLoading } = useQuery({ queryKey: ['studio', 'account-summary'], queryFn: async () => (await api.get('/studio/accounts/summary')).data.data })
  const manage = can('accounts.manage')
  const close = () => setAction(null)
  const rows = data?.money ?? []
  const total = rows.reduce((sum, a) => sum + a.balance, 0)
  const mine = (a) => !user?.branch || a.branch_id === user.branch.id

  return (
    <>
      <PageHeader
        title={t('menu.cashBank')}
        extra={
          <Space wrap>
            {manage && (
              <Button type="primary" icon={<SwapOutlined />} onClick={() => setAction({ type: 'transfer' })}>
                {t('acc.transfer')}
              </Button>
            )}
            {manage && (
              <Button icon={<PlusOutlined />} onClick={() => setAction({ type: 'edit' })}>
                {t('acc.newMoney')}
              </Button>
            )}
            {can('accounts.approve') && (
              <Button icon={<SettingOutlined />} onClick={() => setAction({ type: 'settings' })}>
                {t('menu.settings')}
              </Button>
            )}
          </Space>
        }
      />
      {data?.pending_settlements > 0 && (
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 12 }}
          title={t('acc.pendingSettlements', { n: data.pending_settlements })}
          action={
            <Link to="/studio/accounts/wallets?tab=settlements">
              <Button size="small">{t('acc.seeThem')}</Button>
            </Link>
          }
        />
      )}
      {data?.pending_vouchers > 0 && (
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 12 }}
          title={t('acc.pendingVouchers', { n: data.pending_vouchers })}
          action={
            <Link to="/studio/billing/approvals">
              <Button size="small">{t('acc.seeThem')}</Button>
            </Link>
          }
        />
      )}
      <Row gutter={[12, 12]} style={{ marginBottom: 16 }}>
        <Stat title={t('acc.totalMoney')} value={total} sub={t('acc.totalMoneyHelp')} />
        <Stat title={t('menu.wallets')} value={data?.wallets} to="/studio/accounts/wallets" />
        <Stat title={t('acc.receivable')} value={data?.receivable} to="/studio/billing/dues" sub={t('acc.receivableHelp')} />
        <Stat title={t('acc.dedicatedReceivable')} value={data?.dedicated_receivable} to="/studio/accounts/dedicated" />
        <Stat title={t('acc.payable')} value={data?.payable} to="/studio/accounts/vendors" />
        <Stat title={t('acc.deposits')} value={data?.deposits} />
        <Stat title={t('acc.vatPayable')} value={data?.vat_payable} to="/studio/accounts/reports?report=vat" />
        <Stat
          title={t('acc.monthProfit')}
          value={data?.month.profit}
          tone
          to="/studio/accounts/reports?report=pl"
          sub={data && t('acc.monthProfitSub', { income: money(data.month.income), expense: money(data.month.expense) })}
        />
      </Row>
      <Card styles={{ body: { padding: 16 } }}>
        <Table
          rowKey="id"
          size="middle"
          loading={isLoading}
          dataSource={rows}
          pagination={false}
          scroll={{ x: 'max-content' }}
          columns={[
            {
              title: t('common.name'),
              dataIndex: 'name',
              render: (v, a) => (
                <>
                  <Space size={4}>
                    <Link to={ledgerLink(a.account_id)}>{v}</Link>
                    {!a.is_active && <StatusTag status="inactive" />}
                  </Space>
                  <Sub>{[a.bank_name, a.account_number].filter(Boolean).join(' · ')}</Sub>
                </>
              ),
            },
            { title: t('common.type'), dataIndex: 'type', render: (v) => t(`acc.moneyTypes.${v}`) },
            {
              title: t('acc.methodsLabel'),
              dataIndex: 'methods',
              render: (list) => (list?.length ? <Space size={4} wrap>{list.map((m) => <Tag key={m} style={{ marginInlineEnd: 0 }}>{t(`acc.moneyMethods.${m}`)}</Tag>)}</Space> : '—'),
            },
            { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || t('common.allBranches') },
            { title: t('acc.balance'), dataIndex: 'balance', align: 'right', render: (v) => <Typography.Text strong type={v < 0 ? 'danger' : undefined}>{money(v)}</Typography.Text> },
            {
              title: '',
              key: 'a',
              align: 'right',
              render: (_, a) => (
                <Space size={0}>
                  {manage && a.is_active && (
                    <Button type="text" icon={<CalculatorOutlined />} onClick={() => setAction({ type: 'count', account: a })}>
                      {t('acc.count')}
                    </Button>
                  )}
                  <Dropdown
                    trigger={['click']}
                    menu={{
                      items: [
                        { key: 'counts', icon: <HistoryOutlined />, label: t('acc.countHistoryShort'), onClick: () => setAction({ type: 'counts', account: a }) },
                        manage && mine(a) && { key: 'edit', icon: <EditOutlined />, label: t('common.edit'), onClick: () => setAction({ type: 'edit', account: a }) },
                      ].filter(Boolean),
                    }}
                  >
                    <Button type="text" icon={<MoreOutlined />} aria-label={t('common.actions')} />
                  </Dropdown>
                </Space>
              ),
            },
          ]}
          summary={() =>
            rows.length > 1 && (
              <Table.Summary.Row>
                <Table.Summary.Cell index={0} colSpan={4}>
                  <strong>{t('report.total')}</strong>
                </Table.Summary.Cell>
                <Table.Summary.Cell index={4} align="right">
                  <strong>{money(total)}</strong>
                </Table.Summary.Cell>
                <Table.Summary.Cell index={5} />
              </Table.Summary.Row>
            )
          }
        />
        {data?.locked_until && (
          <Typography.Paragraph type="secondary" style={{ margin: '12px 0 0' }}>
            {t('acc.lockedNote')} <DateText value={data.locked_until} withTime={false} />
          </Typography.Paragraph>
        )}
      </Card>
      {action?.type === 'transfer' && <TransferDrawer onClose={close} />}
      {action?.type === 'edit' && <MoneyDrawer account={action.account} onClose={close} />}
      {action?.type === 'count' && <CountDrawer account={action.account} onClose={close} />}
      {action?.type === 'counts' && <CountsModal account={action.account} onClose={close} />}
      {action?.type === 'settings' && <SettingsDrawer onClose={close} />}
    </>
  )
}
