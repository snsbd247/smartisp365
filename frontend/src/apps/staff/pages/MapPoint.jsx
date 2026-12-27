import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, App, Button, Card, Form, Input, Select, Space, Tag, Typography } from 'antd'
import { AimOutlined, ArrowLeftOutlined, EnvironmentOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { currentPosition, mapsUrl } from '@/components/field/constants'
import { withNulls } from '@/utils/form'
import RowList from '../components/RowList'
import { term } from '@/utils/bangla'

const TYPES = ['pole', 'joint_box', 'splitter', 'pop', 'other']

// স্টাফ → ম্যাপে পয়েন্ট: ফোনের GPS দিয়ে পোল/বক্স বসানো, আর আশেপাশে কী কী আছে
export default function MapPoint() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [point, setPoint] = useState(null)
  const [busy, setBusy] = useState(false)
  const { data: near, error } = useQuery({
    queryKey: ['staff', 'gis', point?.lat, point?.lng],
    queryFn: async () => (await api.get('/staff/gis/nodes', { params: { lat: point.lat, lng: point.lng } })).data.data,
    enabled: !!point,
  })

  async function locate() {
    setBusy(true)
    const found = await currentPosition()
    setBusy(false)
    if (found) setPoint(found)
    else message.warning(t('gis.noGps'))
  }

  async function save(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      const res = await api.post('/staff/gis/nodes', { ...withNulls(values), lat: point.lat, lng: point.lng })
      message.success(res.data.message)
      form.resetFields(['name', 'address', 'notes'])
      queryClient.invalidateQueries({ queryKey: ['staff', 'gis'] })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate(-1)} style={{ marginBottom: 8, paddingInline: 0 }}>
        {t('common.backHome')}
      </Button>
      <Card title={t('gis.addPoint')}>
        <Button block size="large" type={point ? 'default' : 'primary'} icon={<AimOutlined />} loading={busy && !point} onClick={locate}>
          {t(point ? 'gis.locateAgain' : 'gis.locate')}
        </Button>
        {!point && <Typography.Paragraph type="secondary" style={{ margin: '12px 0 0' }}>{t('gis.locateHelp')}</Typography.Paragraph>}
        {point && (
          <>
            <Alert
              style={{ margin: '12px 0' }}
              type={point.accuracy > 25 ? 'warning' : 'success'}
              showIcon
              title={t('gis.accuracy', { n: point.accuracy })}
              description={point.accuracy > 25 && t('gis.accuracyLow')}
            />
            <Form form={form} layout="vertical" initialValues={{ type: 'pole' }} onFinish={save} autoComplete="off">
              <Form.Item name="type" label={t('common.type')}>
                <Select size="large" options={TYPES.map((value) => ({ value, label: t(`gis.types.${value}`) }))} />
              </Form.Item>
              <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
                <Input size="large" maxLength={100} placeholder={t('gis.nameHint')} />
              </Form.Item>
              <Form.Item name="address" label={t('gis.address')}>
                <Input size="large" maxLength={300} />
              </Form.Item>
              <Form.Item name="notes" label={t('cust.notes')}>
                <Input.TextArea rows={2} maxLength={1000} />
              </Form.Item>
              <Button block size="large" type="primary" htmlType="submit" icon={<EnvironmentOutlined />} loading={busy}>
                {t('gis.putOnMap')}
              </Button>
            </Form>
          </>
        )}
      </Card>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} style={{ marginTop: 12 }} />}
      {near?.length > 0 && (
        <Card title={t('gis.nearby')} style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
          <RowList
            items={near}
            render={(n) => (
              <>
                <div style={{ minWidth: 0 }}>
                  <div>{n.name}</div>
                  <Tag>{t(`gis.types.${n.type}`)}</Tag>
                </div>
                <Space>
                  <Typography.Text type="secondary">{n.distance} {term('m')}</Typography.Text>
                  <Button size="small" href={mapsUrl(n)} target="_blank" rel="noreferrer">{t('gis.directions')}</Button>
                </Space>
              </>
            )}
          />
        </Card>
      )}
    </>
  )
}
