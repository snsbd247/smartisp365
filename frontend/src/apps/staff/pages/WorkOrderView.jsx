import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Alert, App, Button, Card, Form, Input, Result, Skeleton, Space, Typography } from 'antd'
import { ArrowLeftOutlined, CheckOutlined, EnvironmentOutlined, SendOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import ReasonModal from '@/components/ReasonModal'
import StatusTag from '@/components/StatusTag'
import CompleteFields from '@/components/field/CompleteFields'
import FieldTimeline from '@/components/field/FieldTimeline'
import PhotoAdd from '@/components/field/PhotoAdd'
import { ContactCard, MaterialsTable, OrderResult, PhotosCard } from '@/components/field/WorkDetails'
import { currentPosition, isActiveOrder } from '@/components/field/constants'
import { OrderFlags, ScheduleText, UrgentTag, WorkTypeTag } from '@/components/field/tags'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { InstallForm } from './MyStock'

// স্টাফ → মাঠের কাজ: ফোন, রাস্তা, "পৌঁছেছি", ছবি, মালামাল, কাজ শেষ (OTP সহ)
export default function WorkOrderView() {
  const { id } = useParams()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { run } = useAction()
  const { message } = App.useApp()
  const [panel, setPanel] = useState(null) // complete / materials / failed
  const [locating, setLocating] = useState(false)
  const [note, setNote] = useState('')
  const url = `/staff/work-orders/${id}`
  const { data: o, error } = useQuery({ queryKey: ['staff', 'work-order', id], queryFn: async () => (await api.get(url)).data.data })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
  if (!o) return <Skeleton active />
  const active = isActiveOrder(o)
  const arrived = !!o.checkin_at
  const back = () => setPanel(null)

  async function arrive() {
    setLocating(true)
    const place = await currentPosition()
    if (!place) message.info(t('field.noGpsInfo'))
    await run(() => api.post(`${url}/checkin`, place ?? {}))
    setLocating(false)
  }

  if (panel === 'materials') return <InstallForm customer={o.customer} url={`${url}/materials`} onDone={back} />

  return (
    <>
      <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate('/staff/home')} style={{ marginBottom: 8, paddingInline: 0 }}>
        {t('staff.tasks')}
      </Button>
      <Space orientation="vertical" size={16} style={{ width: '100%' }}>
        <Card styles={{ body: { padding: 16 } }}>
          <Space wrap size={4}>
            <Typography.Text strong>{o.number}</Typography.Text>
            <WorkTypeTag type={o.type} />
            <StatusTag status={o.status} label={t(`field.st.${o.status}`)} />
            <UrgentTag order={o} />
            <OrderFlags order={o} />
          </Space>
          <Typography.Title level={5} style={{ margin: '6px 0' }}>
            {o.title}
          </Typography.Title>
          {active && <ScheduleText order={o} />}
          {o.description && <div style={{ whiteSpace: 'pre-wrap', marginTop: 8, overflowWrap: 'anywhere' }}>{o.description}</div>}
          {active && panel !== 'complete' && (
            <Space orientation="vertical" style={{ width: '100%', marginTop: 16 }}>
              {!arrived && (
                <Button type="primary" size="large" block icon={<EnvironmentOutlined />} loading={locating} onClick={arrive}>
                  {t('field.arrived')}
                </Button>
              )}
              {arrived && (
                <Button type="primary" size="large" block icon={<CheckOutlined />} onClick={() => setPanel('complete')}>
                  {t('staff.workDone')}
                </Button>
              )}
              <Button block onClick={() => setPanel('failed')}>
                {t('field.couldNot')}
              </Button>
            </Space>
          )}
        </Card>

        {panel === 'complete' && active && <CompleteCard order={o} url={url} onClose={back} />}
        <ContactCard order={o} />
        <OrderResult order={o} />
        <PhotosCard order={o} base="/staff/work-order-photos">
          {active && <PhotoAdd url={`${url}/photos`} size="large" block />}
        </PhotosCard>
        {o.customer && (
          <Card size="small" title={t('field.materials')}>
            <MaterialsTable materials={o.materials} />
            {active && (
              <Button block size="large" icon={<ToolOutlined />} style={{ marginTop: 12 }} onClick={() => setPanel('materials')}>
                {t('field.addMaterials')}
              </Button>
            )}
          </Card>
        )}
        <Card size="small" title={t('ticket.history')}>
          <FieldTimeline items={o.timeline} />
          {active && (
            <Space.Compact style={{ width: '100%' }}>
              <Input size="large" maxLength={1000} value={note} placeholder={t('field.addNote')} aria-label={t('field.addNote')} onChange={(e) => setNote(e.target.value)} />
              <Button
                size="large"
                icon={<SendOutlined />}
                disabled={!note.trim()}
                aria-label={t('ticket.send')}
                onClick={async () => (await run(() => api.post(`${url}/note`, { note: note.trim() }))) && setNote('')}
              />
            </Space.Compact>
          )}
        </Card>
      </Space>
      {panel === 'failed' && (
        <ReasonModal title={t('field.couldNot')} help={t('field.couldNotHelp')} okText={t('field.report')} request={(reason) => api.post(`${url}/failed`, { reason })} onClose={back} />
      )}
    </>
  )
}

// কাজ শেষ: ফল লেখা, দরকার হলে কাস্টমারের মোবাইলের কোড (না পাওয়া গেলে কারণ)
function CompleteCard({ order, url, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { run } = useAction()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const [sent, setSent] = useState(false)
  const [skip, setSkip] = useState(false)
  const needsOtp = order.otp_state === 'required'
  const needsPhoto = order.photo_required && !order.photos.length

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post(`${url}/complete`, withNulls(values))
      message.success(res.data.message)
      queryClient.invalidateQueries()
      onClose()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card title={t('staff.workDone')} styles={{ body: { padding: 16 } }}>
      {needsPhoto && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={t('field.photoFirst')} />}
      <Form form={form} layout="vertical" size="large" onFinish={finish}>
        <CompleteFields type={order.type} />
        {needsOtp && !skip && (
          <>
            <Form.Item name="otp" label={t('field.otp')} extra={t('field.otpHelp')} rules={[{ required: true, message: t('login.required') }]}>
              <Input inputMode="numeric" autoComplete="off" maxLength={6} />
            </Form.Item>
            <Space wrap style={{ marginBottom: 16 }}>
              <Button onClick={async () => (await run(() => api.post(`${url}/otp`))) && setSent(true)}>{t(sent ? 'field.otpAgain' : 'field.otpSend')}</Button>
              <Button type="link" onClick={() => setSkip(true)}>
                {t('field.otpNo')}
              </Button>
            </Space>
          </>
        )}
        {needsOtp && skip && (
          <Form.Item name="otp_skip" label={t('field.otpWhy')} extra={t('field.otpWhyHelp')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
            <Input maxLength={200} />
          </Form.Item>
        )}
        <Button type="primary" htmlType="submit" block loading={saving} disabled={needsPhoto}>
          {t('staff.workDone')}
        </Button>
        <Button block style={{ marginTop: 8 }} onClick={onClose}>
          {t('common.cancel')}
        </Button>
      </Form>
    </Card>
  )
}
