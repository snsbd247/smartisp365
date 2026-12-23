import { useState } from 'react'
import { App, Button, Card, Empty, Form, Skeleton, Tag, Typography } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import DateText from '@/components/DateText'
import InstallFields from '@/apps/studio/pages/inventory/InstallFields'
import { Qty } from '@/apps/studio/pages/inventory/shared'
import { linesPayload } from '@/apps/studio/pages/inventory/utils'
import RowList from '../components/RowList'
import { useMyStock } from '../useMyStock'

// স্টাফ → কাস্টমার বা মাঠের কাজ (url): নিজের হাতের মাল থেকে কাস্টমারের লাইনে খরচ (ক্যাবল, ONU …)
export function InstallForm({ customer, url, onDone }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const { data } = useMyStock()
  const products = (data?.items ?? []).map((i) => i.product)
  const serialOptions = (productId) => (data?.serials ?? []).filter((s) => s.product_id === productId)

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post(url || '/staff/inventory/install', { ...values, customer_id: customer.id, items: linesPayload(values.items, products, 'pick') })
      message.success(res.data.message)
      queryClient.invalidateQueries()
      onDone()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card title={t('inv.staffInstall')} style={{ marginTop: 16 }}>
      <Form
        form={form}
        layout="vertical"
        onFinish={finish}
        initialValues={{ ownership: 'free', items: [{}], customer_service_id: customer.services?.length === 1 ? customer.services[0].id : undefined }}
      >
        <InstallFields services={customer.services} products={products} serialOptions={serialOptions} />
        <Button type="primary" htmlType="submit" size="large" block loading={saving}>
          {t('inv.installSubmit')}
        </Button>
        <Button block style={{ marginTop: 8 }} onClick={onDone}>
          {t('common.cancel')}
        </Button>
      </Form>
    </Card>
  )
}

// স্টাফ → আমার মাল: হাতে কী আছে, কোন সিরিয়াল, সাম্প্রতিক লেনদেন
export default function MyStock() {
  const { t } = useTranslation()
  const { data } = useMyStock()
  if (!data) return <Skeleton active />
  return (
    <>
      <Card title={t('inv.staffItems')} styles={{ body: { padding: data.items.length ? 0 : 16 } }}>
        {data.items.length === 0 ? (
          <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('inv.staffNoStock')} />
        ) : (
          <RowList
            items={data.items.map((i) => ({ ...i, id: i.product.id }))}
            render={(i) => (
              <>
                <div>
                  {i.product.name}
                  {i.product.track_serial && (
                    <div style={{ fontSize: 12, color: '#607D8B' }}>
                      {data.serials
                        .filter((s) => s.product_id === i.product.id)
                        .map((s) => s.serial)
                        .join(', ')}
                    </div>
                  )}
                </div>
                <strong>
                  <Qty value={i.quantity} unit={i.product.unit} />
                </strong>
              </>
            )}
          />
        )}
      </Card>
      <Typography.Paragraph type="secondary" style={{ margin: '12px 4px' }}>
        {t('inv.staffHelp')}
      </Typography.Paragraph>
      {data.recent.length > 0 && (
        <Card title={t('inv.staffRecent')} styles={{ body: { padding: 0 } }}>
          <RowList
            items={data.recent}
            render={(m) => (
              <>
                <div>
                  <div>
                    <Tag>{t(`inv.movements.${m.type}`, m.type)}</Tag>
                    {m.product?.name}
                  </div>
                  <div style={{ fontSize: 12, color: '#607D8B' }}>
                    <DateText value={m.created_at} />
                    {m.customer && ` · ${m.customer.code} ${m.customer.name}`}
                    {m.serial && ` · ${m.serial.serial}`}
                  </div>
                </div>
                <span style={{ color: m.quantity < 0 ? '#D32F2F' : '#2E7D32', whiteSpace: 'nowrap' }}>
                  {m.quantity > 0 ? '+' : ''}
                  <Qty value={m.quantity} unit={m.product?.unit} />
                </span>
              </>
            )}
          />
        </Card>
      )}
    </>
  )
}
