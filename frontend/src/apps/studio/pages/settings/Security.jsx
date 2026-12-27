import { Alert, App, Button, Card, DatePicker, Input, Result, Select, Tabs, Tag, Typography } from 'antd'
import { LogoutOutlined, ReloadOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import ListTable from '@/components/table/ListTable'
import { useFilters } from '@/hooks/useFilters'
import { rangeOf } from '@/utils/range'
import LoginStatusTag from '../../components/LoginStatusTag'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'security']
const LOGIN_STATUSES = ['success', 'failed', 'denied', 'two_factor_failed', 'throttled']

// সেটিংস → লগিন ও অনলাইন: এখন কে কে লগিন আছে (জোর করে লগআউট) আর সব প্যানেলের লগিন চেষ্টার ইতিহাস
export default function Security() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const items = [
    can('users.view') && { key: 'online', label: t('security.tabOnline'), children: <OnlineUsers /> },
    can('audit.view') && { key: 'logins', label: t('security.tabLogins'), children: <LoginHistory /> },
  ].filter(Boolean)

  return (
    <>
      <PageHeader title={t('menu.security')} />
      <Tabs items={items} />
    </>
  )
}

function OnlineUsers() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()
  const { data, error, isFetching, refetch } = useQuery({
    queryKey: [...KEY, 'sessions'],
    queryFn: async () => (await api.get('/studio/sessions')).data,
    refetchInterval: 60_000,
  })

  function forceLogout(user) {
    modal.confirm({
      title: t('security.forceLogoutTitle', { name: user.name }),
      content: t('security.forceLogoutText'),
      okText: t('security.forceLogout'),
      okButtonProps: { danger: true },
      cancelText: t('common.cancel'),
      onOk: async () => {
        try {
          const res = await api.delete(`/studio/users/${user.id}/sessions`)
          message.success(res.data.message)
          queryClient.invalidateQueries({ queryKey: KEY })
        } catch (e) {
          message.error(apiErrorMessage(e))
        }
      },
    })
  }

  if (error) return <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />

  const rows = data?.data ?? []
  const people = new Set(rows.map((s) => s.user.id)).size
  const columns = [
    {
      title: t('audit.user'),
      key: 'user',
      render: (_, s) => (
        <>
          <div style={{ fontWeight: 600 }}>
            {s.user.name} {s.current && <Tag color="blue">{t('security.thisDevice')}</Tag>}
          </div>
          <Typography.Text type="secondary">
            {[t(`roles.${s.user.role}`, s.user.role ?? ''), s.user.branch].filter(Boolean).join(' · ')}
          </Typography.Text>
        </>
      ),
    },
    { title: t('users.panel'), key: 'panel', render: (_, s) => (s.user.panel ? t(`panels.${s.user.panel}`) : '—') },
    { title: t('security.device'), key: 'device', render: (_, s) => s.device || '—' },
    { title: term('IP'), key: 'ip', render: (_, s) => s.ip || '—' },
    { title: t('security.lastActive'), key: 'last', render: (_, s) => <DateText value={s.last_activity} /> },
    can('users.manage') && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, s) =>
        s.can_logout && (
          <Button size="small" danger icon={<LogoutOutlined />} onClick={() => forceLogout(s.user)}>
            {t('security.forceLogout')}
          </Button>
        ),
    },
  ].filter(Boolean)

  return (
    <Card styles={{ body: { padding: 16 } }}>
      <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 12 }}>
        <Typography.Text type="secondary">
          {data ? t('security.onlineHelp', { n: people, sessions: rows.length, min: data.meta?.minutes ?? 120 }) : ''}
        </Typography.Text>
        <Button icon={<ReloadOutlined />} loading={isFetching} onClick={() => refetch()}>
          {t('common.refresh')}
        </Button>
      </div>
      <ListTable
        title={t('security.tabOnline')}
        name="sessions"
        rowKey="key"
        size="middle"
        scroll={{ x: 'max-content' }}
        loading={isFetching && !data}
        columns={columns}
        dataSource={rows}
        pagination={rows.length > 50 ? { pageSize: 50, showSizeChanger: false } : false}
        locale={{ emptyText: t('security.nobody') }}
      />
    </Card>
  )
}

function LoginHistory() {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('logins')
  const set = (name) => (value) => setFilters((f) => ({ ...f, [name]: value }))

  const columns = [
    { title: t('audit.time'), key: 'time', render: (_, a) => <DateText value={a.created_at} /> },
    {
      title: t('audit.user'),
      key: 'who',
      render: (_, a) => (
        <>
          <div style={{ fontWeight: 600 }}>{a.user?.name ?? a.customer?.name ?? '—'}</div>
          <Typography.Text type="secondary">
            {a.user ? t(`roles.${a.user.role}`, a.user.role ?? '') : a.customer ? a.customer.code : t('security.unknown')}
          </Typography.Text>
        </>
      ),
    },
    { title: t('security.login'), key: 'login', render: (_, a) => a.login || '—' },
    { title: t('users.panel'), key: 'panel', render: (_, a) => t(`panels.${a.panel}`, a.panel) },
    { title: t('security.result'), key: 'status', render: (_, a) => <LoginStatusTag status={a.status} /> },
    { title: t('security.device'), key: 'device', render: (_, a) => a.device || '—' },
    { title: term('IP'), key: 'ip', render: (_, a) => a.ip || '—' },
  ]

  return (
    <>
      <Alert type="info" showIcon title={t('security.loginsHelp')} style={{ marginBottom: 12 }} />
      <DataTable
        url="/studio/login-activities"
        queryKey={[...KEY, 'logins']}
        filters={filters}
        view={view}
        columns={columns}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('security.search')} style={{ width: 240 }} defaultValue={filters.search} onSearch={set('search')} />
            <Select
              allowClear
              placeholder={t('security.result')}
              style={{ width: 170 }}
              value={filters.status}
              onChange={set('status')}
              options={LOGIN_STATUSES.map((value) => ({ value, label: t(`security.statuses.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('users.panel')}
              style={{ width: 170 }}
              value={filters.panel}
              onChange={set('panel')}
              options={['studio', 'staff', 'reseller', 'portal'].map((value) => ({ value, label: t(`panels.${value}`) }))}
            />
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              value={rangeOf(filters)}
              onChange={(range) =>
                setFilters((f) => ({ ...f, from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') }))
              }
            />
          </>
        }
      />
    </>
  )
}
