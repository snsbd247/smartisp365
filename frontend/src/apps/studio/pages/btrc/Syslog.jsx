import { useState } from 'react'
import dayjs from 'dayjs'
import { Alert, App, Button, Card, DatePicker, Form, Input, Select, Table, Tag } from 'antd'
import { SearchOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import { FORMAT } from './shared'
import { useUnlock } from './useUnlock'

const COLORS = ['red', 'red', 'red', 'volcano', 'orange', 'blue', 'default', 'default']

// ডিভাইসের syslog: সময়, ডিভাইস ও লেখা দিয়ে খোঁজা; একবারে শেষ ৫০০ টা
export default function Syslog() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { guard, unlockModal } = useUnlock()
  const [busy, setBusy] = useState(false)
  const [found, setFound] = useState(null)
  const { data } = useQuery({ queryKey: ['studio', 'btrc-sources'], queryFn: async () => (await api.get('/studio/btrc/sources')).data.data })

  async function search({ period, ...v }) {
    setBusy(true)
    try {
      const res = await guard(() => api.get('/studio/btrc/syslog', { params: { ...v, search: v.search?.trim() || undefined, from: period[0].format(FORMAT), to: period[1].format(FORMAT) } }))
      if (res) setFound({ rows: res.data.data, limited: res.data.meta?.limited })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card styles={{ body: { padding: 16 } }}>
      <Form layout="inline" onFinish={search} initialValues={{ period: [dayjs().subtract(1, 'hour'), dayjs().endOf('day')] }} style={{ rowGap: 8, marginBottom: 16 }}>
        <Form.Item name="period" rules={[{ required: true, message: t('login.required') }]}>
          <DatePicker.RangePicker showTime format="DD-MM-YYYY HH:mm" />
        </Form.Item>
        <Form.Item name="log_source_id">
          <Select allowClear placeholder={t('btrc.allDevices')} style={{ width: 180 }} options={(data?.sources ?? []).map((s) => ({ value: s.id, label: s.name }))} />
        </Form.Item>
        <Form.Item name="severity">
          <Select allowClear placeholder={t('btrc.severity')} style={{ width: 170 }} options={[3, 4, 5].map((value) => ({ value, label: t(`btrc.severities.${value}`) }))} />
        </Form.Item>
        <Form.Item name="search">
          <Input allowClear placeholder={t('btrc.syslogSearch')} maxLength={100} style={{ width: 220 }} />
        </Form.Item>
        <Button type="primary" htmlType="submit" icon={<SearchOutlined />} loading={busy}>
          {t('btrc.search')}
        </Button>
      </Form>
      {found?.limited && <Alert type="info" showIcon title={t('btrc.limited500')} style={{ marginBottom: 12 }} />}
      {found && (
        <Table
          size="small"
          dataSource={found.rows.map((r, key) => ({ ...r, key }))}
          pagination={{ pageSize: 100, hideOnSinglePage: true, showSizeChanger: false }}
          scroll={{ x: 'max-content' }}
          columns={[
            { title: t('btrc.time'), dataIndex: 'logged_at', render: (v) => <DateText value={v.replace(' ', 'T')} seconds /> },
            { title: t('btrc.device'), dataIndex: 'source' },
            { title: t('btrc.topic'), dataIndex: 'topics', render: (v, r) => (v ? <Tag color={COLORS[r.severity]}>{v}</Tag> : '—') },
            { title: t('btrc.message'), dataIndex: 'message', render: (v) => <div style={{ whiteSpace: 'normal', minWidth: 300, overflowWrap: 'anywhere' }}>{v}</div> },
          ]}
        />
      )}
      {unlockModal}
    </Card>
  )
}
