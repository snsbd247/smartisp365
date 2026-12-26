import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, Button, Card, Empty, Segmented, Space, Typography } from 'antd'
import { EnvironmentOutlined, PushpinOutlined, UserAddOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { OrderFlags, ScheduleText, UrgentTag, WorkTypeTag } from '@/components/field/tags'
import PriorityTag from '@/components/tickets/PriorityTag'
import SlaText from '@/components/tickets/SlaText'
import RowList from '../components/RowList'

// স্টাফ → আজকের কাজ: নিজের নামে দেওয়া মাঠের কাজ ও টিকেট (যার সময় আগে সে আগে); "শেষ করা" = গত ৭ দিনে
export default function Tasks() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [done, setDone] = useState(false)
  const { user } = useAuth()
  const canMap = user?.roles?.some((r) => ['technician', 'field_staff'].includes(r))
  const params = done ? { done: 1 } : {}
  const { data, error, isLoading } = useQuery({
    queryKey: ['staff', 'tickets', done],
    queryFn: async () => (await api.get('/staff/tickets', { params })).data.data,
    refetchInterval: 60_000,
  })
  const { data: orders } = useQuery({
    queryKey: ['staff', 'work-orders', done],
    queryFn: async () => (await api.get('/staff/work-orders', { params })).data.data,
    refetchInterval: 60_000,
  })

  return (
    <>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 12 }}>
        <Typography.Title level={4} style={{ margin: 0 }}>
          {t('staff.tasks')}
        </Typography.Title>
        <Space>
          {canMap && <Button icon={<PushpinOutlined />} aria-label={t('gis.addPoint')} title={t('gis.addPoint')} onClick={() => navigate('/staff/map-point')} />}
          <Button icon={<UserAddOutlined />} onClick={() => navigate('/staff/new-connection')}>
            {t('field.newConnection')}
          </Button>
        </Space>
      </div>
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
      {orders?.length > 0 && (
        <Card title={t('field.fieldWork')} style={{ marginBottom: 12 }} styles={{ body: { padding: 0 } }}>
          <RowList
            items={orders}
            onClick={(o) => navigate(`/staff/work-orders/${o.id}`)}
            render={(o) => (
              <>
                <div style={{ minWidth: 0 }}>
                  <Space size={4} wrap>
                    <Typography.Text strong>{o.number}</Typography.Text>
                    <WorkTypeTag type={o.type} />
                    <UrgentTag order={o} />
                  </Space>
                  <div>{o.title}</div>
                  <Typography.Text type="secondary" style={{ fontSize: 12, display: 'block' }}>
                    {[o.contact_name, o.area || o.address].filter(Boolean).join(' · ')}
                  </Typography.Text>
                  <div style={{ fontSize: 12 }}>{done ? <DateText value={o.completed_at} /> : <ScheduleText order={o} />}</div>
                  {done && <OrderFlags order={o} />}
                </div>
                <StatusTag status={o.status} label={t(`field.st.${o.status}`)} />
              </>
            )}
          />
        </Card>
      )}
      <Card title={orders?.length > 0 ? t('menu.tickets') : undefined} styles={{ body: { padding: 0 } }}>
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
