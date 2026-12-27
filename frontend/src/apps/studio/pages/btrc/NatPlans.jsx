import { useState } from 'react'
import { Alert, App, Button, Card, Col, Drawer, Empty, Form, Input, InputNumber, Result, Row, Space, Table, Tag, Typography } from 'antd'
import { DeleteOutlined, DownloadOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { download } from '@/utils/download'
import { withNulls } from '@/utils/form'
import { RouterSelect } from '../network/shared'
import { term } from '@/utils/bangla'

const URL = '/studio/btrc/nat-plans'
const COLORS = { draft: 'default', active: 'success', stopped: 'warning' }

// Studio → BTRC লগ → NAT Port Block: প্রতি কাস্টমারের নির্দিষ্ট Public IP ও পোর্ট, তাই NAT লগ ছাড়াই খোঁজা যায়
export default function NatPlans() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message } = App.useApp()
  const { confirm } = useAction()
  const manage = can('btrc.manage')
  const [editing, setEditing] = useState(null)
  const [viewing, setViewing] = useState(null)
  const { data, error, isLoading } = useQuery({ queryKey: ['studio', 'nat-plans'], queryFn: async () => (await api.get(URL)).data.data })
  const script = (p, remove) => download(`${URL}/${p.id}/script`, remove ? { remove: 1 } : undefined).catch((e) => message.error(apiErrorMessage(e)))
  const add = manage && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
      {t('btrc.addPlan')}
    </Button>
  )
  return (
    <>
      <PageHeader title={t('menu.natBlocks')} extra={data?.length > 0 && add} />
      <Alert type="info" showIcon title={t('btrc.planWhat')} description={t('btrc.planHow')} style={{ marginBottom: 16 }} />
      <Card styles={{ body: { padding: 16 } }}>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <ListTable
            name="nat-plans"
            rowKey="id"
            loading={isLoading}
            pagination={false}
            scroll={{ x: 'max-content' }}
            dataSource={data}
            locale={{ emptyText: <Empty description={t('btrc.noPlans')}>{add}</Empty> }}
            columns={[
              { title: t('common.name'), dataIndex: 'name', render: (v, p) => <><strong>{v}</strong><div style={{ fontSize: 12 }}>{p.router}</div></> },
              { title: t('btrc.privateIp'), key: 'pr', render: (_, p) => `${p.private_from} – ${p.private_to}` },
              { title: term('Public IP'), key: 'pu', render: (_, p) => (p.public_from === p.public_to ? p.public_from : `${p.public_from} – ${p.public_to}`) },
              { title: t('btrc.portsEach'), key: 'po', render: (_, p) => <>{p.ports_per_user}<div style={{ fontSize: 12 }}>{t('btrc.perIp', { count: p.per_ip })}</div></> },
              { title: t('btrc.people'), key: 'u', render: (_, p) => <Button type="link" size="small" style={{ padding: 0 }} onClick={() => setViewing(p)}>{t('btrc.seeList', { count: p.users })}</Button> },
              { title: t('common.status'), key: 's', render: (_, p) => <><Tag color={COLORS[p.status]}>{t(`btrc.planStatus.${p.status}`)}</Tag>{p.active_from && <div style={{ fontSize: 12 }}><DateText value={p.active_from} />{p.active_to && <> – <DateText value={p.active_to} /></>}</div>}</> },
              manage && {
                title: '',
                key: 'a',
                render: (_, p) => (
                  <Space size={4} wrap style={{ width: 210 }}>
                    {p.status !== 'stopped' && <Button size="small" icon={<DownloadOutlined />} onClick={() => script(p)}>{t('btrc.script')}</Button>}
                    {p.status !== 'draft' && <Button size="small" icon={<DownloadOutlined />} onClick={() => script(p, true)}>{t('btrc.removeScript')}</Button>}
                    {p.status === 'draft' && (
                      <>
                        <Button size="small" type="primary" onClick={() => confirm({ title: t('btrc.activateAsk'), content: t('btrc.activateHelp'), okText: t('btrc.activated'), danger: false, request: () => api.post(`${URL}/${p.id}/activate`) })}>{t('btrc.activated')}</Button>
                        <Button size="small" type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(p)} />
                        <Button size="small" type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirm({ title: t('pkg.deleteTitle', { name: p.name }), okText: t('common.delete'), request: () => api.delete(`${URL}/${p.id}`) })} />
                      </>
                    )}
                    {p.status === 'active' && <Button size="small" danger onClick={() => confirm({ title: t('btrc.stopAsk', { name: p.name }), content: t('btrc.stopHelp'), okText: t('btrc.stop'), request: () => api.post(`${URL}/${p.id}/stop`) })}>{t('btrc.stop')}</Button>}
                  </Space>
                ),
              },
            ].filter(Boolean)}
          />
        )}
      </Card>
      {editing && <PlanDrawer plan={editing} onClose={() => setEditing(null)} />}
      {viewing && <Blocks plan={viewing} onClose={() => setViewing(null)} />}
    </>
  )
}

function PlanDrawer({ plan, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]
  const ip = (name, label) => (
    <Col span={12}>
      <Form.Item name={name} label={label} rules={required}>
        <Input maxLength={15} />
      </Form.Item>
    </Col>
  )
  return (
    <FormDrawer
      title={plan.id ? `${t('common.edit')} — ${plan.name}` : t('btrc.addPlan')}
      size={520}
      initialValues={plan.id ? plan : { port_from: 1024, port_to: 65535, ports_per_user: 1000 }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = plan.id ? await api.put(`${URL}/${plan.id}`, withNulls(values)) : await api.post(URL, withNulls(values))
        queryClient.invalidateQueries({ queryKey: ['studio', 'nat-plans'] })
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="router_id" label={t('net.router')} rules={required}>
            <RouterSelect all={false} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="out_interface" label={t('btrc.outInterface')} tooltip={t('btrc.outInterfaceHelp')}>
            <Input maxLength={60} placeholder="ether1" />
          </Form.Item>
        </Col>
        {ip('private_from', t('btrc.privateFrom'))}
        {ip('private_to', t('btrc.privateTo'))}
        {ip('public_from', t('btrc.publicFrom'))}
        {ip('public_to', t('btrc.publicTo'))}
        {[['port_from', 'btrc.portFrom'], ['port_to', 'btrc.portTo'], ['ports_per_user', 'btrc.portsEach']].map(([name, label]) => (
          <Col span={8} key={name}>
            <Form.Item name={name} label={t(label)} rules={required}>
              <InputNumber min={64} max={65535} controls={false} style={{ width: '100%' }} />
            </Form.Item>
          </Col>
        ))}
      </Row>
      <Typography.Paragraph type="secondary">{t('btrc.portsHelp')}</Typography.Paragraph>
    </FormDrawer>
  )
}

function Blocks({ plan, onClose }) {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const [ip, setIp] = useState('')
  const { data } = useQuery({ queryKey: ['studio', 'nat-blocks', plan.id, page, ip], queryFn: async () => (await api.get(`${URL}/${plan.id}/blocks`, { params: { page, ip: ip || undefined } })).data })
  return (
    <Drawer open size={640} title={plan.name} onClose={onClose}>
      <Input.Search allowClear placeholder={t('btrc.findPrivate')} onSearch={(v) => { setIp(v.trim()); setPage(1) }} style={{ marginBottom: 12 }} />
      <Table
        rowKey="private"
        size="small"
        loading={!data}
        dataSource={data?.data}
        scroll={{ x: 'max-content' }}
        pagination={{ current: page, pageSize: data?.meta.per_page ?? 100, total: data?.meta.total ?? 0, onChange: setPage, showSizeChanger: false, hideOnSinglePage: true }}
        columns={[
          { title: t('btrc.privateIp'), dataIndex: 'private' },
          { title: term('Public IP'), dataIndex: 'public' },
          { title: t('btrc.port'), key: 'p', render: (_, b) => `${b.from} – ${b.to}` },
          { title: t('dashboard.customer'), dataIndex: 'customer', render: (c) => (c ? `${c.code} — ${c.name}` : '—') },
        ]}
      />
    </Drawer>
  )
}
