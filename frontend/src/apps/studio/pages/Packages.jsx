import { useState } from 'react'
import { Button, Card, Col, Empty, Form, Input, InputNumber, Result, Row, Select, Space, Switch, Table } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { money, speed } from '@/utils/money'
import { CONNECTION_TYPES } from './customers/constants'

// Studio → প্যাকেজ
export default function Packages() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [editing, setEditing] = useState(null) // {} = নতুন
  const { data, error, isLoading } = useQuery({ queryKey: ['studio', 'packages'], queryFn: async () => (await api.get('/studio/packages')).data.data })
  const manage = can('packages.manage')

  const columns = [
    { title: t('common.name'), dataIndex: 'name', render: (name) => <strong>{name}</strong> },
    { title: t('common.type'), dataIndex: 'connection_type', render: (type) => t(`pkg.types.${type}`) },
    { title: t('pkg.speed'), key: 'speed', render: (_, p) => `${speed(p.download_kbps)} / ${speed(p.upload_kbps)}` },
    { title: t('pkg.validity'), key: 'validity', render: (_, p) => `${p.validity} ${t(`pkg.units.${p.validity_unit}`)}` },
    { title: t('pkg.price'), dataIndex: 'price', align: 'right', render: money },
    { title: t('pkg.connections'), dataIndex: 'services_count', align: 'right' },
    { title: t('common.status'), dataIndex: 'status', render: (status) => <StatusTag status={status} /> },
    manage && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, p) => (
        <Space size={4}>
          <Button size="small" type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(p)} />
          <Button
            size="small"
            type="text"
            danger
            icon={<DeleteOutlined />}
            aria-label={t('common.delete')}
            onClick={() =>
              confirm({ title: t('pkg.deleteTitle', { name: p.name }), okText: t('common.delete'), request: () => api.delete(`/studio/packages/${p.id}`) })
            }
          />
        </Space>
      ),
    },
  ].filter(Boolean)

  const add = manage && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
      {t('pkg.add')}
    </Button>
  )

  return (
    <>
      <PageHeader title={t('menu.packages')} extra={data?.length > 0 && add} />
      <Card styles={{ body: { padding: 16 } }}>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <Table
            rowKey="id"
            size="middle"
            scroll={{ x: 'max-content' }}
            loading={isLoading}
            columns={columns}
            dataSource={data}
            pagination={false}
            locale={{ emptyText: <Empty description={t('pkg.empty')}>{add}</Empty> }}
          />
        )}
      </Card>
      {editing && <PackageDrawer pkg={editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function PackageDrawer({ pkg, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]

  async function submit({ download, upload, features, ...values }) {
    const lines = (features ?? '').split('\n').map((l) => l.trim()).filter(Boolean)
    const body = withNulls({ ...values, features: lines.length ? lines : null, download_kbps: Math.round(download * 1000), upload_kbps: Math.round(upload * 1000) })
    const res = pkg.id ? await api.put(`/studio/packages/${pkg.id}`, body) : await api.post('/studio/packages', body)
    queryClient.invalidateQueries({ queryKey: ['studio'] })
    return res
  }

  return (
    <FormDrawer
      title={pkg.id ? `${t('common.edit')} — ${pkg.name}` : t('pkg.add')}
      initialValues={
        pkg.id
          ? { ...pkg, features: pkg.features?.join('\n'), download: pkg.download_kbps / 1000, upload: pkg.upload_kbps / 1000 }
          : { connection_type: 'pppoe', validity: 1, validity_unit: 'month', status: 'active', is_public: true, show_on_home: true }
      }
      onSubmit={submit}
      onClose={onClose}
    >
      <Form.Item name="name" label={t('pkg.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} placeholder="Home 20 Mbps" />
      </Form.Item>
      <Form.Item name="connection_type" label={t('pkg.connectionType')} rules={required}>
        <Select options={CONNECTION_TYPES.map((value) => ({ value, label: t(`pkg.types.${value}`) }))} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="download" label={t('pkg.download')} rules={required}>
            <InputNumber min={0.1} suffix="Mbps" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="upload" label={t('pkg.upload')} rules={required}>
            <InputNumber min={0.1} suffix="Mbps" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="price" label={t('pkg.price')} extra={pkg.id && t('pkg.priceHelp')} rules={required}>
        <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="validity" label={t('pkg.validity')} rules={required}>
            <InputNumber min={1} max={366} precision={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item noStyle dependencies={['connection_type']}>
            {({ getFieldValue }) => (
              <Form.Item name="validity_unit" label=" " rules={required}>
                <Select
                  options={['month', 'day', ...(getFieldValue('connection_type') === 'hotspot' ? ['hour'] : [])].map((value) => ({ value, label: t(`pkg.units.${value}`) }))}
                />
              </Form.Item>
            )}
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="mikrotik_profile" label={t('pkg.profile')} extra={t('pkg.profileHelp')}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="is_public" label={t('pkg.public')} valuePropName="checked">
        <Switch />
      </Form.Item>
      <Form.Item noStyle dependencies={['is_public']}>
        {({ getFieldValue }) =>
          getFieldValue('is_public') && (
            <>
              <Row gutter={12}>
                <Col span={12}>
                  <Form.Item name="show_on_home" label={t('pkg.showOnHome')} valuePropName="checked">
                    <Switch />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="is_popular" label={t('pkg.popular')} valuePropName="checked">
                    <Switch />
                  </Form.Item>
                </Col>
              </Row>
              <Form.Item name="features" label={t('pkg.features')} extra={t('pkg.featuresHelp')}>
                <Input.TextArea rows={4} />
              </Form.Item>
            </>
          )
        }
      </Form.Item>
      <Form.Item name="status" label={t('common.status')} extra={t('pkg.statusHelp')}>
        <Select options={['active', 'inactive'].map((value) => ({ value, label: t(`status.${value}`) }))} />
      </Form.Item>
    </FormDrawer>
  )
}
