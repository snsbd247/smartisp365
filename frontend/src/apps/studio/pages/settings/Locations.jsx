import { useMemo, useState } from 'react'
import { App, Button, Card, Col, Empty, Form, Input, InputNumber, Result, Row, Select, Space, Switch, Table, Tag, Tooltip } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'

const KEY = ['studio', 'locations']
const PATHS = { branch: 'branches', zone: 'zones', area: 'areas', subarea: 'areas' }
const TYPE_COLORS = { branch: 'blue', zone: 'cyan', area: 'geekblue', subarea: 'default' }

// API এর branches[].zones[].areas[].children[] → Ant Design tree table এর সারি
function toRow(type, record, childType, children, parents) {
  const own = { ...parents, [type]: record }
  const rows = (children || []).map((c) => {
    if (childType === 'zone') return toRow('zone', c, 'area', c.areas, own)
    if (childType === 'area') return toRow('area', c, 'subarea', c.children, own)
    return toRow('subarea', c, null, null, own)
  })
  return { key: `${type}-${record.id}`, type, record, parents: own, children: rows.length ? rows : undefined }
}

// সার্চে মিললে নিজের সব child সহ, না মিললে শুধু যে child মিলেছে তাদের সহ রাখে
function search(rows, text) {
  return rows.flatMap((row) => {
    const { name, code } = row.record
    if (`${name} ${code || ''}`.toLowerCase().includes(text)) return [row]
    const children = search(row.children || [], text)
    return children.length ? [{ ...row, children }] : []
  })
}

const allKeys = (rows) => rows.flatMap((r) => (r.children ? [r.key, ...allKeys(r.children)] : []))

// সেটিংস → Branch / Zone / Area: এক টেবিলে পুরো গাছ
export default function Locations() {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const { can, user } = useAuth()
  const queryClient = useQueryClient()
  const [text, setText] = useState('')
  const [expanded, setExpanded] = useState(null) // null = ডিফল্ট (ব্রাঞ্চগুলো খোলা)
  const [drawer, setDrawer] = useState(null) // { type, record? , parents }

  const { data, error, isLoading } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/locations')).data.data })
  const rows = useMemo(() => (data || []).map((b) => toRow('branch', b, 'zone', b.zones, {})), [data])
  const query = text.trim().toLowerCase()
  const visible = useMemo(() => (query ? search(rows, query) : rows), [rows, query])

  const manage = can('branches.manage')
  const manageBranches = manage && !user.branch_id // ব্রাঞ্চ-নির্দিষ্ট ইউজার ব্রাঞ্চ যোগ/মুছতে পারে না
  const refresh = () => queryClient.invalidateQueries({ queryKey: KEY })

  function openAdd(type, row) {
    if (row) setExpanded((keys) => [...new Set([...(keys ?? rows.map((r) => r.key)), row.key])])
    setDrawer({ type, parents: row?.parents ?? {} })
  }

  function confirmDelete({ type, record }) {
    modal.confirm({
      title: t('locations.deleteTitle', { name: record.name }),
      content: t('common.cannotUndo'),
      okText: t('common.delete'),
      okButtonProps: { danger: true },
      cancelText: t('common.cancel'),
      onOk: async () => {
        try {
          const res = await api.delete(`/studio/${PATHS[type]}/${record.id}`)
          message.success(res.data.message)
          refresh()
        } catch (e) {
          message.error(apiErrorMessage(e))
        }
      },
    })
  }

  const columns = [
    {
      title: t('common.name'),
      key: 'name',
      render: (_, { type, record }) => (
        <Space size={8}>
          <span style={{ fontWeight: type === 'branch' ? 600 : 400 }}>{record.name}</span>
          {record.code && <Tag>{record.code}</Tag>}
        </Space>
      ),
    },
    { title: t('common.type'), key: 'type', render: (_, { type }) => <Tag color={TYPE_COLORS[type]}>{t(`locations.${type}`)}</Tag> },
    { title: t('menu.customers'), key: 'customers', align: 'right', render: (_, { record }) => record.customers_count },
    {
      title: t('locations.coverage'),
      key: 'coverage',
      render: (_, { type, record }) =>
        type === 'area' || type === 'subarea' ? record.is_coverage ? <Tag color="success">{t('common.yes')}</Tag> : <Tag>{t('common.no')}</Tag> : null,
    },
    { title: t('common.status'), key: 'status', render: (_, { record }) => <StatusTag status={record.status} /> },
    manage && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, row) => {
        const childType = { branch: 'zone', zone: 'area', area: 'subarea' }[row.type]
        return (
          <Space size={4}>
            {childType && (
              <Button size="small" icon={<PlusOutlined />} onClick={() => openAdd(childType, row)}>
                {t(`locations.${childType}`)}
              </Button>
            )}
            <Tooltip title={t('common.edit')}>
              <Button size="small" type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setDrawer(row)} />
            </Tooltip>
            {(row.type !== 'branch' || manageBranches) && (
              <Tooltip title={t('common.delete')}>
                <Button size="small" type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirmDelete(row)} />
              </Tooltip>
            )}
          </Space>
        )
      },
    },
  ].filter(Boolean)

  const addBranch = manageBranches && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => openAdd('branch')}>
      {t('locations.addBranch')}
    </Button>
  )

  return (
    <>
      <PageHeader title={t('menu.branches')} extra={rows.length > 0 && addBranch} />
      <Card styles={{ body: { padding: 16 } }}>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : (
          <>
            <Input.Search
              allowClear
              placeholder={t('locations.search')}
              style={{ maxWidth: 320, marginBottom: 16 }}
              onChange={(e) => setText(e.target.value)}
            />
            <Table
              size="middle"
              scroll={{ x: 'max-content' }}
              loading={isLoading}
              columns={columns}
              dataSource={visible}
              pagination={false}
              expandable={{
                expandedRowKeys: query ? allKeys(visible) : (expanded ?? rows.map((r) => r.key)),
                onExpandedRowsChange: (keys) => !query && setExpanded([...keys]),
              }}
              locale={{
                emptyText: <Empty description={t(query ? 'common.notFound' : 'locations.empty')}>{!query && addBranch}</Empty>,
              }}
            />
          </>
        )}
      </Card>
      {drawer && <LocationDrawer {...drawer} onClose={() => setDrawer(null)} onSaved={refresh} />}
    </>
  )
}

function LocationDrawer({ type, record, parents, onClose, onSaved }) {
  const { t } = useTranslation()
  const isArea = type === 'area' || type === 'subarea'
  const parentNames = [type !== 'branch' && parents.branch, isArea && parents.zone, type === 'subarea' && parents.area]
    .filter(Boolean)
    .map((p) => p.name)

  async function submit(values) {
    const path = `/studio/${PATHS[type]}`
    const res = record
      ? await api.put(`${path}/${record.id}`, values)
      : await api.post(path, {
          ...values,
          ...(type === 'zone' && { branch_id: parents.branch.id }),
          ...(isArea && { zone_id: parents.zone.id }),
          ...(type === 'subarea' && { parent_id: parents.area.id }),
        })
    onSaved()
    return res
  }

  return (
    <FormDrawer
      title={`${t(`locations.${type}`)} — ${t(record ? 'common.edit' : 'common.add')}`}
      initialValues={record ?? { status: 'active', is_coverage: true }}
      onSubmit={submit}
      onClose={onClose}
    >
      {parentNames.length > 0 && <Form.Item label={t('locations.under')}>{parentNames.join(' › ')}</Form.Item>}
      {type === 'branch' && (
        <Form.Item name="code" label={t('locations.code')} extra={t('locations.codeHelp')} rules={[{ required: true, message: t('login.required') }]}>
          <Input maxLength={20} placeholder="HQ" />
        </Form.Item>
      )}
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      {type === 'branch' && (
        <>
          <Form.Item name="phone" label={t('company.phone')}>
            <Input maxLength={20} />
          </Form.Item>
          <Form.Item name="address" label={t('company.address')}>
            <Input.TextArea rows={2} maxLength={500} />
          </Form.Item>
          <Row gutter={12}>
            <Col span={12}>
              <Form.Item name="lat" label={t('locations.lat')}>
                <InputNumber style={{ width: '100%' }} min={-90} max={90} step={0.0001} placeholder="23.8103" />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="lng" label={t('locations.lng')}>
                <InputNumber style={{ width: '100%' }} min={-180} max={180} step={0.0001} placeholder="90.4125" />
              </Form.Item>
            </Col>
          </Row>
        </>
      )}
      {isArea && (
        <Form.Item name="is_coverage" label={t('locations.coverage')} extra={t('locations.coverageHelp')} valuePropName="checked">
          <Switch />
        </Form.Item>
      )}
      <Form.Item name="status" label={t('common.status')}>
        <Select options={['active', 'inactive'].map((value) => ({ value, label: t(`status.${value}`) }))} />
      </Form.Item>
    </FormDrawer>
  )
}
