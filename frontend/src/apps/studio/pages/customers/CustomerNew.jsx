import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { App, Button, Card, Form, Result, Skeleton } from 'antd'
import dayjs from 'dayjs'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import CustomerFields from './CustomerFields'

// Studio → নতুন কাস্টমার; সংরক্ষণের পর প্রোফাইলে গিয়ে কানেকশন যোগের ফর্ম খোলে
export default function CustomerNew() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const { data: options, error } = useCustomerOptions()

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post('/studio/customers', withNulls(values))
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['studio'] })
      navigate(`/studio/customers/${res.data.data.id}?connect=1`, { replace: true })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
      setSaving(false)
    }
  }

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!options) return <Skeleton active />
  if (!options.branches.length) return <Result status="info" title={t('cust.noBranch')} extra={<Button onClick={() => navigate('/studio/settings/branches')}>{t('menu.branches')}</Button>} />

  return (
    <>
      <PageHeader title={t('menu.customerNew')} />
      <Card>
        <Form
          form={form}
          layout="vertical"
          autoComplete="off"
          scrollToFirstError
          initialValues={{ branch_id: options.branches[0].id, connection_date: dayjs().format('YYYY-MM-DD') }}
          onFinish={save}
        >
          <CustomerFields options={options} span={8} />
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('cust.saveAndConnect')}
          </Button>
        </Form>
      </Card>
    </>
  )
}
