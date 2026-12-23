import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Button, Card, Drawer, Input, Result, Select, Skeleton, Space, Typography } from 'antd'
import { CheckOutlined, EditOutlined, SendOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import ReasonModal from '@/components/ReasonModal'
import StatusTag from '@/components/StatusTag'
import CompleteFields from '@/components/field/CompleteFields'
import FieldTimeline from '@/components/field/FieldTimeline'
import PhotoAdd from '@/components/field/PhotoAdd'
import { ContactCard, MaterialsTable, OrderResult, PhotosCard } from '@/components/field/WorkDetails'
import { isActiveOrder, workerOptions } from '@/components/field/constants'
import { OrderFlags, ScheduleText, UrgentTag, WorkTypeTag } from '@/components/field/tags'
import { useAction } from '@/hooks/useAction'
import { useWorkers } from '@/hooks/useField'
import { withNulls } from '@/utils/form'
import WorkOrderForm from './WorkOrderForm'

// কাজের বিস্তারিত: দায়িত্ব, সময়, ছবি, মালামাল, ফল, ইতিহাস
export default function WorkOrderDrawer({ id, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const queryClient = useQueryClient()
  const manage = can('field.manage')
  const [dialog, setDialog] = useState(null) // edit / complete / cancel / reopen
  const [note, setNote] = useState('')
  const url = `/studio/work-orders/${id}`
  const { data: o, error } = useQuery({ queryKey: ['studio', 'work-order', id], queryFn: async () => (await api.get(url)).data.data })
  const { data: workers } = useWorkers()
  const close = () => setDialog(null)
  const active = isActiveOrder(o)
  const people = o ? workerOptions(workers, t, o.branch_id) : []
  if (o?.assignee && !people.some((g) => g.options.some((p) => p.value === o.assignee.id))) people.push({ value: o.assignee.id, label: o.assignee.name })

  return (
    <Drawer
      open
      size={Math.min(720, window.innerWidth)}
      onClose={onClose}
      title={o ? `${t('field.order')} ${o.number}` : t('field.order')}
      extra={
        manage &&
        active && (
          <Button icon={<EditOutlined />} onClick={() => setDialog('edit')}>
            {t('common.edit')}
          </Button>
        )
      }
    >
      {error ? (
        <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
      ) : !o ? (
        <Skeleton active />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <div>
            <Typography.Title level={5} style={{ margin: '0 0 6px' }}>
              {o.title}
            </Typography.Title>
            <Space wrap size={[4, 4]}>
              <WorkTypeTag type={o.type} />
              <StatusTag status={o.status} label={t(`field.st.${o.status}`)} />
              <UrgentTag order={o} />
              <OrderFlags order={o} />
            </Space>
            {active && (
              <div style={{ marginTop: 6 }}>
                <ScheduleText order={o} />
              </div>
            )}
            {o.description && <div style={{ whiteSpace: 'pre-wrap', marginTop: 8, overflowWrap: 'anywhere' }}>{o.description}</div>}
            <Space wrap style={{ marginTop: 8 }}>
              {o.customer && can('customers.view') && <Link to={`/studio/customers/${o.customer.id}`}>{o.customer.code} — {o.customer.name}</Link>}
              {o.request && <Link to={`/studio/connection-requests?id=${o.request.id}`}>{t('field.request')} {o.request.number}</Link>}
              {o.ticket && can('tickets.view') && <Link to={`/studio/support/tickets?id=${o.ticket.id}`}>{t('ticket.ticket')} {o.ticket.number}</Link>}
            </Space>
          </div>

          {manage && (
            <Card size="small">
              {active && (
                <Space wrap>
                  <Typography.Text>{t('ticket.assignTo')}:</Typography.Text>
                  <Select
                    allowClear
                    showSearch={{ optionFilterProp: 'label' }}
                    style={{ width: 280 }}
                    placeholder={t('ticket.unassigned')}
                    value={o.assignee?.id}
                    onChange={(assigned_to) => run(() => api.post(`${url}/assign`, { assigned_to: assigned_to ?? null }))}
                    options={people}
                  />
                </Space>
              )}
              <Space wrap style={{ display: 'flex', marginTop: active ? 10 : 0 }}>
                {active ? (
                  <>
                    <Button type="primary" icon={<CheckOutlined />} onClick={() => setDialog('complete')}>
                      {t('field.officeDone')}
                    </Button>
                    <Button danger onClick={() => setDialog('cancel')}>
                      {t('field.cancelOrder')}
                    </Button>
                  </>
                ) : (
                  <Button onClick={() => setDialog('reopen')}>{t('field.reopenOrder')}</Button>
                )}
              </Space>
            </Card>
          )}

          <ContactCard order={o} />
          <OrderResult order={o} />
          <PhotosCard order={o} base="/studio/work-order-photos">
            {manage && active && <PhotoAdd url={`${url}/photos`} />}
          </PhotosCard>
          {o.customer && (
            <Card size="small" title={t('field.materials')}>
              <MaterialsTable materials={o.materials} />
            </Card>
          )}
          <Card size="small" title={t('ticket.history')}>
            <FieldTimeline items={o.timeline} />
            {manage && (
              <Space.Compact style={{ width: '100%' }}>
                <Input maxLength={1000} value={note} placeholder={t('field.addNote')} aria-label={t('field.addNote')} onChange={(e) => setNote(e.target.value)} />
                <Button
                  icon={<SendOutlined />}
                  disabled={!note.trim()}
                  aria-label={t('ticket.send')}
                  onClick={async () => (await run(() => api.post(`${url}/note`, { note: note.trim() }))) && setNote('')}
                />
              </Space.Compact>
            )}
          </Card>
        </Space>
      )}
      {dialog === 'edit' && <WorkOrderForm order={o} onClose={close} />}
      {dialog === 'complete' && (
        <FormDrawer
          title={`${t('field.officeDone')} — ${o.number}`}
          submitText={t('staff.workDone')}
          onClose={close}
          onSubmit={async (values) => {
            const res = await api.post(`${url}/complete`, withNulls(values))
            queryClient.invalidateQueries()
            return res
          }}
        >
          <CompleteFields type={o.type} />
        </FormDrawer>
      )}
      {['cancel', 'reopen'].includes(dialog) && (
        <ReasonModal
          title={`${t(`field.${dialog}Order`)} — ${o.number}`}
          okText={t(`field.${dialog}Order`)}
          danger={dialog === 'cancel'}
          request={(reason) => api.post(`${url}/${dialog}`, { reason })}
          onClose={close}
        />
      )}
    </Drawer>
  )
}
