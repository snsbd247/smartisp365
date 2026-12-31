import { useState } from 'react'
import { App, Button, DatePicker, Form, Input, InputNumber, Modal, Popconfirm, Select, Space, Table, Tag } from 'antd'
import dayjs from 'dayjs'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { useAuth } from '@/auth/AuthContext'

const KEY = ['studio', 'coupons']

// Studio → বিলিং → কুপন: ছাড়ের কোড তৈরি, মেয়াদ ও কতবার চলবে
export default function Coupons() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [editing, setEditing] = useState(null) // null = বন্ধ, {} = নতুন, {...} = বদল
  const { data, isFetching } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/coupons')).data.data })

  const save = useMutation({
    mutationFn: (values) => {
      const body = { ...values, starts_at: values.starts_at?.format('YYYY-MM-DD') ?? null, expires_at: values.expires_at?.format('YYYY-MM-DD') ?? null }
      return editing?.id ? api.put(`/studio/coupons/${editing.id}`, body) : api.post('/studio/coupons', body)
    },
    onSuccess: (res) => {
      message.success(res.data.message)
      setEditing(null)
      queryClient.invalidateQueries({ queryKey: KEY })
    },
    onError: (e) => message.error(apiErrorMessage(e)),
  })

  const remove = useMutation({
    mutationFn: (id) => api.delete(`/studio/coupons/${id}`),
    onSuccess: (res) => {
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    },
    onError: (e) => message.error(apiErrorMessage(e)),
  })

  function open(row) {
    setEditing(row ?? {})
    form.setFieldsValue(row
      ? { ...row, starts_at: row.starts_at ? dayjs(row.starts_at) : null, expires_at: row.expires_at ? dayjs(row.expires_at) : null }
      : { type: 'fixed', value: null, max_uses: 0, status: 'active', code: '', starts_at: null, expires_at: null, note: '' })
  }

  const columns = [
    { title: t('coupon.code'), dataIndex: 'code', render: (code) => <Tag color="blue">{code}</Tag> },
    { title: t('coupon.discount'), key: 'value', render: (_, r) => (r.type === 'percent' ? `${r.value}%` : `৳${r.value}`) },
    { title: t('coupon.uses'), key: 'uses', render: (_, r) => `${r.used_count} / ${r.max_uses || '∞'}` },
    { title: t('coupon.window'), key: 'window', render: (_, r) => [r.starts_at, r.expires_at].filter(Boolean).map((d) => dayjs(d).format('DD-MM-YYYY')).join(' — ') || '—' },
    { title: t('common.status'), dataIndex: 'status', render: (s) => <Tag color={s === 'active' ? 'success' : 'default'}>{t(`status.${s}`)}</Tag> },
    { title: t('coupon.note'), dataIndex: 'note', ellipsis: true },
    can('billing.manage') && {
      title: '', key: 'actions', width: 150, render: (_, r) => (
        <Space>
          <Button size="small" onClick={() => open(r)}>{t('common.edit')}</Button>
          <Popconfirm title={t('coupon.removeAsk')} onConfirm={() => remove.mutate(r.id)}>
            <Button size="small" danger>{t('common.delete')}</Button>
          </Popconfirm>
        </Space>
      ),
    },
  ].filter(Boolean)

  return (
    <>
      <PageHeader
        title={t('menu.coupons')}
        extra={can('billing.manage') && <Button type="primary" onClick={() => open(null)}>{t('coupon.new')}</Button>}
      />
      <Table rowKey="id" size="small" loading={isFetching} dataSource={data || []} columns={columns} pagination={false} />

      <Modal
        open={editing !== null}
        title={editing?.id ? editing.code : t('coupon.new')}
        onCancel={() => setEditing(null)}
        onOk={() => form.submit()}
        confirmLoading={save.isPending}
        destroyOnHidden
      >
        <Form form={form} layout="vertical" onFinish={(values) => save.mutate(values)}>
          {!editing?.id && (
            <Form.Item name="code" label={t('coupon.code')} rules={[{ required: true, message: t('login.required') }, { pattern: /^[A-Za-z0-9_-]+$/, message: t('coupon.codeHelp') }]}>
              <Input placeholder="EID-25" maxLength={24} />
            </Form.Item>
          )}
          <Form.Item name="type" label={t('coupon.type')} rules={[{ required: true }]}>
            <Select options={[{ value: 'fixed', label: t('coupon.fixed') }, { value: 'percent', label: t('coupon.percent') }]} />
          </Form.Item>
          <Form.Item name="value" label={t('coupon.discount')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={0.01} max={1000000} style={{ width: 180 }} />
          </Form.Item>
          <Form.Item name="max_uses" label={t('coupon.maxUses')} extra={t('coupon.maxUsesHelp')}>
            <InputNumber min={0} max={100000} style={{ width: 180 }} />
          </Form.Item>
          <Space wrap>
            <Form.Item name="starts_at" label={t('coupon.startsAt')}>
              <DatePicker format="DD-MM-YYYY" />
            </Form.Item>
            <Form.Item name="expires_at" label={t('coupon.expiresAt')}>
              <DatePicker format="DD-MM-YYYY" />
            </Form.Item>
          </Space>
          <Form.Item name="status" label={t('common.status')}>
            <Select options={[{ value: 'active', label: t('status.active') }, { value: 'inactive', label: t('status.inactive') }]} />
          </Form.Item>
          <Form.Item name="note" label={t('coupon.note')}>
            <Input maxLength={255} />
          </Form.Item>
        </Form>
      </Modal>
    </>
  )
}
