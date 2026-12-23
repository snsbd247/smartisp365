import { useState } from 'react'
import { Alert, Button, Card, Empty, Space, Table, Tag, Typography } from 'antd'
import { PlusOutlined, ShoppingCartOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import { money } from '@/utils/money'
import { DeviceActions, DeviceCell, DeviceStatus, OwnershipTag, RecordDeviceDrawer } from './Devices'
import { SaleDrawer } from './Sales'
import { InstallDrawer } from './StockDrawers'
import { Qty, WarehouseName } from './shared'

// কাস্টমার প্রোফাইল → "ডিভাইস ও মাল" ট্যাব: ডিভাইস (ONU/রাউটার), কেনাকাটা, লাইনে খরচ হওয়া মাল
export default function CustomerInventory({ customer }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [drawer, setDrawer] = useState(null)
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'customer-inventory', customer.id],
    queryFn: async () => (await api.get(`/studio/customers/${customer.id}/inventory`)).data.data,
  })
  const manage = can('inventory.manage')
  const close = () => setDrawer(null)

  return (
    <>
      {data?.pending_return > 0 && <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('inv.pendingReturn', { n: data.pending_return })} />}
      <Card
        title={t('inv.devices')}
        styles={{ body: { padding: 0 } }}
        extra={
          manage && (
            <Space wrap>
              <Button size="small" type="primary" icon={<ToolOutlined />} onClick={() => setDrawer('install')}>
                {t('inv.install')}
              </Button>
              <Button size="small" icon={<ShoppingCartOutlined />} onClick={() => setDrawer('sale')}>
                {t('inv.newSale')}
              </Button>
              <Button size="small" icon={<PlusOutlined />} onClick={() => setDrawer('record')}>
                {t('inv.recordDevice')}
              </Button>
            </Space>
          )
        }
      >
        <Table
          rowKey="id"
          size="small"
          loading={isFetching}
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={data?.devices}
          locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('inv.noDevice')} /> }}
          columns={[
            { title: t('inv.device'), key: 'd', render: (_, d) => <DeviceCell device={d} /> },
            { title: t('inv.terms'), key: 'o', render: (_, d) => <OwnershipTag device={d} /> },
            { title: t('inv.deposit'), dataIndex: 'deposit', align: 'right', render: (v, d) => (v > 0 ? <>{money(v)}{d.deposit_refunded && <div style={{ fontSize: 12 }}>{t('inv.refunded')}</div>}</> : '—') },
            { title: t('common.status'), key: 's', render: (_, d) => <DeviceStatus device={d} /> },
            { title: t('inv.installedAt'), dataIndex: 'installed_at', render: (v, d) => <><DateText value={v} withTime={false} />{d.installed_by && <div style={{ fontSize: 12, color: '#607D8B' }}>{d.installed_by}</div>}</> },
            { title: '', key: 'a', align: 'right', render: (_, d) => <DeviceActions device={d} services={customer.services} /> },
          ]}
        />
        {data?.deposit_held > 0 && (
          <div style={{ padding: 12, textAlign: 'right' }}>
            <Typography.Text type="secondary">{t('inv.depositHeld')}: </Typography.Text>
            <strong>{money(data.deposit_held)}</strong>
          </div>
        )}
      </Card>

      <Card title={t('inv.purchasesByCustomer')} style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
        <Table
          rowKey="id"
          size="small"
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={data?.sales}
          locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} /> }}
          columns={[
            { title: t('inv.saleNo'), dataIndex: 'sale_no', render: (v, r) => <>{v}<div style={{ fontSize: 12, color: '#607D8B' }}><DateText value={r.date} withTime={false} /></div></> },
            { title: t('inv.products'), dataIndex: 'items', render: (items) => items.map((i) => i.product?.name).join(', ') },
            { title: t('inv.total'), dataIndex: 'total', align: 'right', render: (v) => money(v) },
            { title: t('inv.dueOnBill'), dataIndex: 'due', align: 'right', render: (v, r) => (v > 0 ? <>{money(v)}{r.invoice && <div style={{ fontSize: 12 }}>{r.invoice.number}</div>}</> : '—') },
            { title: t('common.status'), dataIndex: 'status', render: (v) => <Tag color={v === 'completed' ? 'success' : 'default'}>{t(`inv.saleStatus.${v}`)}</Tag> },
          ]}
        />
      </Card>

      <Card title={t('inv.lineUsage')} style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
        <Table
          rowKey="id"
          size="small"
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={data?.usage}
          locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} /> }}
          columns={[
            { title: t('inv.when'), dataIndex: 'created_at', render: (v, r) => <><DateText value={v} />{r.by && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.by}</div>}</> },
            { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{t(`inv.movements.${v}`, v)}</Tag> },
            { title: t('inv.product'), dataIndex: 'product', render: (p, r) => <>{p?.name}{r.serial && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.serial.serial}</div>}</> },
            { title: t('inv.quantity'), dataIndex: 'quantity', align: 'right', render: (v, r) => <Qty value={Math.abs(v)} unit={r.product?.unit} /> },
            { title: t('inv.warehouse'), dataIndex: 'warehouse', render: (w) => <WarehouseName warehouse={w} /> },
          ]}
        />
      </Card>

      {drawer === 'install' && <InstallDrawer customer={customer} onClose={close} />}
      {drawer === 'sale' && <SaleDrawer customer={customer} onClose={close} />}
      {drawer === 'record' && <RecordDeviceDrawer customer={customer} onClose={close} />}
    </>
  )
}
