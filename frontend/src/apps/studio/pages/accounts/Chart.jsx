import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Button, Card, Form, Input, Result, Segmented, Select, Space, Switch, Table, Tag, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { money } from '@/utils/money'
import { AccDrawer, NoteField, Sub, TypeTag } from './shared'
import { ACCOUNT_TYPES, SUBTYPES } from './utils'

const URL = '/studio/accounts/chart'

function AccountDrawer({ account, type, onClose }) {
  const { t } = useTranslation()
  const editing = !!account
  return (
    <AccDrawer
      title={t(editing ? 'acc.editAccount' : 'acc.newAccount')}
      initialValues={editing ? account : { type: type === 'all' ? 'expense' : type, subtype: { all: 'operating', expense: 'operating', income: 'other', asset: 'current', liability: 'current' }[type] }}
      onClose={onClose}
      onSubmit={(v) => (editing ? api.put(`${URL}/${account.id}`, v) : api.post(URL, v))}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, message: t('login.required') }]}>
        <Input maxLength={100} placeholder={t('acc.accountNameHint')} />
      </Form.Item>
      <Form.Item noStyle dependencies={['type']}>
        {({ setFieldValue, getFieldValue }) => (
          <>
            <Form.Item name="type" label={t('common.type')} extra={editing && (account.system_key || account.used) ? t('acc.typeLocked') : undefined}>
              <Select
                disabled={editing && (!!account.system_key || account.used)}
                onChange={(value) => setFieldValue('subtype', SUBTYPES[value][0] ?? null)}
                options={ACCOUNT_TYPES.map((value) => ({ value, label: t(`acc.types.${value}`) }))}
              />
            </Form.Item>
            {SUBTYPES[getFieldValue('type')]?.length > 0 && (
              <Form.Item name="subtype" label={t('acc.group')}>
                <Select options={SUBTYPES[getFieldValue('type')].map((value) => ({ value, label: t(`acc.subtypes.${value}`) }))} />
              </Form.Item>
            )}
          </>
        )}
      </Form.Item>
      <Form.Item name="code" label={t('acc.code')} extra={t('acc.codeHelp')}>
        <Input maxLength={10} />
      </Form.Item>
      <NoteField max={255} />
      {editing && !account.system_key && (
        <Form.Item name="is_active" label={t('common.status')} valuePropName="checked">
          <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
        </Form.Item>
      )}
    </AccDrawer>
  )
}

// Studio → অ্যাকাউন্টস → হিসাবের খাত (Chart of Accounts)
export default function Chart() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [type, setType] = useState('all')
  const [editing, setEditing] = useState(null) // {} = নতুন
  const { data, error, isFetching } = useQuery({ queryKey: ['studio', 'account-chart'], queryFn: async () => (await api.get(URL)).data.data })
  const manage = can('accounts.manage')
  const rows = (data ?? []).filter((a) => type === 'all' || a.type === type)

  return (
    <>
      <PageHeader
        title={t('menu.chartOfAccounts')}
        extra={
          manage && (
            <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
              {t('acc.newAccount')}
            </Button>
          )
        }
      />
      <Card styles={{ body: { padding: 16 } }}>
        <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
          {t('acc.chartHelp')}
        </Typography.Paragraph>
        <div style={{ overflowX: 'auto', marginBottom: 16 }}>
          <Segmented value={type} onChange={setType} options={['all', ...ACCOUNT_TYPES].map((value) => ({ value, label: value === 'all' ? t('common.all') : t(`acc.types.${value}`) }))} />
        </div>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <Table
            rowKey="id"
            size="middle"
            loading={isFetching}
            dataSource={rows}
            pagination={false}
            scroll={{ x: 'max-content' }}
            columns={[
              { title: t('acc.code'), dataIndex: 'code', width: 90 },
              {
                title: t('common.name'),
                dataIndex: 'name',
                render: (v, a) => (
                  <>
                    <Space size={4}>
                      {v}
                      {a.system_key && <Tag style={{ marginInlineEnd: 0 }}>{t('acc.auto')}</Tag>}
                      {!a.is_active && <StatusTag status="inactive" />}
                    </Space>
                    <Sub>{a.note}</Sub>
                  </>
                ),
              },
              { title: t('common.type'), dataIndex: 'type', render: (v, a) => <><TypeTag type={v} /><Sub>{a.subtype && t(`acc.subtypes.${a.subtype}`)}</Sub></> },
              { title: t('acc.balance'), dataIndex: 'balance', align: 'right', render: (v, a) => (a.used ? <Link to={`/studio/accounts/reports?report=ledger&account_id=${a.id}`}>{money(v)}</Link> : '—') },
              manage && {
                title: '',
                key: 'a',
                align: 'right',
                render: (_, a) =>
                  !a.money_account_id && (
                    <Space size={0}>
                      <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(a)} />
                      {!a.system_key && !a.used && (
                        <Button
                          type="text"
                          danger
                          icon={<DeleteOutlined />}
                          aria-label={t('common.delete')}
                          onClick={() => confirm({ title: t('acc.deleteAccount', { name: a.name }), okText: t('common.delete'), request: () => api.delete(`${URL}/${a.id}`) })}
                        />
                      )}
                    </Space>
                  ),
              },
            ].filter(Boolean)}
          />
        )}
      </Card>
      {editing && <AccountDrawer account={editing.id ? editing : null} type={type} onClose={() => setEditing(null)} />}
    </>
  )
}
