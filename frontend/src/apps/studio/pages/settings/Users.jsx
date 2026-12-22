import { useState } from 'react'
import { App, Button, Col, Dropdown, Form, Input, InputNumber, Row, Select, Tabs, Tag, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, KeyOutlined, MoreOutlined, PlusOutlined, SafetyCertificateOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import RolePermissions from './RolePermissions'

const KEY = ['studio', 'users']
const PANEL_COLORS = { studio: 'blue', staff: 'cyan', reseller: 'purple' }
const PASSWORD_RULE = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/

// সেটিংস → ইউজার ও রোল
export default function Users() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [form, setForm] = useState(null) // { user? } — ইউজার তৈরি/এডিট ড্রয়ার
  const { data: options } = useQuery({
    queryKey: [...KEY, 'options'],
    queryFn: async () => (await api.get('/studio/users/options')).data.data,
  })

  return (
    <>
      <PageHeader
        title={t('menu.users')}
        extra={
          can('users.manage') && (
            <Button type="primary" icon={<PlusOutlined />} disabled={!options} onClick={() => setForm({})}>
              {t('users.add')}
            </Button>
          )
        }
      />
      <Tabs
        items={[
          { key: 'users', label: t('users.tabUsers'), children: <UserTable options={options} onEdit={(user) => setForm({ user })} /> },
          { key: 'roles', label: t('users.tabRoles'), children: <RolePermissions /> },
        ]}
      />
      {form && <UserDrawer user={form.user} options={options} onClose={() => setForm(null)} />}
    </>
  )
}

function UserTable({ options, onEdit }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()
  const [filters, setFilters] = useState({})
  const [resetUser, setResetUser] = useState(null)
  const set = (name) => (value) => setFilters((f) => ({ ...f, [name]: value }))

  function confirmDelete(user, { title, content, okText, path }) {
    modal.confirm({
      title,
      content,
      okText,
      okButtonProps: { danger: true },
      cancelText: t('common.cancel'),
      onOk: async () => {
        try {
          const res = await api.delete(`/studio/users/${user.id}${path}`)
          message.success(res.data.message)
          queryClient.invalidateQueries({ queryKey: KEY })
        } catch (e) {
          message.error(apiErrorMessage(e))
        }
      },
    })
  }

  function menuFor(user) {
    return {
      items: [
        { key: 'edit', icon: <EditOutlined />, label: t('common.edit') },
        // নিজের পাসওয়ার্ড ও 2FA প্রোফাইল পেজে
        ...(user.is_self
          ? []
          : [
              { key: 'password', icon: <KeyOutlined />, label: t('users.resetPassword') },
              user.two_factor_enabled && { key: '2fa', icon: <SafetyCertificateOutlined />, label: t('users.resetTwoFactor') },
              { type: 'divider' },
              { key: 'delete', icon: <DeleteOutlined />, label: t('common.delete'), danger: true },
            ].filter(Boolean)),
      ],
      onClick: ({ key }) => {
        if (key === 'edit') onEdit(user)
        if (key === 'password') setResetUser(user)
        if (key === '2fa') {
          confirmDelete(user, {
            title: t('users.resetTwoFactorTitle', { name: user.name }),
            content: t('users.resetTwoFactorText'),
            okText: t('users.resetTwoFactor'),
            path: '/two-factor',
          })
        }
        if (key === 'delete') {
          confirmDelete(user, {
            title: t('users.deleteTitle', { name: user.name }),
            content: t('users.deleteText'),
            okText: t('common.delete'),
            path: '',
          })
        }
      },
    }
  }

  const columns = [
    {
      title: t('common.name'),
      key: 'name',
      render: (_, u) => (
        <>
          <div style={{ fontWeight: 600 }}>
            {u.name} {u.is_self && <Tag>{t('users.you')}</Tag>}
          </div>
          {u.reseller && <Typography.Text type="secondary">{u.reseller.name}</Typography.Text>}
        </>
      ),
    },
    {
      title: t('users.contact'),
      key: 'contact',
      render: (_, u) => (
        <>
          <div>{u.mobile || '—'}</div>
          {u.email && <Typography.Text type="secondary">{u.email}</Typography.Text>}
        </>
      ),
    },
    {
      title: t('profile.role'),
      key: 'role',
      render: (_, u) => u.role && <Tag color={PANEL_COLORS[u.panel]}>{t(`roles.${u.role}`, u.role)}</Tag>,
    },
    { title: t('profile.branch'), key: 'branch', render: (_, u) => u.branch?.name || t('common.allBranches') },
    { title: t('common.status'), key: 'status', render: (_, u) => <StatusTag status={u.status} /> },
    {
      title: '2FA',
      key: '2fa',
      render: (_, u) =>
        u.panel !== 'studio' ? '—' : u.two_factor_enabled ? <Tag color="success">{t('profile.on')}</Tag> : u.two_factor_mandatory ? <Tag color="warning">{t('users.twoFactorPending')}</Tag> : <Tag>{t('profile.off')}</Tag>,
    },
    { title: t('users.lastLogin'), key: 'last_login', render: (_, u) => <DateText value={u.last_login_at} /> },
    can('users.manage') && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, u) =>
        (u.can_manage || u.is_self) && (
          <Dropdown menu={menuFor(u)} trigger={['click']}>
            <Button type="text" icon={<MoreOutlined />} aria-label={t('common.actions')} />
          </Dropdown>
        ),
    },
  ].filter(Boolean)

  return (
    <>
      <DataTable
        url="/studio/users"
        queryKey={[...KEY, 'list']}
        filters={filters}
        columns={columns}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('users.search')} style={{ width: 260 }} onSearch={set('search')} />
            <Select
              allowClear
              placeholder={t('users.panel')}
              style={{ width: 150 }}
              onChange={set('panel')}
              options={['studio', 'staff', 'reseller'].map((value) => ({ value, label: t(`panels.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('profile.role')}
              style={{ width: 160 }}
              onChange={set('role')}
              options={options?.roles.map(({ name }) => ({ value: name, label: t(`roles.${name}`, name) }))}
            />
            {options?.all_branches && options.branches.length > 0 && (
              <Select
                allowClear
                placeholder={t('profile.branch')}
                style={{ width: 180 }}
                onChange={set('branch_id')}
                options={options.branches.map((b) => ({ value: b.id, label: b.name }))}
              />
            )}
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 130 }}
              onChange={set('status')}
              options={['active', 'inactive'].map((value) => ({ value, label: t(`status.${value}`) }))}
            />
          </>
        }
      />
      {resetUser && (
        <FormDrawer
          title={`${t('users.resetPassword')} — ${resetUser.name}`}
          onSubmit={(values) => api.put(`/studio/users/${resetUser.id}/password`, values)}
          onClose={() => setResetUser(null)}
        >
          <Typography.Paragraph type="secondary">{t('users.resetPasswordHelp')}</Typography.Paragraph>
          <PasswordField label={t('profile.newPassword')} />
        </FormDrawer>
      )}
    </>
  )
}

function PasswordField({ label }) {
  const { t } = useTranslation()
  return (
    <Form.Item
      name="password"
      label={label}
      extra={t('users.passwordHelp')}
      rules={[
        { required: true, message: t('login.required') },
        { pattern: PASSWORD_RULE, message: t('users.passwordHelp') },
      ]}
    >
      <Input.Password autoComplete="new-password" />
    </Form.Item>
  )
}

function UserDrawer({ user, options, onClose }) {
  const { t } = useTranslation()
  const { refresh } = useAuth()
  const queryClient = useQueryClient()
  const self = !!user?.is_self

  // রোলের তালিকা প্যানেল অনুযায়ী ভাগ করা; রিসেলার ↔ অন্য রোল বদলানো যায় না
  const isReseller = user?.panel === 'reseller'
  const roleOptions = ['studio', 'staff', 'reseller']
    .filter((panel) => !user || (panel === 'reseller') === isReseller)
    .map((panel) => ({
      label: t(`panels.${panel}`),
      options: options.roles
        .filter((r) => r.panel === panel && r.assignable)
        .map((r) => ({ value: r.name, label: t(`roles.${r.name}`, r.name) })),
    }))
    .filter((group) => group.options.length)

  const branchOptions = options.branches
    .filter((b) => b.status === 'active' || b.id === user?.branch_id)
    .map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))

  async function submit(values) {
    // Select খালি করলে undefined হয়; null না পাঠালে পরিবর্তনটা হারিয়ে যায়
    const body = self ? values : { ...values, branch_id: values.branch_id ?? null }
    const res = user ? await api.put(`/studio/users/${user.id}`, body) : await api.post('/studio/users', body)
    queryClient.invalidateQueries({ queryKey: KEY })
    if (self) refresh()
    return res
  }

  return (
    <FormDrawer
      title={user ? `${t('users.edit')} — ${user.name}` : t('users.add')}
      initialValues={
        user ?? {
          status: 'active',
          branch_id: options.all_branches ? undefined : options.branches[0]?.id,
          reseller: { commission_type: 'percent', commission_value: 0, credit_limit: 0 },
        }
      }
      onSubmit={submit}
      onClose={onClose}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="mobile" label={t('login.mobile')}>
        <Input inputMode="tel" placeholder="01XXXXXXXXX" />
      </Form.Item>
      <Form.Item name="email" label={t('profile.email')}>
        <Input inputMode="email" />
      </Form.Item>

      {!self && (
        <>
          <Form.Item name="role" label={t('profile.role')} rules={[{ required: true, message: t('login.required') }]}>
            <Select options={roleOptions} listHeight={480} />
          </Form.Item>
          <Form.Item noStyle dependencies={['role']}>
            {({ getFieldValue }) => getFieldValue('role') === 'reseller' && <ResellerFields />}
          </Form.Item>
          <Form.Item name="branch_id" label={t('profile.branch')} extra={options.all_branches && t('users.branchHelp')}>
            <Select allowClear={options.all_branches} disabled={!options.all_branches} placeholder={t('common.allBranches')} options={branchOptions} />
          </Form.Item>
          <Form.Item name="status" label={t('common.status')} extra={t('users.statusHelp')}>
            <Select options={['active', 'inactive'].map((value) => ({ value, label: t(`status.${value}`) }))} />
          </Form.Item>
        </>
      )}
      {!user && <PasswordField label={t('login.password')} />}
    </FormDrawer>
  )
}

function ResellerFields() {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <>
      <Form.Item name={['reseller', 'name']} label={t('reseller.businessName')} rules={required}>
        <Input maxLength={150} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name={['reseller', 'commission_type']} label={t('users.commissionType')} rules={required}>
            <Select options={['percent', 'fixed'].map((value) => ({ value, label: t(`users.commission.${value}`) }))} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name={['reseller', 'commission_value']} label={t('users.commissionValue')} rules={required}>
            <InputNumber min={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name={['reseller', 'credit_limit']} label={t('reseller.creditLimit')} rules={required}>
        <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
    </>
  )
}
