import { useState } from 'react'
import { Alert, Button, Card, Col, DatePicker, Form, Input, InputNumber, Radio, Row, Select, Space, Switch, Table, Tag, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'

const KEY = ['studio', 'portal-notices']
const MEDIA_TYPES = ['movie', 'ftp', 'live_tv', 'other']

function NoticeDrawer({ notice, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  const [form] = Form.useForm()
  const branchId = Form.useWatch('branch_id', form)
  const zoneId = Form.useWatch('zone_id', form)
  const named = (list = []) => list.map((x) => ({ value: x.id, label: x.name }))
  const zones = options?.zones.filter((z) => !branchId || z.branch_id === branchId)
  const areas = options?.areas.filter((a) => a.zone_id === zoneId)
  const initial = {
    type: 'notice',
    panel: 'portal',
    is_active: true,
    ...notice,
    period: [notice.starts_at ? dayjs(notice.starts_at) : null, notice.ends_at ? dayjs(notice.ends_at) : null],
  }

  return (
    <FormDrawer
      title={notice.id ? t('notice.edit') : t('notice.add')}
      initialValues={initial}
      onClose={onClose}
      onSubmit={async ({ period, ...values }) => {
        const body = {
          ...values,
          branch_id: values.branch_id ?? null,
          zone_id: values.zone_id ?? null,
          area_id: values.area_id ?? null,
          starts_at: period?.[0] ? period[0].format('YYYY-MM-DD HH:mm:ss') : null,
          ends_at: period?.[1] ? period[1].format('YYYY-MM-DD HH:mm:ss') : null,
        }
        const res = notice.id ? await api.put(`/studio/portal-notices/${notice.id}`, body) : await api.post('/studio/portal-notices', body)
        queryClient.invalidateQueries({ queryKey: KEY })
        return res
      }}
    >
      <Form.Item name="title" label={t('notice.titleField')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={150} showCount />
      </Form.Item>
      <Form.Item name="type" label={t('common.type')}>
        <Radio.Group
          options={[
            { value: 'notice', label: t('notice.types.notice') },
            { value: 'marquee', label: t('notice.types.marquee') },
          ]}
        />
      </Form.Item>
      <Form.Item noStyle dependencies={['type']}>
        {({ getFieldValue }) =>
          getFieldValue('type') === 'notice' && (
            <Form.Item name="body" label={t('notice.body')}>
              <Input.TextArea rows={4} maxLength={3000} />
            </Form.Item>
          )
        }
      </Form.Item>
      <Form.Item name="panel" label={t('notice.panel')}>
        <Radio.Group options={['portal', 'reseller', 'both'].map((value) => ({ value, label: t(`notice.panels.${value}`) }))} />
      </Form.Item>
      <Typography.Paragraph type="secondary" style={{ marginTop: -8 }}>
        {t('notice.whereHelp')}
      </Typography.Paragraph>
      {options?.all_branches && options.branches.length > 1 && (
        <Form.Item name="branch_id" label={t('locations.branch')}>
          <Select allowClear placeholder={t('notice.everyone')} options={named(options.branches)} onChange={() => form.setFieldsValue({ zone_id: null, area_id: null })} />
        </Form.Item>
      )}
      <Form.Item name="zone_id" label={t('locations.zone')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('notice.everyone')} options={named(zones)} onChange={() => form.setFieldsValue({ area_id: null })} />
      </Form.Item>
      {zoneId && (
        <Form.Item name="area_id" label={t('locations.area')}>
          <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('notice.wholeZone')} options={named(areas)} />
        </Form.Item>
      )}
      <Form.Item name="period" label={t('notice.period')} extra={t('notice.periodHelp')}>
        <DatePicker.RangePicker showTime={{ format: 'hh:mm A' }} format="DD-MM-YYYY hh:mm A" allowEmpty={[true, true]} style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="is_active" label={t('notice.active')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}

function MediaDrawer({ server, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={server.id ? `${t('common.edit')} — ${server.name}` : t('notice.addMedia')}
      initialValues={{ type: 'movie', sort: 0, is_active: true, ...server }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = server.id ? await api.put(`/studio/media-servers/${server.id}`, values) : await api.post('/studio/media-servers', values)
        queryClient.invalidateQueries({ queryKey: KEY })
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="url" label="URL" rules={[{ required: true, whitespace: true, message: t('login.required') }]} extra={t('notice.urlHelp')}>
        <Input placeholder="http://10.10.10.10" />
      </Form.Item>
      <Form.Item name="type" label={t('common.type')}>
        <Select options={MEDIA_TYPES.map((value) => ({ value, label: t(`notice.media.${value}`) }))} />
      </Form.Item>
      <Form.Item name="note" label={t('notice.note')}>
        <Input maxLength={200} />
      </Form.Item>
      <Form.Item name="sort" label={t('notice.sort')}>
        <InputNumber min={0} max={999} precision={0} />
      </Form.Item>
      <Form.Item name="is_active" label={t('notice.active')} valuePropName="checked">
        <Switch />
      </Form.Item>
      <Form.Item name="on_website" label={t('notice.onWebsite')} extra={t('notice.onWebsiteHelp')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}

// Studio → পোর্টাল নোটিশ: কাস্টমার পোর্টাল/রিসেলার প্যানেলের নোটিশ ও স্ক্রল লেখা (এলাকা ধরে), মুভি/FTP সার্ভারের লিংক
export default function PortalNotices() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const { confirm } = useAction()
  const [notice, setNotice] = useState(null)
  const [server, setServer] = useState(null)
  const { data } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/portal-notices')).data.data })
  const { data: options } = useCustomerOptions()
  const nameOf = (list, id) => list?.find((x) => x.id === id)?.name
  const where = (n) => nameOf(options?.areas, n.area_id) || nameOf(options?.zones, n.zone_id) || nameOf(options?.branches, n.branch_id) || t('notice.everyone')
  const global = !user.branch // সার্ভারের লিংক সব ব্রাঞ্চের জন্য একই — শুধু ব্রাঞ্চ ছাড়া ইউজার বদলাতে পারে

  return (
    <>
      <PageHeader
        title={t('menu.portalNotices')}
        extra={
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setNotice({})}>
            {t('notice.add')}
          </Button>
        }
      />
      <Row gutter={[16, 16]}>
        <Col span={24}>
          <Card styles={{ body: { padding: 16 } }}>
            <Table
              rowKey="id"
              size="middle"
              loading={!data}
              scroll={{ x: 'max-content' }}
              dataSource={data?.notices}
              pagination={{ pageSize: 20, hideOnSinglePage: true }}
              columns={[
                {
                  title: t('notice.titleField'),
                  dataIndex: 'title',
                  render: (title, n) => (
                    <div style={{ maxWidth: 420 }}>
                      <strong>{title}</strong>
                      {n.body && (
                        <Typography.Paragraph type="secondary" ellipsis={{ rows: 2 }} style={{ margin: 0 }}>
                          {n.body}
                        </Typography.Paragraph>
                      )}
                    </div>
                  ),
                },
                { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag color={v === 'marquee' ? 'gold' : 'blue'}>{t(`notice.types.${v}`)}</Tag> },
                { title: t('notice.panel'), dataIndex: 'panel', render: (v) => t(`notice.panels.${v}`) },
                { title: t('notice.where'), key: 'where', render: (_, n) => where(n) },
                {
                  title: t('notice.period'),
                  key: 'period',
                  render: (_, n) => (
                    <span style={{ fontSize: 13 }}>
                      {n.starts_at ? <DateText value={n.starts_at} /> : t('notice.now')} → {n.ends_at ? <DateText value={n.ends_at} /> : t('notice.noEnd')}
                    </span>
                  ),
                },
                {
                  title: t('common.status'),
                  dataIndex: 'live',
                  render: (live, n) => (live ? <Tag color="success">{t('notice.showing')}</Tag> : <Tag>{t(n.is_active ? 'notice.notShowing' : 'status.inactive')}</Tag>),
                },
                {
                  title: t('common.actions'),
                  key: 'actions',
                  render: (_, n) => (
                    <Space>
                      <Button size="small" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setNotice(n)} />
                      <Button
                        size="small"
                        danger
                        icon={<DeleteOutlined />}
                        aria-label={t('common.delete')}
                        onClick={() => confirm({ title: t('notice.deleteTitle'), content: n.title, request: () => api.delete(`/studio/portal-notices/${n.id}`) })}
                      />
                    </Space>
                  ),
                },
              ]}
            />
          </Card>
        </Col>
        <Col span={24}>
          <Card
            title={t('notice.mediaTitle')}
            extra={
              global && (
                <Button icon={<PlusOutlined />} onClick={() => setServer({})}>
                  {t('notice.addMedia')}
                </Button>
              )
            }
          >
            <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
              {t('notice.mediaHelp')}
            </Typography.Paragraph>
            {!global && <Alert type="info" showIcon title={t('notice.mediaGlobalOnly')} style={{ marginBottom: 12 }} />}
            <Table
              rowKey="id"
              size="small"
              loading={!data}
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={data?.media}
              columns={[
                { title: t('common.name'), dataIndex: 'name', render: (v) => <strong>{v}</strong> },
                { title: 'URL', dataIndex: 'url' },
                { title: t('common.type'), dataIndex: 'type', render: (v) => t(`notice.media.${v}`) },
                { title: t('notice.note'), dataIndex: 'note' },
                { title: t('common.status'), dataIndex: 'is_active', render: (v) => <Tag color={v ? 'success' : 'default'}>{t(v ? 'status.active' : 'status.inactive')}</Tag> },
                global && {
                  title: t('common.actions'),
                  key: 'actions',
                  render: (_, s) => (
                    <Space>
                      <Button size="small" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setServer(s)} />
                      <Button
                        size="small"
                        danger
                        icon={<DeleteOutlined />}
                        aria-label={t('common.delete')}
                        onClick={() => confirm({ title: t('notice.deleteMedia', { name: s.name }), request: () => api.delete(`/studio/media-servers/${s.id}`) })}
                      />
                    </Space>
                  ),
                },
              ].filter(Boolean)}
            />
          </Card>
        </Col>
      </Row>
      {notice && <NoticeDrawer notice={notice} onClose={() => setNotice(null)} />}
      {server && <MediaDrawer server={server} onClose={() => setServer(null)} />}
    </>
  )
}
