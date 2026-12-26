import { useState } from 'react'
import { Alert, Button, Drawer, Result, Skeleton, Space, Table, Tag } from 'antd'
import { NotificationOutlined } from '@ant-design/icons'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { STATE_COLORS } from '@/components/gis/constants'
import { OutageForm } from '../support/Outages'

// এই জায়গা/ক্যাবল/স্প্লিটার/PON নষ্ট হলে কারা বন্ধ হবে; এখান থেকেই নোটিশ ও SMS
export default function ImpactDrawer({ target: { type, id, port, label, nodeId }, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [notify, setNotify] = useState(false)
  const { data, error } = useQuery({ queryKey: ['gis', 'impact', type, id, port], queryFn: async () => (await api.get('/studio/gis/impact', { params: { type, id, port } })).data.data })

  return (
    <Drawer
      open
      size={640}
      title={t('gis.impactOf', { name: label })}
      onClose={onClose}
      extra={
        can('outages.manage') && data?.total > 0 && (
          <Button type="primary" icon={<NotificationOutlined />} onClick={() => setNotify(true)}>
            {t('gis.tellCustomers')}
          </Button>
        )
      }
    >
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!data && !error && <Skeleton active />}
      {data && (
        <Space orientation="vertical" size={12} style={{ width: '100%' }}>
          <Alert
            type={data.offline ? 'error' : 'info'}
            showIcon
            title={t('gis.impactCount', { n: data.total })}
            description={data.total > 0 && t('gis.impactStates', { offline: data.offline, online: data.online })}
          />
          <Table
            size="small"
            rowKey="service_id"
            dataSource={data.customers}
            scroll={{ x: 'max-content' }}
            pagination={{ pageSize: 25, hideOnSinglePage: true, showSizeChanger: false }}
            columns={[
              { title: t('menu.customers'), key: 'c', render: (_, r) => <Link to={`/studio/customers/${r.id}`}>{r.code} {r.name}</Link> },
              { title: t('login.mobile'), dataIndex: 'mobile' },
              { title: t('cust.username'), dataIndex: 'username' },
              { title: t('common.status'), dataIndex: 'state', render: (s) => <Tag color={STATE_COLORS[s]}>{t(`gis.states.${s}`)}</Tag> },
            ]}
          />
        </Space>
      )}
      {notify && <OutageForm scope={{ customer_ids: data.customer_ids, label, node_id: nodeId }} scopeLabel={label} count={data.customer_ids.length} onClose={() => setNotify(false)} />}
    </Drawer>
  )
}
