import { useState } from 'react'
import { App, Button, Col, Form, Input, InputNumber, Row, Select, Tabs, Tag, Tooltip, TreeSelect, Typography } from 'antd'
import { KeyOutlined, LogoutOutlined, PlusOutlined, SafetyCertificateOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { bulkToggle } from '@/components/table/bulkToggle'
import RolePermissions from './RolePermissions'
import { useSearchParams } from 'react-router-dom'
import { term } from '@/utils/bangla'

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
  const [params] = useSearchParams() // ?q= রিসেলারের তালিকা থেকে
  const [filters, setFilters, view] = useFilters(params.get('q') ? null : 'users', { search: params.get('q') || undefined })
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
        // নিজের পাসওয়ার্ড ও 2FA প্রোফাইল পেজে
        ...(user.is_self
          ? []
          : [
              { key: 'password', icon: <KeyOutlined />, label: t('users.resetPassword') },
              { key: 'logout', icon: <LogoutOutlined />, label: t('security.forceLogout') },
              user.two_factor_enabled && { key: '2fa', icon: <SafetyCertificateOutlined />, label: t('users.resetTwoFactor') },
            ].filter(Boolean)),
      ],
      onClick: ({ key }) => {
        if (key === 'password') setResetUser(user)
        if (key === 'logout') {
          confirmDelete(user, {
            title: t('security.forceLogoutTitle', { name: user.name }),
            content: t('security.forceLogoutText'),
            okText: t('security.forceLogout'),
            path: '/sessions',
          })
        }
        if (key === '2fa') {
          confirmDelete(user, {
            title: t('users.resetTwoFactorTitle', { name: user.name }),
            content: t('users.resetTwoFactorText'),
            okText: t('users.resetTwoFactor'),
            path: '/two-factor',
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
      render: (_, u) =>
        u.role && (
          <>
            <Tag color={PANEL_COLORS[u.panel]}>{t(`roles.${u.role}`, u.role)}</Tag>
            {u.permissions?.length > 0 && (
              <Tooltip title={u.permissions.map((p) => t(`perm.${p}`, p)).join(', ')}>
                <Tag>{t('users.extraCount', { n: u.permissions.length })}</Tag>
              </Tooltip>
            )}
            {(u.scope_zone_ids?.length > 0 || u.scope_area_ids?.length > 0) && <Tag color="gold">{t('users.scoped')}</Tag>}
          </>
        ),
    },
    { title: t('profile.branch'), key: 'branch', render: (_, u) => u.branch?.name || t('common.allBranches') },
    { title: t('common.status'), key: 'status', render: (_, u) => <StatusTag status={u.status} /> },
    {
      title: term('2FA'),
      key: '2fa',
      render: (_, u) =>
        u.panel !== 'studio' ? '—' : u.two_factor_enabled ? <Tag color="success">{t('profile.on')}</Tag> : u.two_factor_mandatory ? <Tag color="warning">{t('users.twoFactorPending')}</Tag> : <Tag>{t('profile.off')}</Tag>,
    },
    { title: t('users.lastLogin'), key: 'last_login', render: (_, u) => <DateText value={u.last_login_at} /> },
    can('users.manage') && 
      actionsColumn(t, (u) => {
        const menu = menuFor(u)
        return (
          (u.can_manage || u.is_self) && (
            <RowActions
              onEdit={() => onEdit(u)}
              toggle={!u.is_self && { active: u.status === 'active', name: u.name, url: `/studio/users/${u.id}/status`, help: t('users.statusHelp') }}
              remove={!u.is_self && { title: t('users.deleteTitle', { name: u.name }), content: t('users.deleteText'), url: `/studio/users/${u.id}` }}
              more={menu.items.map((item) => ({ ...item, onClick: () => menu.onClick({ key: item.key }) }))}
            />
          )
        )
      }),
  ].filter(Boolean)

  return (
    <>
      <DataTable
        url="/studio/users"
        queryKey={[...KEY, 'list']}
        filters={filters}
        view={view}
        bulk={can('users.manage') && bulkToggle(t, (u, active) => api.put(`/studio/users/${u.id}/status`, { active }), (u) => u.status === 'active', t('users.statusHelp'), (u) => !u.is_self)}
        columns={columns}
        toolbar={
          <>
            <Input.Search allowClear defaultValue={filters.search} placeholder={t('users.search')} style={{ width: 260 }} onSearch={set('search')} />
            <Select
              allowClear
              placeholder={t('users.panel')}
              style={{ width: 150 }}
              value={filters.panel}
              onChange={set('panel')}
              options={['studio', 'staff', 'reseller'].map((value) => ({ value, label: t(`panels.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('profile.role')}
              style={{ width: 160 }}
              value={filters.role}
              onChange={set('role')}
              options={options?.roles.map(({ name }) => ({ value: name, label: t(`roles.${name}`, name) }))}
            />
            {options?.all_branches && options.branches.length > 0 && (
              <Select
                allowClear
                placeholder={t('profile.branch')}
                style={{ width: 180 }}
                value={filters.branch_id}
                onChange={set('branch_id')}
                options={options.branches.map((b) => ({ value: b.id, label: b.name }))}
              />
            )}
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 130 }}
              value={filters.status}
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

  async function submit({ scope, ...values }) {
    // Select খালি করলে undefined হয়; null না পাঠালে পরিবর্তনটা হারিয়ে যায়
    const body = self ? values : { ...values, branch_id: values.branch_id ?? null }
    if (scope) Object.assign(body, scopeIds(scope, options))
    if (body.permissions === undefined && 'permissions' in body) body.permissions = []
    try {
      const res = user ? await api.put(`/studio/users/${user.id}`, body) : await api.post('/studio/users', body)
      queryClient.invalidateQueries({ queryKey: KEY })
      if (self) refresh()
      return res
    } catch (e) {
      // সার্ভারের scope_zone_ids / permissions.0 এররগুলো ফর্মের ঘরের নিচে দেখাতে
      const errors = e?.response?.data?.errors
      if (errors) {
        for (const key of Object.keys(errors)) {
          const field = key.startsWith('scope_') ? 'scope' : key.startsWith('permissions.') ? 'permissions' : null
          if (field) {
            errors[field] = [...(errors[field] ?? []), ...errors[key]]
            delete errors[key]
          }
        }
      }
      throw e
    }
  }

  return (
    <FormDrawer
      title={user ? `${t('users.edit')} — ${user.name}` : t('users.add')}
      initialValues={
        user
          ? { ...user, scope: [...user.scope_zone_ids.map((id) => `zone:${id}`), ...user.scope_area_ids.map((id) => `area:${id}`)] }
          : {
              status: 'active',
              branch_id: options.all_branches ? undefined : options.branches[0]?.id,
              reseller: { commission_type: 'percent', commission_value: 0, credit_limit: 0 },
              scope: [],
              permissions: [],
            }
      }
      onSubmit={submit}
      onClose={onClose}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="mobile" label={t('login.mobile')}>
        <Input inputMode="tel" placeholder={term('01XXXXXXXXX')} />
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
          <Form.Item noStyle dependencies={['role', 'branch_id']}>
            {({ getFieldValue }) => {
              const role = options.roles.find((r) => r.name === getFieldValue('role'))
              if (!role || role.panel === 'reseller') return null
              return (
                <>
                  <ScopeField options={options} branchId={getFieldValue('branch_id')} />
                  {role.panel === 'studio' && <ExtraPermissionsField options={options} role={role} />}
                </>
              )
            }}
          </Form.Item>
        </>
      )}
      {!user && <PasswordField label={t('login.password')} />}
    </FormDrawer>
  )
}

// জোন → এলাকা → সাব-এলাকা গাছ; মান 'zone:ID' / 'area:ID'
function ScopeField({ options, branchId }) {
  const { t } = useTranslation()
  const mine = options.my_scope
  const zones = options.zones.filter((z) => !branchId || z.branch_id === branchId)
  const branchCode = (id) => options.branches.find((b) => b.id === id)?.code
  const multiBranch = !branchId && new Set(zones.map((z) => z.branch_id)).size > 1
  const ids = new Set(options.areas.map((a) => a.id))
  const areaNode = (area) => {
    const children = options.areas.filter((c) => c.parent_id === area.id).map(areaNode)
    return { value: `area:${area.id}`, title: area.name, children: children.length ? children : undefined }
  }
  const treeData = zones.map((zone) => {
    // মূল এলাকা, অথবা যার মূল এলাকা তালিকায় নেই (সীমিত এডমিনের ক্ষেত্রে)
    const children = options.areas.filter((a) => a.zone_id === zone.id && (!a.parent_id || !ids.has(a.parent_id))).map(areaNode)
    return {
      value: `zone:${zone.id}`,
      title: multiBranch ? `${zone.name} (${branchCode(zone.branch_id)})` : zone.name,
      // নিজের পুরো জোন না থাকলে জোনটা দেওয়া যায় না, শুধু ভেতরের এলাকা
      disableCheckbox: !!mine && !mine.zones.includes(zone.id),
      children: children.length ? children : undefined,
    }
  })

  return (
    <Form.Item
      name="scope"
      label={t('users.scope')}
      extra={mine ? t('users.scopeHelpLimited') : t('users.scopeHelp')}
      rules={mine ? [{ required: true, type: 'array', min: 1, message: t('users.scopeRequired') }] : []}
    >
      <TreeSelect
        treeData={treeData}
        treeCheckable
        showCheckedStrategy={TreeSelect.SHOW_PARENT}
        treeDefaultExpandAll
        allowClear
        showSearch={{ treeNodeFilterProp: 'title' }}
        placeholder={t('users.scopeAll')}
        maxTagCount="responsive"
        style={{ width: '100%' }}
      />
    </Form.Item>
  )
}

// গাছের মান → API এর scope_zone_ids / scope_area_ids
function scopeIds(values, options) {
  const mine = options.my_scope
  const zones = []
  const areas = []
  for (const value of values ?? []) {
    const [type, raw] = String(value).split(':')
    const id = Number(raw)
    if (type === 'area') areas.push(id)
    else if (mine && !mine.zones.includes(id)) {
      // নিজের পুরো জোন নেই → জোনের বদলে ভেতরের এলাকাগুলো
      const listed = new Set(options.areas.map((a) => a.id))
      options.areas.filter((a) => a.zone_id === id && (!a.parent_id || !listed.has(a.parent_id))).forEach((a) => areas.push(a.id))
    } else zones.push(id)
  }
  return { scope_zone_ids: zones, scope_area_ids: [...new Set(areas)] }
}

// রোলের বাইরে শুধু এই ইউজারের জন্য অনুমতি; নিজের যা আছে শুধু তাই দেওয়া যায়
function ExtraPermissionsField({ options, role }) {
  const { t } = useTranslation()
  const grouped = {}
  options.grantable
    .filter((p) => !role.permissions.includes(p))
    .forEach((p) => {
      const group = p.split('.')[0]
      grouped[group] = [...(grouped[group] ?? []), p]
    })
  const selectOptions = Object.entries(grouped).map(([group, perms]) => ({
    label: t(`perm.${group}.title`, group),
    options: perms.map((p) => ({ value: p, label: `${t(`perm.${group}.title`, group)}: ${t(`perm.${p}`, p)}` })),
  }))
  if (!selectOptions.length) return null // রোলেই সব আছে (যেমন এডমিন)

  return (
    <Form.Item name="permissions" label={t('users.extraPermissions')} extra={t('users.extraPermissionsHelp')}>
      <Select
        mode="multiple"
        allowClear
        options={selectOptions}
        placeholder={t('users.extraNone')}
        showSearch={{ optionFilterProp: 'label' }}
        style={{ width: '100%' }}
      />
    </Form.Item>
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
