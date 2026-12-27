import { Col, Collapse, DatePicker, Form, Input, InputNumber, Row, Segmented, Skeleton, Switch } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { withNulls } from '@/utils/form'
import ImageField from './ImageField'
import MarkdownField from './MarkdownField'
import { pickerTime } from '@/utils/bangla'

// পাতা বা পোস্ট লেখা; id না থাকলে নতুন
export default function PageForm({ id, type, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ['studio', 'cms', 'page', id], queryFn: async () => (await api.get(`/studio/cms/pages/${id}`)).data.data, enabled: !!id, gcTime: 0, staleTime: 0 })
  if (id && !data) return <Skeleton active />

  const initial = data
    ? { ...data, published_at: data.published_at ? dayjs(data.published_at) : null }
    : { status: 'published', in_menu: type === 'page', sort: 0 }
  return (
    <FormDrawer
      size={820}
      title={t(id ? 'common.edit' : `cms.new_${type}`)}
      initialValues={initial}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = { ...withNulls(values), type, published_at: values.published_at?.format('YYYY-MM-DD HH:mm:ss') ?? null }
        const res = id ? await api.put(`/studio/cms/pages/${id}`, body) : await api.post('/studio/cms/pages', body)
        queryClient.invalidateQueries({ queryKey: ['studio', 'cms'] })
        queryClient.invalidateQueries({ queryKey: ['public', 'site'] })
        return res
      }}
    >
      <Form.Item name="title" label={t('cms.titleField')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={200} />
      </Form.Item>
      <Form.Item name="body" label={t('cms.body')}>
        <MarkdownField />
      </Form.Item>
      <Form.Item name="image" label={t('cms.cover')}>
        <ImageField />
      </Form.Item>
      <Row gutter={16}>
        <Col xs={24} sm={12}>
          <Form.Item name="status" label={t('common.status')}>
            <Segmented options={['published', 'draft'].map((value) => ({ value, label: t(`cms.${value}`) }))} />
          </Form.Item>
        </Col>
        <Col xs={24} sm={12}>
          <Form.Item name="published_at" label={t('cms.publishAt')} extra={t('cms.publishAtHelp')}>
            <DatePicker showTime={{ format: pickerTime().slice(11) }} format={pickerTime()} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      {type === 'page' && (
        <Row gutter={16}>
          <Col xs={12}>
            <Form.Item name="in_menu" label={t('cms.inMenu')} valuePropName="checked">
              <Switch />
            </Form.Item>
          </Col>
          <Col xs={12}>
            <Form.Item name="sort" label={t('cms.sort')}>
              <InputNumber min={0} max={999} precision={0} />
            </Form.Item>
          </Col>
        </Row>
      )}
      <Collapse
        items={[
          {
            key: 'seo',
            label: t('cms.seo'),
            forceRender: true,
            children: (
              <>
                <Form.Item name="slug" label={t('cms.slug')} extra={t('cms.slugHelp')}>
                  <Input maxLength={120} />
                </Form.Item>
                <Form.Item name="excerpt" label={t('cms.excerpt')} extra={t('cms.excerptHelp')}>
                  <Input.TextArea rows={2} maxLength={300} />
                </Form.Item>
                <Form.Item name="seo_title" label={t('cms.seoTitle')}>
                  <Input maxLength={200} />
                </Form.Item>
                <Form.Item name="seo_description" label={t('cms.seoDescription')}>
                  <Input.TextArea rows={2} maxLength={300} showCount />
                </Form.Item>
              </>
            ),
          },
        ]}
      />
    </FormDrawer>
  )
}
