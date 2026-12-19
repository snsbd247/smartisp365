import { useState } from 'react'
import { Alert, App, Button, Card, Checkbox, Result, Space, Table, Typography } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'

const KEY = ['studio', 'roles']
const same = (a, b) => a.length === b.length && a.every((x) => b.includes(x))

// রোল × অনুমতি ম্যাট্রিক্স (শুধু Studio রোল)। শুধু সুপার এডমিন বদলাতে পারে।
export default function RolePermissions() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const [draft, setDraft] = useState({}) // { roleId: [permissions] } — এখনো সংরক্ষণ হয়নি
  const [saving, setSaving] = useState(false)
  const { data, error, isLoading } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/roles')).data.data })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />

  const roles = data?.roles.filter((r) => r.panel === 'studio') ?? []
  const isSuper = user.roles.includes('super_admin')
  const current = (role) => draft[role.id] ?? role.permissions
  const dirty = roles.filter((r) => draft[r.id] && !same(draft[r.id], r.permissions))

  function toggle(role, permission, on) {
    const [group, action] = permission.split('.')
    let next = current(role).filter((p) => p !== permission)
    if (on) {
      next.push(permission)
      if (action !== 'view' && !next.includes(`${group}.view`)) next.push(`${group}.view`)
    } else if (action === 'view') {
      next = next.filter((p) => !p.startsWith(`${group}.`)) // না দেখতে পারলে বদলাতেও পারবে না
    }
    setDraft((d) => ({ ...d, [role.id]: next }))
  }

  async function save() {
    setSaving(true)
    try {
      for (const role of dirty) {
        await api.put(`/studio/roles/${role.id}/permissions`, { permissions: draft[role.id] })
      }
      message.success(t('users.permissionsSaved'))
      await queryClient.invalidateQueries({ queryKey: KEY })
      setDraft({})
    } catch (e) {
      message.error(apiErrorMessage(e))
      queryClient.invalidateQueries({ queryKey: KEY })
    } finally {
      setSaving(false)
    }
  }

  const rows = Object.entries(data?.permission_groups ?? {}).flatMap(([group, permissions]) =>
    permissions.map((key, i) => ({ key, group, span: i === 0 ? permissions.length : 0 })),
  )

  const columns = [
    {
      title: t('users.section'),
      key: 'group',
      onCell: (row) => ({ rowSpan: row.span }),
      render: (_, row) => <strong>{t(`perm.${row.group}.title`)}</strong>,
    },
    { title: t('users.permission'), key: 'permission', render: (_, row) => t(`perm.${row.key}`) },
    ...roles.map((role) => ({
      key: role.name,
      align: 'center',
      title: (
        <>
          <div>{t(`roles.${role.name}`, role.name)}</div>
          <Typography.Text type="secondary" style={{ fontSize: 12, fontWeight: 400 }}>
            {t('users.count', { count: role.users_count })}
          </Typography.Text>
        </>
      ),
      render: (_, row) => (
        <Checkbox
          checked={current(role).includes(row.key)}
          disabled={!isSuper || !role.editable}
          aria-label={`${t(`roles.${role.name}`, role.name)} — ${t(`perm.${row.key}`)}`}
          onChange={(e) => toggle(role, row.key, e.target.checked)}
        />
      ),
    })),
  ]

  return (
    <Card styles={{ body: { padding: 16 } }}>
      <Alert type="info" showIcon title={t(isSuper ? 'users.rolesHelp' : 'users.rolesReadOnly')} style={{ marginBottom: 16 }} />
      <Table size="middle" bordered scroll={{ x: 'max-content' }} loading={isLoading} columns={columns} dataSource={rows} pagination={false} />
      {isSuper && (
        <Space style={{ marginTop: 16 }}>
          <Button type="primary" disabled={!dirty.length} loading={saving} onClick={save}>
            {t('common.save')}
          </Button>
          <Button disabled={!dirty.length || saving} onClick={() => setDraft({})}>
            {t('common.cancel')}
          </Button>
        </Space>
      )}
    </Card>
  )
}
