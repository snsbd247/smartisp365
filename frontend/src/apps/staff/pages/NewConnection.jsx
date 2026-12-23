import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { App, Button, Card, Form, Skeleton, Typography } from 'antd'
import { ArrowLeftOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import DateText from '@/components/DateText'
import ApplyFields from '@/components/field/ApplyFields'
import { RequestStatusTag } from '@/components/field/tags'
import { withNulls } from '@/utils/form'
import RowList from '../components/RowList'

// স্টাফ → নতুন কানেকশন: মাঠ থেকে আবেদন জমা, নিচে নিজের জমা দেওয়া আবেদন
export default function NewConnection() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const { data: options } = useQuery({ queryKey: ['staff', 'connection-options'], queryFn: async () => (await api.get('/staff/connection-options')).data.data })
  const { data: mine } = useQuery({ queryKey: ['staff', 'connection-requests'], queryFn: async () => (await api.get('/staff/connection-requests')).data.data })

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post('/staff/connection-requests', withNulls(values))
      message.success(res.data.message)
      form.resetFields()
      queryClient.invalidateQueries()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate('/staff/home')} style={{ marginBottom: 8, paddingInline: 0 }}>
        {t('staff.tasks')}
      </Button>
      <Card title={t('field.newRequest')}>
        {!options ? (
          <Skeleton active />
        ) : (
          <Form form={form} layout="vertical" size="large" onFinish={finish}>
            <ApplyFields options={options} gps />
            <Button type="primary" htmlType="submit" block loading={saving}>
              {t('field.submitRequest')}
            </Button>
          </Form>
        )}
      </Card>
      {mine?.length > 0 && (
        <Card title={t('field.myRequests')} style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
          <RowList
            items={mine}
            render={(r) => (
              <>
                <div style={{ minWidth: 0 }}>
                  <Typography.Text strong>{r.name}</Typography.Text>
                  <div style={{ fontSize: 12, color: '#607D8B' }}>
                    {r.number} · {r.mobile} · <DateText value={r.created_at} />
                  </div>
                </div>
                <RequestStatusTag request={r} />
              </>
            )}
          />
        </Card>
      )}
    </>
  )
}
