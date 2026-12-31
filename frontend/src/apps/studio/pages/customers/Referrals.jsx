import { App, Button, Card, Form, InputNumber, Space, Switch, Table, Tag } from 'antd'
import dayjs from 'dayjs'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { useAuth } from '@/auth/AuthContext'

const KEY = ['studio', 'referrals']

// Studio → কাস্টমার → রেফারেল: কে কাকে এনেছে আর পুরস্কারের কী হলো
export default function Referrals() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const { data, isFetching } = useQuery({
    queryKey: KEY,
    queryFn: async () => {
      const res = await api.get('/studio/referrals')
      return { rows: res.data.data, settings: res.data.meta.settings }
    },
  })

  async function save(values) {
    try {
      const res = await api.put('/studio/referral-settings', values)
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    } catch (e) {
      message.error(apiErrorMessage(e))
    }
  }

  const columns = [
    { title: t('ref.referrer'), key: 'referrer', render: (_, r) => `${r.referrer?.name ?? ''} (${r.referrer?.code ?? ''})` },
    { title: t('ref.referred'), key: 'referred', render: (_, r) => `${r.referred?.name ?? ''} (${r.referred?.code ?? ''})` },
    { title: t('ref.code'), dataIndex: 'code', render: (code) => <Tag color="blue">{code}</Tag> },
    { title: t('ref.reward'), dataIndex: 'reward_amount', render: (v) => `৳${v}` },
    {
      title: t('common.status'),
      dataIndex: 'status',
      render: (s) => <Tag color={{ pending: 'default', earned: 'processing', applied: 'success', cancelled: 'error' }[s]}>{t(`ref.states.${s}`)}</Tag>,
    },
    { title: t('ref.at'), key: 'at', render: (_, r) => dayjs(r.applied_at ?? r.earned_at ?? r.created_at).format('DD-MM-YYYY') },
  ]

  return (
    <>
      <PageHeader title={t('menu.referrals')} />
      {data?.settings && can('customers.manage') && (
        <Card size="small" title={t('ref.settings')} style={{ marginBottom: 12 }}>
          <Form
            form={form}
            layout="inline"
            initialValues={{
              enabled: !!data.settings.enabled,
              reward_amount: Number(data.settings.reward_amount),
              reward_referred: Number(data.settings.reward_referred),
            }}
            onFinish={save}
          >
            <Form.Item name="enabled" label={t('ref.enabled')} valuePropName="checked">
              <Switch />
            </Form.Item>
            <Form.Item name="reward_amount" label={t('ref.rewardAmount')} extra={t('ref.rewardHelp')}>
              <InputNumber min={0} max={100000} style={{ width: 140 }} />
            </Form.Item>
            <Form.Item name="reward_referred" label={t('ref.rewardReferred')} extra={t('ref.rewardReferredHelp')}>
              <InputNumber min={0} max={100000} style={{ width: 140 }} />
            </Form.Item>
            <Form.Item>
              <Space>
                <Button type="primary" htmlType="submit">{t('common.save')}</Button>
              </Space>
            </Form.Item>
          </Form>
        </Card>
      )}
      <Table rowKey="id" size="small" loading={isFetching} dataSource={data?.rows || []} columns={columns} pagination={false} />
    </>
  )
}
