import { useState } from 'react'
import { Alert, Badge, Button, Card, Empty, Form, Input, Modal, Result, Space, Switch, Tabs, Tag, Tooltip, Typography } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { actionsColumn } from '@/utils/actionsColumn'
import LogSettings from './LogSettings'
import { count } from './shared'
import Syslog from './Syslog'
import { term } from '@/utils/bangla'

const URL = '/studio/btrc/sources'
const CONFIG = { pending: 'processing', done: 'success', failed: 'error' }
const STALE = 24 * 3600_000

// Studio → BTRC লগ → লগ সোর্স: কোন ডিভাইস লগ পাঠাচ্ছে, শেষ কখন এসেছে; syslog দেখা; সেটিংস
export default function Sources() {
  const { t } = useTranslation()
  const { can } = useAuth()
  return (
    <>
      <PageHeader title={t('menu.logSources')} />
      <Tabs
        destroyOnHidden
        items={[
          { key: 'list', label: t('btrc.devices'), children: <SourceList /> },
          can('btrc.search') && { key: 'syslog', label: t('btrc.syslog'), children: <Syslog /> },
          { key: 'settings', label: t('btrc.settings'), children: <LogSettings /> },
        ].filter(Boolean)}
      />
    </>
  )
}

function SourceList() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const manage = can('btrc.manage')
  const [editing, setEditing] = useState(null)
  const [script, setScript] = useState(null)
  const { data, error, isLoading, dataUpdatedAt } = useQuery({ queryKey: ['studio', 'btrc-sources'], queryFn: async () => (await api.get(URL)).data.data, refetchInterval: 15_000 })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  const { status, sources = [], unknown = [], scripts, server } = data ?? {}
  const last = (at, expected, limit) => {
    if (!at) return expected ? <Badge status="error" text={t('btrc.never')} /> : '—'
    return <Badge status={dataUpdatedAt - new Date(at) > limit ? 'error' : 'success'} text={<DateText value={at} seconds />} />
  }
  return (
    <>
      {status && !status.enabled && <Alert type="warning" showIcon title={t('btrc.offTitle')} description={t('btrc.offHelp')} style={{ marginBottom: 16 }} />}
      {status?.enabled && !status.running && <Alert type="error" showIcon title={t('btrc.notRunning')} description={t('btrc.notRunningHelp')} style={{ marginBottom: 16 }} />}
      {status?.running && <Alert type="success" showIcon title={t('btrc.isRunning')} style={{ marginBottom: 16 }} />}
      {status?.enabled && !server && <Alert type="warning" showIcon title={t('btrc.noServer')} style={{ marginBottom: 16 }} />}
      <Card
        styles={{ body: { padding: 16 } }}
        title={t('btrc.devices')}
        extra={manage && <Button icon={<PlusOutlined />} onClick={() => setEditing({ is_active: true })}>{t('btrc.addSource')}</Button>}
      >
        <ListTable
          name="log-sources"
          rowKey="id"
          loading={isLoading}
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={sources}
          locale={{ emptyText: <Empty description={t('btrc.noSources')} /> }}
          columns={[
            { title: t('common.name'), dataIndex: 'name', render: (v, s) => <><strong>{v}</strong> {!s.is_active && <Tag>{t('btrc.disabled')}</Tag>}<div style={{ fontSize: 12 }}>{t(`btrc.types.${s.type}`)} · {s.ip}</div></> },
            { title: term('Syslog'), key: 'sl', render: (_, s) => <>{last(s.syslog_at, s.is_active, STALE)}<div style={{ fontSize: 12 }}>{t('btrc.total', { count: count(s.syslog_count) })}</div></> },
            { title: term('NAT'), key: 'nat', render: (_, s) => <>{last(s.nat_at, s.expects_nat && s.is_active, 600_000)}{(s.expects_nat || s.nat_count > 0) && <div style={{ fontSize: 12 }}>{t('btrc.total', { count: count(s.nat_count) })}</div>}</> },
            {
              title: t('btrc.config'),
              key: 'cfg',
              render: (_, s) =>
                s.type !== 'router' ? <Typography.Text type="secondary">{t('btrc.byHand')}</Typography.Text> : s.config_status ? <Tooltip title={s.config_error}><Tag color={CONFIG[s.config_status]}>{t(`btrc.configStatus.${s.config_status}`)}</Tag></Tooltip> : '—',
            },
            manage && 
              actionsColumn(t, (s) => (
                <RowActions
                  onEdit={() => setEditing(s)}
                  toggle={{ active: s.is_active, name: s.name, url: `/studio/toggle/log-sources/${s.id}`, help: t('btrc.disableHelp') }}
                  remove={s.type === 'other' && { title: t('pkg.deleteTitle', { name: s.name }), url: `${URL}/${s.id}`, forever: true }}
                >
                  {s.type === 'router' && s.controls && <Button size="small" type={s.config_status === 'done' ? 'default' : 'primary'} onClick={() => run(() => api.post(`${URL}/${s.id}/configure`))}>{t('btrc.sendConfig')}</Button>}
                  <Button size="small" onClick={() => setScript(s)}>{t(s.type === 'router' ? 'btrc.script' : 'btrc.how')}</Button>
                </RowActions>
              )),
          ].filter(Boolean)}
        />
      </Card>
      {unknown.length > 0 && (
        <Card size="small" title={t('btrc.unknown')} style={{ marginTop: 16 }}>
          <Typography.Paragraph type="secondary">{t('btrc.unknownHelp')}</Typography.Paragraph>
          <Space wrap>
            {unknown.map((u) => (
              <Button key={u.ip} size="small" disabled={!manage} onClick={() => setEditing({ ip: u.ip, is_active: true, expects_nat: u.kind === 'flow' })}>
                {u.ip} ({u.kind === 'flow' ? 'NAT' : 'syslog'}, {count(u.count)})
              </Button>
            ))}
          </Space>
        </Card>
      )}
      {editing && <SourceDrawer source={editing} onClose={() => setEditing(null)} />}
      {script && (
        <Modal open title={script.name} footer={null} width={760} onCancel={() => setScript(null)}>
          {script.type === 'router' ? (
            <>
              <Typography.Paragraph>{t('btrc.scriptHelp')}</Typography.Paragraph>
              <Typography.Paragraph copyable={{ text: script.expects_nat ? scripts.router : scripts.router_syslog }}>
                <pre style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{script.expects_nat ? scripts.router : scripts.router_syslog}</pre>
              </Typography.Paragraph>
            </>
          ) : (
            <Typography.Paragraph>{t('btrc.deviceHelp', { server: server ?? '—', port: scripts.router.match(/remote-port=(\d+)/)?.[1] })}</Typography.Paragraph>
          )}
        </Modal>
      )}
    </>
  )
}

function SourceDrawer({ source, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={source.id ? `${t('common.edit')} — ${source.name}` : t('btrc.addSource')}
      initialValues={{ expects_nat: false, ...source }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = source.id ? await api.put(`${URL}/${source.id}`, values) : await api.post(URL, values)
        queryClient.invalidateQueries({ queryKey: ['studio', 'btrc-sources'] })
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="ip" label={term('IP')} rules={required} extra={t('btrc.sourceIpHelp')}>
        <Input maxLength={15} />
      </Form.Item>
      <Form.Item name="is_active" label={t('btrc.takeLogs')} valuePropName="checked">
        <Switch />
      </Form.Item>
      <Form.Item name="expects_nat" label={t('btrc.expectsNat')} valuePropName="checked" extra={t('btrc.expectsNatHelp')}>
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}
