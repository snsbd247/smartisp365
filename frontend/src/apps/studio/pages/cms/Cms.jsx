import { lazy, Suspense, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Alert, App, Badge, Button, Card, Col, Form, Input, InputNumber, Result, Row, Segmented, Skeleton, Space, Switch, Table, Tabs, Tag, Typography } from 'antd'
import { CheckOutlined, DeleteOutlined, EditOutlined, ExportOutlined, PlusOutlined, UndoOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { APP_PATH } from '@/config'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import ImageField from './ImageField'
import PageForm from './PageForm'
import SiteTexts from './SiteTexts'

const CoverageMap = lazy(() => import('@/components/site/CoverageMap'))
const KEY = ['studio', 'cms']
const siteUrl = (path) => `${APP_PATH}/${path}`

const OnTag = ({ on }) => {
  const { t } = useTranslation()
  return <Tag color={on ? 'success' : 'default'}>{t(on ? 'status.active' : 'status.inactive')}</Tag>
}

function RowButtons({ onEdit, onDelete, extra }) {
  const { t } = useTranslation()
  return (
    <Space>
      {extra}
      <Button size="small" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={onEdit} />
      <Button size="small" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={onDelete} />
    </Space>
  )
}

const AddBar = ({ show, label, onClick }) =>
  show && (
    <Button type="primary" icon={<PlusOutlined />} onClick={onClick} style={{ marginBottom: 12 }}>
      {label}
    </Button>
  )

function Pages({ type, manage }) {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [open, setOpen] = useState(null)
  return (
    <>
      <AddBar show={manage} label={t(`cms.new_${type}`)} onClick={() => setOpen({})} />
      <DataTable
        url={`/studio/cms/pages?type=${type}`}
        queryKey={[...KEY, 'pages', type]}
        columns={[
          { title: t('cms.titleField'), dataIndex: 'title', render: (v) => <strong>{v}</strong> },
          type === 'page' && { title: t('cms.inMenu'), dataIndex: 'in_menu', render: (v, r) => (v ? `${t('common.yes')} (${r.sort})` : '—') },
          { title: t('common.status'), dataIndex: 'status', render: (v, r) => (v === 'published' ? <Tag color={new Date(r.published_at) > new Date() ? 'gold' : 'success'}>{t(new Date(r.published_at) > new Date() ? 'cms.scheduled' : 'cms.published')}</Tag> : <Tag>{t('cms.draft')}</Tag>) },
          { title: t('cms.publishAt'), dataIndex: 'published_at', render: (v) => <DateText value={v} /> },
          {
            title: t('common.actions'),
            key: 'actions',
            render: (_, r) => {
              const view = r.status === 'published' && <Button size="small" icon={<ExportOutlined />} aria-label={t('cms.viewOnSite')} title={t('cms.viewOnSite')} href={siteUrl(r.path)} target="_blank" />
              if (!manage) return view
              return <RowButtons extra={view} onEdit={() => setOpen(r)} onDelete={() => confirm({ title: t('cms.deleteTitle'), content: r.title, request: () => api.delete(`/studio/cms/pages/${r.id}`) })} />
            },
          },
        ].filter(Boolean)}
      />
      {open && <PageForm id={open.id} type={type} onClose={() => setOpen(null)} />}
    </>
  )
}

// ব্যানার ও FAQ একই নিয়মে: তালিকা + ড্রয়ার
function SimpleList({ kind, rows, columns, fields, initial, manage }) {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(null)
  return (
    <>
      <AddBar show={manage} label={t(`cms.new_${kind}`)} onClick={() => setOpen({})} />
      <Card styles={{ body: { padding: 16 } }}>
        <Table
          rowKey="id"
          size="middle"
          dataSource={rows}
          pagination={false}
          scroll={{ x: 'max-content' }}
          columns={[
            ...columns,
            { title: t('cms.sort'), dataIndex: 'sort' },
            { title: t('common.status'), dataIndex: 'is_active', render: (v) => <OnTag on={v} /> },
            manage && {
              title: t('common.actions'),
              key: 'actions',
              render: (_, r) => <RowButtons onEdit={() => setOpen(r)} onDelete={() => confirm({ title: t('cms.deleteTitle'), content: r.title || r.question, request: () => api.delete(`/studio/cms/${kind}s/${r.id}`) })} />,
            },
          ].filter(Boolean)}
        />
      </Card>
      {open && (
        <FormDrawer
          title={t(open.id ? 'common.edit' : `cms.new_${kind}`)}
          initialValues={{ sort: 0, is_active: true, ...initial, ...open }}
          onClose={() => setOpen(null)}
          onSubmit={async (values) => {
            const body = withNulls(values)
            const res = open.id ? await api.put(`/studio/cms/${kind}s/${open.id}`, body) : await api.post(`/studio/cms/${kind}s`, body)
            queryClient.invalidateQueries({ queryKey: KEY })
            queryClient.invalidateQueries({ queryKey: ['public', 'site'] })
            return res
          }}
        >
          {fields}
          <Form.Item name="sort" label={t('cms.sort')}>
            <InputNumber min={0} max={999} precision={0} />
          </Form.Item>
          <Form.Item name="is_active" label={t('cms.show')} valuePropName="checked">
            <Switch />
          </Form.Item>
        </FormDrawer>
      )}
    </>
  )
}

function Messages({ manage }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [status, setStatus] = useState('new')
  return (
    <DataTable
      url="/studio/cms/messages"
      queryKey={[...KEY, 'messages']}
      filters={{ status }}
      toolbar={<Segmented value={status} onChange={setStatus} options={[{ value: 'new', label: t('cms.msgNew') }, { value: 'done', label: t('cms.msgDone') }, { value: '', label: t('common.all') }]} />}
      columns={[
        { title: t('cms.receivedAt'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
        {
          title: t('common.name'),
          dataIndex: 'name',
          render: (v, m) => (
            <>
              <strong>{v}</strong>
              <div>
                <a href={`tel:${m.mobile}`}>{m.mobile}</a>
              </div>
              {m.email && <a href={`mailto:${m.email}`}>{m.email}</a>}
            </>
          ),
        },
        { title: t('website.message'), dataIndex: 'message', render: (v) => <div style={{ maxWidth: 480, minWidth: 220, whiteSpace: 'pre-line' }}>{v}</div> },
        { title: t('cms.handledBy'), dataIndex: 'handler', render: (v, m) => (m.status === 'done' ? <>{v}<br /><DateText value={m.handled_at} /></> : '—') },
        manage && {
          title: t('common.actions'),
          key: 'actions',
          render: (_, m) => (
            <Button size="small" icon={m.status === 'new' ? <CheckOutlined /> : <UndoOutlined />} onClick={() => run(() => api.put(`/studio/cms/messages/${m.id}`, { done: m.status === 'new' }))}>
              {t(m.status === 'new' ? 'cms.markDone' : 'cms.markNew')}
            </Button>
          ),
        },
      ].filter(Boolean)}
    />
  )
}

// সেটিংস সংরক্ষণ; কভারেজ ও সাধারণ সেটিংস দুই জায়গায় একই API
function useSaveSettings(form) {
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [saving, setSaving] = useState(false)
  async function save(values) {
    if (form) clearFormErrors(form)
    setSaving(true)
    try {
      message.success((await api.put('/studio/cms/settings', values)).data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
      queryClient.invalidateQueries({ queryKey: ['public', 'site'] })
    } catch (e) {
      form?.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }
  return [save, saving]
}

function CoverageEditor({ settings, manage }) {
  const { t } = useTranslation()
  const { data } = useQuery({ queryKey: ['public', 'site', 'coverage'], queryFn: async () => (await api.get('/public/site/coverage')).data.data })
  const [spots, setSpots] = useState(settings.coverage_spots)
  const [note, setNote] = useState(settings.coverage_note ?? '')
  const [save, saving] = useSaveSettings()
  const change = (i, next) => setSpots(spots.map((s, n) => (n === i ? { ...s, ...next } : s)))
  if (!data) return <Skeleton active />
  return (
    <Row gutter={[16, 16]}>
      <Col xs={24} lg={14}>
        <Card title={t('cms.coverageMap')}>
          <Typography.Paragraph type="secondary">{t(manage ? 'cms.coverageMapHelp' : 'website.nav.coverage')}</Typography.Paragraph>
          <Suspense fallback={<Skeleton active />}>
            <CoverageMap map={data.map} spots={spots} onPick={manage ? (lat, lng) => setSpots([...spots, { name: '', lat, lng, radius: 500 }]) : undefined} />
          </Suspense>
        </Card>
      </Col>
      <Col xs={24} lg={10}>
        <Card title={t('cms.places')}>
          <Alert type="info" showIcon title={t('cms.areaListHelp')} style={{ marginBottom: 12 }} />
          {spots.map((s, i) => (
            <Space.Compact key={i} block style={{ marginBottom: 8 }}>
              <Input value={s.name} maxLength={100} status={s.name.trim() ? '' : 'warning'} placeholder={t('cms.placeName')} aria-label={t('cms.placeName')} disabled={!manage} onChange={(e) => change(i, { name: e.target.value })} />
              <InputNumber value={s.radius} min={50} max={20000} step={100} precision={0} suffix={t('cms.metre')} aria-label={t('cms.radius')} disabled={!manage} style={{ width: 170 }} onChange={(v) => change(i, { radius: v ?? 500 })} />
              {manage && <Button icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => setSpots(spots.filter((_, n) => n !== i))} />}
            </Space.Compact>
          ))}
          <Typography.Text>{t('cms.coverageNote')}</Typography.Text>
          <Input.TextArea rows={3} maxLength={500} value={note} disabled={!manage} onChange={(e) => setNote(e.target.value)} style={{ margin: '4px 0 12px' }} />
          {manage && (
            <Button type="primary" loading={saving} disabled={spots.some((s) => !s.name.trim())} onClick={() => save({ coverage_spots: spots, coverage_note: note || null })}>
              {t('common.save')}
            </Button>
          )}
        </Card>
      </Col>
    </Row>
  )
}

function SiteSettings({ settings, manage }) {
  const { t } = useTranslation()
  const [form] = Form.useForm()
  const [save, saving] = useSaveSettings(form)
  return (
    <Card style={{ maxWidth: 720 }}>
      <Alert type="info" showIcon title={t('cms.settingsHelp')} style={{ marginBottom: 16 }} />
      <Form form={form} layout="vertical" initialValues={settings} disabled={!manage} onFinish={(v) => save(withNulls(v))}>
        <Form.Item name="contact_form" label={t('cms.contactForm')} valuePropName="checked">
          <Switch />
        </Form.Item>
        <Form.Item name="seo_title" label={t('cms.homeSeoTitle')} extra={t('cms.homeSeoTitleHelp')}>
          <Input maxLength={120} />
        </Form.Item>
        <Form.Item name="seo_description" label={t('cms.seoDescription')} extra={t('cms.seoDescriptionHelp')}>
          <Input.TextArea rows={3} maxLength={300} showCount />
        </Form.Item>
        <Form.Item name="google_verification" label={t('cms.google')} extra={t('cms.googleHelp')}>
          <Input maxLength={100} />
        </Form.Item>
        {manage && (
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('common.save')}
          </Button>
        )}
      </Form>
    </Card>
  )
}

// Studio → ওয়েবসাইট
export default function Cms() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const manage = can('cms.manage')
  const [params, setParams] = useSearchParams()
  const { data, error } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/cms')).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  const items = [
    { key: 'texts', label: t('cms.texts'), children: <SiteTexts schema={data.schema} content={data.content} manage={manage} /> },
    { key: 'pages', label: t('cms.pages'), children: <Pages type="page" manage={manage} /> },
    { key: 'posts', label: t('cms.posts'), children: <Pages type="post" manage={manage} /> },
    {
      key: 'banners',
      label: t('cms.banners'),
      children: (
        <SimpleList
          kind="banner"
          manage={manage}
          rows={data.banners}
          columns={[
            { title: t('cms.image'), dataIndex: 'image_url', render: (v) => <img src={v} alt="" style={{ height: 56, borderRadius: 4 }} /> },
            { title: t('cms.titleField'), dataIndex: 'title', render: (v) => v || '—' },
            { title: t('cms.linkUrl'), dataIndex: 'link_url', render: (v) => v || '—' },
          ]}
          fields={
            <>
              <Form.Item name="image" label={t('cms.image')} extra={t('cms.bannerSize')} rules={[{ required: true, message: t('login.required') }]}>
                <ImageField />
              </Form.Item>
              <Form.Item name="title" label={t('cms.titleField')}>
                <Input maxLength={150} />
              </Form.Item>
              <Form.Item name="subtitle" label={t('cms.subtitle')}>
                <Input maxLength={250} />
              </Form.Item>
              <Form.Item name="link_url" label={t('cms.linkUrl')} extra={t('cms.linkHelp')}>
                <Input maxLength={300} placeholder="/apply" />
              </Form.Item>
            </>
          }
        />
      ),
    },
    {
      key: 'faq',
      label: t('cms.faq'),
      children: (
        <SimpleList
          kind="faq"
          manage={manage}
          rows={data.faqs}
          columns={[
            {
              title: t('cms.question'),
              dataIndex: 'question',
              render: (v, f) => (
                <div style={{ maxWidth: 560 }}>
                  <strong>{v}</strong>
                  <Typography.Paragraph type="secondary" ellipsis={{ rows: 2 }} style={{ margin: 0 }}>
                    {f.answer}
                  </Typography.Paragraph>
                </div>
              ),
            },
          ]}
          fields={
            <>
              <Form.Item name="question" label={t('cms.question')} rules={required}>
                <Input maxLength={300} />
              </Form.Item>
              <Form.Item name="answer" label={t('cms.answer')} rules={required}>
                <Input.TextArea rows={5} maxLength={3000} />
              </Form.Item>
            </>
          }
        />
      ),
    },
    { key: 'coverage', label: t('website.nav.coverage'), children: <CoverageEditor settings={data.settings} manage={manage} /> },
    {
      key: 'messages',
      label: (
        <Space size={6}>
          {t('cms.messages')}
          <Badge count={data.new_messages} size="small" />
        </Space>
      ),
      children: <Messages manage={manage} />,
    },
    { key: 'settings', label: t('cms.settings'), children: <SiteSettings settings={data.settings} manage={manage} /> },
  ]

  return (
    <>
      <PageHeader
        title={t('menu.cms')}
        extra={
          <Button icon={<ExportOutlined />} href={siteUrl('')} target="_blank">
            {t('cms.openSite')}
          </Button>
        }
      />
      <Tabs activeKey={params.get('tab') || 'texts'} onChange={(tab) => setParams({ tab }, { replace: true })} destroyOnHidden items={items} />
    </>
  )
}
