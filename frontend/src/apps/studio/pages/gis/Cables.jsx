import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Button, Input, Progress, Select } from 'antd'
import { NodeIndexOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import PageHeader from '@/components/PageHeader'
import { CABLE_STATUSES, distance } from '@/components/gis/constants'
import RowActions from '@/components/RowActions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import CableDrawer, { CableStatus } from './CableDrawer'

// ম্যাপ ও ফাইবার → ফাইবার ক্যাবল ও কোর
export default function Cables() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [filters, setFilters, view] = useFilters('cables')
  const [open, setOpen] = useState(null)
  return (
    <>
      <PageHeader title={t('menu.fiberCables')} extra={can('gis.manage') && <Button type="primary" icon={<NodeIndexOutlined />} onClick={() => navigate('/studio/gis/map')}>{t('gis.drawOnMap')}</Button>} />
      <DataTable
        url="/studio/gis/cables"
        queryKey={['gis', 'cables']}
        filters={filters}
        view={view}
        toolbar={
          <>
            <Input.Search allowClear style={{ width: 240 }} placeholder={t('common.name')} defaultValue={filters.search} onSearch={(search) => setFilters((f) => ({ ...f, search }))} />
            <Select allowClear style={{ width: 160 }} placeholder={t('common.status')} aria-label={t('common.status')} value={filters.status} onChange={(status) => setFilters((f) => ({ ...f, status }))} options={CABLE_STATUSES.map((value) => ({ value, label: t(`gis.cableStatus.${value}`) }))} />
          </>
        }
        onRow={(r) => ({ onClick: () => setOpen({ id: r.id }), style: { cursor: 'pointer' } })}
        columns={[
          { title: t('common.name'), dataIndex: 'name', render: (v) => <a>{v}</a> },
          { title: t('gis.ends'), key: 'e', render: (_, r) => `${r.from_name} → ${r.to_name}` },
          { title: t('gis.coresInUse'), key: 'c', width: 180, render: (_, r) => <Progress percent={(r.used / r.core_count) * 100} size="small" format={() => `${r.used}/${r.core_count}`} /> },
          { title: t('gis.length'), dataIndex: 'meters', align: 'right', render: distance },
          { title: t('common.status'), dataIndex: 'status', render: (s) => <CableStatus status={s} /> },
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => setOpen({ id: r.id })}
              onEdit={can('gis.manage') && (() => setOpen({ id: r.id, start: true }))}
              remove={can('gis.manage') && { title: t('gis.deleteAsk', { name: r.name }), url: `/studio/gis/cables/${r.id}` }}
              more={[{ key: 'map', label: t('gis.showOnMap'), onClick: () => navigate(`/studio/gis/map?cable=${r.id}`) }]}
            />
          )),
        ]}
      />
      {open && <CableDrawer {...open} onClose={() => setOpen(null)} onMap={(c, action) => navigate(`/studio/gis/map?cable=${c.id}&do=${action}`)} />}
    </>
  )
}
