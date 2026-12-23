import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, Card, Empty, Segmented, Space, Typography } from 'antd'
import { EnvironmentOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import PriorityTag from '@/components/tickets/PriorityTag'
import SlaText from '@/components/tickets/SlaText'
import RowList from '../components/RowList'

// স্টাফ → আজকের কাজ: নিজের নামে দেওয়া টিকেট (যার সময় আগে শেষ সে আগে); "শেষ করা" = গত ৭ দিনে
export default function Tasks() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [done, setDone] = useState(false)
  const { data, error, isLoading } = useQuery({
    queryKey: ['staff', 'tickets', done],
    queryFn: async () => (await api.get('/staff/tickets', { params: done ? { done: 1 } : {} })).data.data,
    refetchInterval: 60_000,
  })

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('staff.tasks')}
      </Typography.Title>
      <Segmented
        block
        value={done ? 'done' : 'open'}
        onChange={(v) => setDone(v === 'done')}
        options={[
          { value: 'open', label: t('staff.openTasks') },
          { value: 'done', label: t('staff.doneTasks') },
        ]}
        style={{ marginBottom: 12 }}
      />
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} style={{ marginBottom: 12 }} />}
      <Card styles={{ body: { padding: 0 } }}>
        <RowList
          items={data ?? []}
          loading={isLoading}
          empty={<Empty style={{ padding: 24 }} image={Empty.PRESENTED_IMAGE_SIMPLE} description={t(done ? 'staff.noDoneTasks' : 'staff.noTasks')} />}
          onClick={(ticket) => navigate(`/staff/tickets/${ticket.id}`)}
          render={(ticket) => (
            <>
              <div style={{ minWidth: 0 }}>
                <Space size={4} wrap>
                  <Typography.Text strong>{ticket.number}</Typography.Text>
                  <PriorityTag priority={ticket.priority} />
                </Space>
                <div>{ticket.subject}</div>
                <Typography.Text type="secondary" style={{ fontSize: 12, display: 'block' }}>
                  {ticket.customer ? `${ticket.customer.name} · ${ticket.customer.code}` : ''}
                  {ticket.area && (
                    <>
                      {ticket.customer ? ' · ' : ''}
                      <EnvironmentOutlined /> {ticket.area}
                    </>
                  )}
                </Typography.Text>
                <div style={{ fontSize: 12 }}>{done ? <DateText value={ticket.resolved_at} /> : <SlaText ticket={ticket} />}</div>
              </div>
              <StatusTag status={ticket.status} />
            </>
          )}
        />
      </Card>
    </>
  )
}
