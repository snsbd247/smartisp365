import { useState } from 'react'
import { Button, Card, Col, Drawer, Empty, Form, Input, Progress, Result, Row, Select, Space, Table, Tag, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import OnlineTag from '@/components/OnlineTag'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import CustomerCell from '../billing/CustomerCell'
import { RouterSelect } from './shared'

const URL = '/studio/network/ip-pools'
const TYPES = ['static', 'dhcp', 'pppoe', 'public', 'nat']

// Studio → নেটওয়ার্ক → IP Pool: ব্লকের তালিকা, কয়টা দেওয়া, পরের খালি IP
export default function IpPools() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const manage = can('network.manage')
  const [editing, setEditing] = useState(null)
  const [viewing, setViewing] = useState(null)
  const { data, error, isLoading } = useQuery({ queryKey: ['studio', 'ip-pools'], queryFn: async () => (await api.get(URL)).data.data })
  const add = manage && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
      {t('net.addPool')}
    </Button>
  )
  return (
    <>
      <PageHeader title={t('menu.ipPools')} extra={data?.length > 0 && add} />
      <Card styles={{ body: { padding: 16 } }}>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <Table
            rowKey="id"
            size="middle"
            loading={isLoading}
            pagination={false}
            scroll={{ x: 'max-content' }}
            dataSource={data}
            locale={{ emptyText: <Empty description={t('net.noPools')}>{add}</Empty> }}
            columns={[
              {
                title: t('common.name'),
                dataIndex: 'name',
                render: (v, p) => (
                  <>
                    <strong>{v}</strong>
                    <div style={{ fontSize: 12 }}>{p.notes}</div>
                  </>
                ),
              },
              { title: t('net.block'), dataIndex: 'cidr' },
              { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{t(`net.poolTypes.${v}`)}</Tag> },
              { title: 'Gateway', dataIndex: 'gateway', render: (v) => v || '—' },
              { title: t('net.router'), dataIndex: 'router', render: (v) => v || '—' },
              {
                title: t('net.poolUsed'),
                key: 'used',
                render: (_, p) => (
                  <Button type="link" size="small" style={{ padding: 0, height: 'auto' }} onClick={() => setViewing(p)}>
                    {p.used} / {p.size}
                    <Progress percent={Math.round((p.used / p.size) * 100)} size="small" showInfo={false} style={{ width: 90, marginLeft: 8 }} />
                  </Button>
                ),
              },
              { title: t('net.nextFree'), dataIndex: 'next_free', render: (v) => (v ? <Typography.Text copyable>{v}</Typography.Text> : '—') },
              manage && {
                title: '',
                key: 'actions',
                render: (_, p) => (
                  <Space size={4}>
                    <Button size="small" type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(p)} />
                    <Button size="small" type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirm({ title: t('pkg.deleteTitle', { name: p.name }), okText: t('common.delete'), request: () => api.delete(`${URL}/${p.id}`) })} />
                  </Space>
                ),
              },
            ].filter(Boolean)}
          />
        )}
      </Card>
      {editing && <PoolDrawer pool={editing} onClose={() => setEditing(null)} />}
      {viewing && <Addresses pool={viewing} onClose={() => setViewing(null)} />}
    </>
  )
}

function PoolDrawer({ pool, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={pool.id ? `${t('common.edit')} — ${pool.name}` : t('net.addPool')}
      initialValues={pool.id ? { ...pool, router_id: pool.router_id ?? undefined } : { type: 'static' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = pool.id ? await api.put(`${URL}/${pool.id}`, withNulls(values)) : await api.post(URL, withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="cidr" label={t('net.block')} rules={required}>
            <Input maxLength={50} placeholder="10.10.0.0/24" />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="gateway" label="Gateway">
            <Input maxLength={45} placeholder="10.10.0.1" />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="type" label={t('common.type')} rules={[{ required: true }]}>
        <Select options={TYPES.map((value) => ({ value, label: t(`net.poolTypes.${value}`) }))} />
      </Form.Item>
      <Form.Item name="router_id" label={t('net.router')}>
        <RouterSelect style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="notes" label={t('cust.notes')}>
        <Input maxLength={300} />
      </Form.Item>
    </FormDrawer>
  )
}

function Addresses({ pool, onClose }) {
  const { t } = useTranslation()
  const { data } = useQuery({ queryKey: ['studio', 'pool-addresses', pool.id], queryFn: async () => (await api.get(`${URL}/${pool.id}/addresses`)).data.data })
  return (
    <Drawer open size={620} title={`${pool.name} — ${pool.cidr}`} onClose={onClose}>
      <Table
        rowKey="id"
        size="small"
        loading={!data}
        dataSource={data}
        scroll={{ x: 'max-content' }}
        pagination={{ pageSize: 50, hideOnSinglePage: true }}
        columns={[
          { title: t('cust.ip'), dataIndex: 'ip_address', render: (v, s) => <Space><OnlineTag online={s.is_online} dot />{v}</Space> },
          { title: t('dashboard.customer'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
          { title: t('cust.mac'), dataIndex: 'mac_address', render: (v) => v || '—' },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} /> },
        ]}
      />
    </Drawer>
  )
}
