import { useMemo, useState } from 'react'
import { Alert, App, Button, Card, Col, ColorPicker, Form, Grid, Input, Menu, Popconfirm, Rate, Row, Segmented, Select, Space, Switch } from 'antd'
import { DeleteOutlined, ExportOutlined, PlusOutlined } from '@ant-design/icons'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { baseOf, sectionOf } from '@/components/site/content'
import { ICONS } from '@/components/site/icons'
import { APP_PATH } from '@/config'
import ImageField from './ImageField'

// অংশটা সাইটের কোথায় দেখা যায়
const PLACE = { about: 'about', steps: 'packages', pay_steps: 'pay', contact: 'contact', heads: 'packages', cta: 'packages' }
const WIDE = ['area', 'image']
const same = (a, b) => JSON.stringify(a ?? '') === JSON.stringify(b ?? '')

function ColorField({ value, onChange }) {
  return <ColorPicker value={value || null} showText allowClear disabledAlpha onChangeComplete={(c) => onChange(c.cleared ? '' : c.toHexString().toUpperCase())} />
}

function IconField(props) {
  const { t } = useTranslation()
  return (
    <Select
      {...props}
      options={Object.entries(ICONS).map(([value, Shape]) => ({
        value,
        label: (
          <Space>
            <Shape />
            {t(`cms.icons.${value}`)}
          </Space>
        ),
      }))}
    />
  )
}

function control(type) {
  if (type === 'area') return <Input.TextArea autoSize={{ minRows: 2, maxRows: 8 }} maxLength={2000} />
  if (type === 'bool') return <Switch />
  if (type === 'image') return <ImageField />
  if (type === 'color') return <ColorField />
  if (type === 'icon') return <IconField />
  if (type === 'stars') return <Rate allowClear={false} />
  return <Input maxLength={300} placeholder={type === 'link' ? '/apply, https://…' : undefined} />
}

function Field({ section, name, field = name, type }) {
  const { t, i18n } = useTranslation()
  // আলাদা নাম থাকলে সেটা (cms.f.hero_link), না হলে সাধারণ নাম (cms.f.link)
  const own = `cms.f.${section}_${field}`
  return (
    <Form.Item name={name} label={t(i18n.exists(own) ? own : `cms.f.${field}`)} valuePropName={type === 'bool' ? 'checked' : 'value'} style={{ marginBottom: 14 }}>
      {control(type)}
    </Form.Item>
  )
}

function Rows({ section, name, types }) {
  const { t } = useTranslation()
  const single = Object.keys(types).length === 1
  return (
    <Form.List name={name}>
      {(rows, { add, remove, move }) => (
        <Card size="small" title={t(`cms.f.${name}`)} style={{ marginBottom: 14 }}>
          {rows.map((row, i) => (
            <Card key={row.key} size="small" type="inner" title={i + 1} style={{ marginBottom: 10 }}
              extra={
                <Space>
                  <Button size="small" disabled={!i} aria-label={t('cms.moveUp')} title={t('cms.moveUp')} onClick={() => move(i, i - 1)}>↑</Button>
                  <Button size="small" disabled={i === rows.length - 1} aria-label={t('cms.moveDown')} title={t('cms.moveDown')} onClick={() => move(i, i + 1)}>↓</Button>
                  <Button size="small" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(row.name)} />
                </Space>
              }
            >
              <Row gutter={12}>
                {Object.entries(types).map(([key, type]) => (
                  <Col key={key} xs={24} md={single || WIDE.includes(type) ? 24 : 12}>
                    <Field section={section} name={[row.name, key]} field={key} type={type} />
                  </Col>
                ))}
              </Row>
            </Card>
          ))}
          <Button icon={<PlusOutlined />} disabled={rows.length >= 12} onClick={() => add({ ...(types.stars && { stars: 5 }), ...(types.icon && { icon: 'wifi' }) })}>
            {t('cms.addRow')}
          </Button>
        </Card>
      )}
    </Form.List>
  )
}

function SectionForm({ schema, section, lang, content, manage, onDirty }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const base = useMemo(() => baseOf(content, lang, section), [content, lang, section])
  const fields = Object.entries(schema[section])

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.put('/studio/cms/content', { lang, section, values })
      message.success(res.data.message)
      onDirty(false)
      queryClient.setQueryData(['studio', 'cms'], (old) => ({ ...old, content: res.data.data }))
      queryClient.invalidateQueries({ queryKey: ['public', 'site'] })
      return res.data.data
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  // শুরুর লেখার সমান ঘর পাঠানো হয় না, তাই পরে শুরুর লেখা ভালো হলে সাইটেও আসে
  const finish = (values) => save(Object.fromEntries(fields.map(([k]) => [k, values[k] ?? '']).filter(([k, v]) => !same(v, base[k]))))

  async function reset() {
    const next = await save({})
    if (next) form.setFieldsValue(sectionOf(next, lang, section))
  }

  return (
    <Card
      title={t(`cms.s.${section}`)}
      extra={
        <Button icon={<ExportOutlined />} href={`${APP_PATH}/${PLACE[section] ?? ''}`} target="_blank">
          {t('cms.viewOnSite')}
        </Button>
      }
    >
      {section === 'reviews' && <Alert type="info" showIcon title={t('cms.reviewsHelp')} style={{ marginBottom: 14 }} />}
      {section === 'menu' && <Alert type="info" showIcon title={t('cms.menuHelp')} style={{ marginBottom: 14 }} />}
      <Form form={form} layout="vertical" disabled={!manage} initialValues={sectionOf(content, lang, section)} onFinish={finish} onValuesChange={() => onDirty(true)} scrollToFirstError>
        <Row gutter={12}>
          {fields.map(([name, type]) => (
            <Col key={name} xs={24} md={typeof type === 'object' || WIDE.includes(type) ? 24 : 12}>
              {typeof type === 'object' ? <Rows section={section} name={name} types={type} /> : <Field section={section} name={name} type={type} />}
            </Col>
          ))}
        </Row>
        {manage && (
          <Space wrap>
            <Button type="primary" htmlType="submit" loading={saving}>
              {t('common.save')}
            </Button>
            <Popconfirm title={t('cms.resetAsk')} okText={t('common.yes')} cancelText={t('common.cancel')} onConfirm={reset}>
              <Button>{t('cms.reset')}</Button>
            </Popconfirm>
          </Space>
        )}
      </Form>
    </Card>
  )
}

// Studio → ওয়েবসাইট → লেখা ও ছবি: সাইটের প্রতিটা অংশ, দুই ভাষায়
export default function SiteTexts({ schema, content, manage }) {
  const { t } = useTranslation()
  const { modal } = App.useApp()
  const wide = Grid.useBreakpoint().lg
  const [section, setSection] = useState('hero')
  const [lang, setLang] = useState('bn')
  const [dirty, setDirty] = useState(false)
  const items = Object.keys(schema).map((key) => ({ key, label: t(`cms.s.${key}`) }))

  // সেভ না করে অন্য অংশে গেলে লেখা হারাত
  const go = (change) => {
    const next = () => {
      setDirty(false)
      change()
    }
    if (!dirty) return next()
    modal.confirm({ title: t('cms.unsaved'), content: t('cms.unsavedHelp'), okText: t('cms.leave'), cancelText: t('common.cancel'), onOk: next })
  }

  return (
    <Row gutter={[16, 16]}>
      <Col xs={24} lg={6}>
        <Card styles={{ body: { padding: 12 } }}>
          <Segmented block value={lang} onChange={(v) => go(() => setLang(v))} options={[{ value: 'bn', label: t('common.languages.bn') }, { value: 'en', label: t('common.languages.en') }]} style={{ marginBottom: 10 }} />
          {wide ? (
            <Menu mode="inline" selectedKeys={[section]} items={items} onClick={({ key }) => go(() => setSection(key))} style={{ border: 0 }} />
          ) : (
            <Select value={section} onChange={(v) => go(() => setSection(v))} options={items.map((i) => ({ value: i.key, label: i.label }))} style={{ width: '100%' }} aria-label={t('cms.texts')} />
          )}
        </Card>
      </Col>
      <Col xs={24} lg={18}>
        {lang === 'en' && <Alert type="info" showIcon title={t('cms.enHelp')} style={{ marginBottom: 12 }} />}
        <SectionForm key={`${lang}.${section}`} schema={schema} section={section} lang={lang} content={content} manage={manage} onDirty={setDirty} />
      </Col>
    </Row>
  )
}
