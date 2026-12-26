import { lazy, Suspense, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { App, Button, Card, Col, Collapse, Empty, Form, Input, Pagination, Result, Row, Skeleton, Tag, Typography } from 'antd'
import { CheckCircleFilled, SearchOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, csrf, formErrors } from '@/api/client'
import DateText from '@/components/DateText'
import SiteContent from '@/components/site/SiteContent'
import { useCompany } from '@/hooks/useCompany'
import { usePageTitle } from '@/hooks/usePageTitle'
import { withNulls } from '@/utils/form'
import ContactInfo from './ContactInfo'
import NotFound from './NotFound'
import { useConnectionOptions } from './useConnectionOptions'
import { useCoverage, useSite, useSitePage, useSitePosts } from './useSite'

const CoverageMap = lazy(() => import('@/components/site/CoverageMap'))

function Wrap({ title, width = 860, children }) {
  usePageTitle(title)
  return (
    <main style={{ maxWidth: width, margin: '0 auto', padding: '32px 16px 56px' }}>
      <Typography.Title level={2} style={{ marginTop: 0 }}>
        {title}
      </Typography.Title>
      {children}
    </main>
  )
}

export function PostCard({ post }) {
  return (
    <Link to={`/blog/${encodeURIComponent(post.slug)}`}>
      <Card hoverable style={{ height: '100%' }} cover={post.image && <img src={post.image} alt="" loading="lazy" style={{ height: 180, objectFit: 'cover' }} />}>
        <Typography.Text type="secondary">
          <DateText value={post.published_at} withTime={false} />
        </Typography.Text>
        <Typography.Title level={4} style={{ margin: '4px 0 8px' }}>
          {post.title}
        </Typography.Title>
        <Typography.Paragraph type="secondary" ellipsis={{ rows: 3 }} style={{ margin: 0 }}>
          {post.excerpt}
        </Typography.Paragraph>
      </Card>
    </Link>
  )
}

// /page/:slug ও /blog/:slug
export function SitePage({ type }) {
  const { slug } = useParams()
  const { data, error } = useSitePage(type, slug)
  if (error) return error.response?.status === 404 ? <NotFound /> : <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active style={{ maxWidth: 860, margin: '32px auto', padding: '0 16px' }} />
  return (
    <Wrap title={data.title}>
      {type === 'post' && (
        <Typography.Paragraph type="secondary">
          <DateText value={data.published_at} withTime={false} />
        </Typography.Paragraph>
      )}
      {data.image && <img src={data.image} alt="" style={{ width: '100%', borderRadius: 8, marginBottom: 16 }} />}
      <SiteContent html={data.html} />
    </Wrap>
  )
}

export function Blog() {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const { data, error } = useSitePosts(page)
  return (
    <Wrap title={t('website.nav.blog')} width={1120}>
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!data && !error && <Skeleton active />}
      {data?.data.length === 0 && <Empty description={t('website.noPosts')} />}
      <Row gutter={[16, 16]}>
        {data?.data.map((p) => (
          <Col key={p.id} xs={24} sm={12} lg={8}>
            <PostCard post={p} />
          </Col>
        ))}
      </Row>
      {data && <Pagination align="center" style={{ marginTop: 24 }} current={page} total={data.meta.total} pageSize={12} hideOnSinglePage onChange={setPage} />}
    </Wrap>
  )
}

export function FaqList({ faqs }) {
  return (
    <Collapse
      size="large"
      items={faqs.map((f) => ({ key: f.id, label: <strong>{f.question}</strong>, children: <div style={{ whiteSpace: 'pre-line', fontSize: 16 }}>{f.answer}</div> }))}
    />
  )
}

export function Faq() {
  const { t } = useTranslation()
  const { data } = useSite()
  return (
    <Wrap title={t('website.nav.faq')}>
      {!data ? <Skeleton active /> : data.faqs.length ? <FaqList faqs={data.faqs} /> : <Empty description={t('website.noFaqs')} />}
    </Wrap>
  )
}

// এলাকার নাম দিয়ে খোঁজা, আর ম্যাপে বৃত্ত
export function Coverage() {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const { data, error } = useCoverage()
  const { data: options } = useConnectionOptions()
  const q = search.trim().toLowerCase()
  const zones = (data?.zones ?? [])
    .map((z) => ({ ...z, areas: z.name.toLowerCase().includes(q) ? z.areas : z.areas.filter((a) => a.toLowerCase().includes(q)) }))
    .filter((z) => z.areas.length)

  return (
    <Wrap title={t('website.nav.coverage')} width={1120}>
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!data && !error && <Skeleton active />}
      {data && (
        <>
          {data.note && <Typography.Paragraph style={{ fontSize: 16, whiteSpace: 'pre-line' }}>{data.note}</Typography.Paragraph>}
          {data.spots.length > 0 && (
            <Suspense fallback={<Skeleton active />}>
              <CoverageMap map={data.map} spots={data.spots} />
            </Suspense>
          )}
          {data.zones.length > 0 && (
            <Input
              size="large"
              prefix={<SearchOutlined />}
              allowClear
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={t('website.searchArea')}
              aria-label={t('website.searchArea')}
              style={{ margin: '16px 0', maxWidth: 420 }}
            />
          )}
          <Row gutter={[16, 16]}>
            {zones.map((z) => (
              <Col key={z.id} xs={24} md={12} lg={8}>
                <Card size="small" title={z.name} style={{ height: '100%' }}>
                  {z.areas.map((a) => (
                    <Tag key={a} color="success" icon={<CheckCircleFilled />} style={{ marginBottom: 6, fontSize: 14 }}>
                      {a}
                    </Tag>
                  ))}
                </Card>
              </Col>
            ))}
          </Row>
          {!zones.length && (q || !data.spots.length) && (
            <Result
              status="info"
              title={t(q ? 'website.areaNotFound' : 'website.coverageAsk')}
              subTitle={t('website.areaNotFoundHelp')}
              extra={
                <Link to={options?.form ? '/apply' : '/contact'}>
                  <Button type="primary">{t(options?.form ? 'website.applyNow' : 'website.nav.contact')}</Button>
                </Link>
              }
            />
          )}
        </>
      )}
    </Wrap>
  )
}

function ContactForm() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const [done, setDone] = useState(null)
  const required = [{ required: true, whitespace: true, message: t('login.required') }]

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      await csrf()
      setDone((await api.post('/public/contact', withNulls(values), { skipAuthEvent: true })).data.message)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  if (done) return <Result status="success" title={done} />
  return (
    <Form form={form} layout="vertical" size="large" onFinish={finish}>
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} autoComplete="name" />
      </Form.Item>
      <Form.Item name="mobile" label={t('login.mobile')} rules={required}>
        <Input inputMode="tel" placeholder="01XXXXXXXXX" autoComplete="tel" />
      </Form.Item>
      <Form.Item name="email" label={t('website.emailOptional')}>
        <Input type="email" maxLength={150} autoComplete="email" />
      </Form.Item>
      <Form.Item name="message" label={t('website.message')} rules={required}>
        <Input.TextArea rows={5} maxLength={2000} />
      </Form.Item>
      {/* মানুষ এই ঘর দেখে না; বট পূরণ করলে বার্তা জমা হয় না */}
      <div aria-hidden="true" style={{ position: 'absolute', left: -9999 }}>
        <Form.Item name="website" label="Website">
          <Input tabIndex={-1} autoComplete="off" />
        </Form.Item>
      </div>
      <Button type="primary" htmlType="submit" block loading={saving}>
        {t('website.sendMessage')}
      </Button>
    </Form>
  )
}

export function Contact() {
  const { t } = useTranslation()
  const company = useCompany()
  const { data } = useSite()
  return (
    <Wrap title={t('website.nav.contact')} width={1000}>
      <Row gutter={[24, 24]}>
        <Col xs={24} md={data?.contact_form ? 10 : 24}>
          <Typography.Paragraph style={{ fontSize: 16 }}>{t('website.contactText')}</Typography.Paragraph>
          <ContactInfo company={company} />
        </Col>
        {data?.contact_form && (
          <Col xs={24} md={14}>
            <Card title={t('website.writeUs')}>
              <ContactForm />
            </Card>
          </Col>
        )}
      </Row>
    </Wrap>
  )
}
