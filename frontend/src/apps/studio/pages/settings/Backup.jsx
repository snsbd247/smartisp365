import { useState } from 'react'
import { Alert, App, Button, Card, Col, Form, Input, Modal, Result, Row, Select, Skeleton, Space, Tag, Tooltip, Typography } from 'antd'
import { CloudOutlined, CloudUploadOutlined, DownloadOutlined, KeyOutlined, LaptopOutlined } from '@ant-design/icons'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { API_ORIGIN } from '@/config'
import { BACKUPS_KEY, useBackupStatus } from '@/hooks/useBackupStatus'
import { formatBytes } from '@/utils/formatBytes'

const STATUS_COLORS = { running: 'processing', success: 'success', failed: 'error', deleted: 'default' }

// সেটিংস → ব্যাকআপ (UI.md "Backup Dashboard")। রিস্টোর ইচ্ছা করেই এখানে নেই: deploy/backup/README.md
export default function Backup() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [filters, setFilters] = useState({})
  const [keyAction, setKeyAction] = useState(null) // create / reveal
  const { data: status, error } = useBackupStatus()

  const runNow = useMutation({
    mutationFn: () => api.post('/studio/backups'),
    onSuccess: (res) => message.success(res.data.message),
    onError: (e) => message.error(apiErrorMessage(e)),
    onSettled: () => queryClient.invalidateQueries({ queryKey: BACKUPS_KEY }),
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!status) return <Skeleton active />

  const manage = can('backup.manage')
  const isSuper = user.roles.includes('super_admin')

  const columns = [
    { title: t('audit.time'), key: 'time', render: (_, r) => <DateText value={r.started_at} /> },
    {
      title: t('common.type'),
      key: 'type',
      render: (_, r) => (
        <>
          {t(`backup.types.${r.type}`)}
          {r.type === 'files' && <Typography.Text type="secondary"> ({t(r.is_full ? 'backup.full' : 'backup.changedOnly')})</Typography.Text>}
          <br />
          <Typography.Text type="secondary" style={{ fontSize: 12 }}>
            {r.trigger === 'scheduled' ? t('backup.scheduled') : r.created_by || t('backup.manual')}
          </Typography.Text>
        </>
      ),
    },
    { title: t('backup.size'), key: 'size', align: 'right', render: (_, r) => formatBytes(r.size_bytes) },
    { title: t('common.status'), key: 'status', render: (_, r) => <Tag color={STATUS_COLORS[r.status]}>{t(`backup.statuses.${r.status}`)}</Tag> },
    {
      title: t('backup.location'),
      key: 'location',
      render: (_, r) =>
        r.has_local || r.on_drive ? (
          <Space size={4} wrap>
            {r.has_local && <Tag icon={<LaptopOutlined />}>{t('backup.local')}</Tag>}
            {r.on_drive && <Tag icon={<CloudOutlined />}>Drive</Tag>}
            {r.upload_error && !r.on_drive && <Tag color="warning">{t('backup.uploadFailed')}</Tag>}
          </Space>
        ) : (
          '—'
        ),
    },
    {
      title: 'SHA-256',
      key: 'sha256',
      render: (_, r) =>
        r.sha256 ? (
          <Typography.Text code copyable={{ text: r.sha256 }}>
            {r.sha256.slice(0, 10)}…
          </Typography.Text>
        ) : (
          '—'
        ),
    },
    {
      title: t('common.actions'),
      key: 'actions',
      render: (_, r) =>
        manage && r.has_local ? (
          <Tooltip title={t('backup.download')}>
            <Button icon={<DownloadOutlined />} aria-label={t('backup.download')} href={`${API_ORIGIN}/api/v1/studio/backups/${r.id}/download`} />
          </Tooltip>
        ) : null,
    },
  ]

  return (
    <>
      <PageHeader
        title={t('menu.backup')}
        extra={
          manage && (
            <Button
              type="primary"
              icon={<CloudUploadOutlined />}
              disabled={!status.key_created || status.running}
              loading={runNow.isPending || status.running}
              onClick={() => runNow.mutate()}
            >
              {t(status.running ? 'backup.statuses.running' : 'backup.runNow')}
            </Button>
          )
        }
      />
      <Notices status={status} isSuper={isSuper} onCreateKey={() => setKeyAction('create')} />
      <StatusCards status={status} />
      <DataTable
        url="/studio/backups"
        queryKey={[...BACKUPS_KEY, 'list', status.running, status.last_success_at]}
        filters={filters}
        columns={columns}
        expandable={{
          rowExpandable: (r) => !!(r.error || r.upload_error),
          expandedRowRender: (r) => (
            <Typography.Text type="danger" style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
              {r.error || r.upload_error}
            </Typography.Text>
          ),
        }}
        toolbar={
          <>
            <Select
              allowClear
              placeholder={t('common.type')}
              style={{ width: 150 }}
              onChange={(type) => setFilters((f) => ({ ...f, type }))}
              options={['database', 'files'].map((value) => ({ value, label: t(`backup.types.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              onChange={(value) => setFilters((f) => ({ ...f, status: value }))}
              options={Object.keys(STATUS_COLORS).map((value) => ({ value, label: t(`backup.statuses.${value}`) }))}
            />
          </>
        }
      />
      {manage && (
        <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
          <Col xs={24} lg={12}>
            <TelegramCard status={status} />
          </Col>
          {isSuper && status.key_created && (
            <Col xs={24} lg={12}>
              <Card title="Encryption key" style={{ height: '100%' }}>
                <Typography.Paragraph>{t('backup.keyHelp')}</Typography.Paragraph>
                <Typography.Paragraph type="secondary">
                  {t('backup.fingerprint')}: <Typography.Text code>{status.key_fingerprint}</Typography.Text>
                </Typography.Paragraph>
                <Button icon={<KeyOutlined />} onClick={() => setKeyAction('reveal')}>
                  {t('backup.showKey')}
                </Button>
              </Card>
            </Col>
          )}
        </Row>
      )}
      {keyAction && <KeyModal action={keyAction} onClose={() => setKeyAction(null)} />}
    </>
  )
}

// যা যা মালিকের নজরে আনা দরকার, গুরুত্ব অনুযায়ী
function Notices({ status, isSuper, onCreateKey }) {
  const { t } = useTranslation()
  const notices = [
    !status.key_created && {
      type: 'warning',
      title: t('backup.noKey'),
      description: t(isSuper ? 'backup.noKeyHelp' : 'backup.noKeyAsk'),
      action: isSuper && (
        <Button type="primary" icon={<KeyOutlined />} onClick={onCreateKey}>
          {t('backup.createKey')}
        </Button>
      ),
    },
    status.is_stale && { type: 'error', title: t('backup.stale') },
    !status.scheduler_running && { type: 'error', title: t('backup.noScheduler'), description: t('backup.noSchedulerHelp') },
    status.restore_test?.status === 'failed' && { type: 'error', title: t('backup.restoreFailed'), description: status.restore_test.error },
    !status.drive_connected && { type: 'info', title: t('backup.noDrive'), description: t('backup.noDriveHelp') },
  ].filter(Boolean)

  return notices.map((notice) => <Alert key={notice.title} showIcon style={{ marginBottom: 12 }} {...notice} />)
}

function StatusCards({ status }) {
  const { t } = useTranslation()
  const test = status.restore_test
  const usage = status.drive_usage
  const cards = [
    { key: 'lastSuccess', value: <DateText value={status.last_success_at} /> },
    { key: 'next', value: status.scheduler_running ? <DateText value={status.next_at} /> : '—', note: t('backup.everyHours', { hours: status.interval_hours }) },
    {
      key: 'space',
      value: status.drive_connected ? (usage?.used != null ? formatBytes(usage.used) : '—') : t('backup.notConnected'),
      note: [
        status.drive_connected && usage?.total && t('backup.ofTotal', { total: formatBytes(usage.total) }),
        t('backup.localUsed', { size: formatBytes(status.local_bytes) }),
        status.drive_connected && status.pending_uploads > 0 && t('backup.pending', { count: status.pending_uploads }),
      ]
        .filter(Boolean)
        .join(' · '),
    },
    {
      key: 'restoreTest',
      value: test ? <Tag color={test.status === 'success' ? 'success' : 'error'}>{t(`backup.statuses.${test.status}`)}</Tag> : t('backup.notYet'),
      note: test ? (
        <>
          <DateText value={test.tested_at} />
          {test.status === 'success' && ` · ${t('backup.tested', { tables: test.tables_count, rows: test.rows_checked })}`}
        </>
      ) : (
        t('backup.restoreSchedule')
      ),
    },
  ]
  return (
    <Row gutter={[16, 16]} style={{ marginBottom: 16 }}>
      {cards.map((card) => (
        <Col key={card.key} xs={24} sm={12} xl={6}>
          <Card style={{ height: '100%' }} styles={{ body: { padding: 16 } }}>
            <Typography.Text type="secondary">{t(`backup.cards.${card.key}`)}</Typography.Text>
            <div style={{ fontSize: 18, fontWeight: 600, margin: '4px 0' }}>{card.value}</div>
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>
              {card.note}
            </Typography.Text>
          </Card>
        </Col>
      ))}
    </Row>
  )
}

// পাসওয়ার্ড দিয়ে key তৈরি বা দেখা। key শুধু এই মোডালের state এ থাকে, cache এ না।
function KeyModal({ action, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [key, setKey] = useState(null)
  const [busy, setBusy] = useState(false)

  async function submit(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      const res = await api.post(action === 'create' ? '/studio/backups/key' : '/studio/backups/key/reveal', values)
      setKey(res.data.data.key)
      queryClient.invalidateQueries({ queryKey: BACKUPS_KEY })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open
      title={t(action === 'create' ? 'backup.createKey' : 'backup.showKey')}
      onCancel={onClose}
      mask={{ closable: false }}
      footer={
        key ? (
          <Button type="primary" onClick={onClose}>
            {t('backup.keySaved')}
          </Button>
        ) : (
          <Space>
            <Button onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="primary" loading={busy} onClick={() => form.submit()}>
              {t(action === 'create' ? 'backup.createKey' : 'backup.showKey')}
            </Button>
          </Space>
        )
      }
    >
      {key ? (
        <>
          <Alert type="warning" showIcon title={t('backup.saveKeyNow')} description={t('backup.keyHelp')} style={{ marginBottom: 16 }} />
          <Typography.Paragraph copyable style={{ fontFamily: 'monospace', fontSize: 16, wordBreak: 'break-all', padding: 12, background: '#f5f7fa', borderRadius: 6 }}>
            {key}
          </Typography.Paragraph>
        </>
      ) : (
        <Form form={form} layout="vertical" onFinish={submit}>
          <Typography.Paragraph>{t(action === 'create' ? 'backup.createKeyIntro' : 'backup.keyHelp')}</Typography.Paragraph>
          <Form.Item name="password" label={t('backup.yourPassword')} rules={[{ required: true, message: t('login.required') }]}>
            <Input.Password autoFocus autoComplete="current-password" />
          </Form.Item>
        </Form>
      )}
    </Modal>
  )
}

function TelegramCard({ status }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [busy, setBusy] = useState(null)

  async function run(name, request) {
    clearFormErrors(form)
    setBusy(name)
    try {
      const res = await request()
      message.success(res.data.message)
      if (name === 'save') form.resetFields(['bot_token'])
      queryClient.invalidateQueries({ queryKey: [...BACKUPS_KEY, 'status'] })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  return (
    <Card title={t('backup.telegram')} extra={status.telegram_configured && <Tag color="success">{t('status.active')}</Tag>} style={{ height: '100%' }}>
      <Typography.Paragraph type="secondary">{t('backup.telegramHelp')}</Typography.Paragraph>
      <Form
        form={form}
        layout="vertical"
        initialValues={{ chat_id: status.telegram_chat_id }}
        onFinish={(values) => run('save', () => api.put('/studio/backups/telegram', values))}
        autoComplete="off"
      >
        <Form.Item name="bot_token" label="Bot token" rules={[{ required: !status.telegram_configured, message: t('login.required') }]}>
          <Input.Password autoComplete="new-password" placeholder={status.telegram_configured ? t('backup.tokenSaved') : '123456789:AA…'} />
        </Form.Item>
        <Form.Item name="chat_id" label="Chat ID" rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
          <Input placeholder="-1001234567890" />
        </Form.Item>
        <Space wrap>
          <Button type="primary" htmlType="submit" loading={busy === 'save'}>
            {t('common.save')}
          </Button>
          <Button disabled={!status.telegram_configured} loading={busy === 'test'} onClick={() => run('test', () => api.post('/studio/backups/telegram/test'))}>
            {t('backup.sendTest')}
          </Button>
        </Space>
      </Form>
    </Card>
  )
}
