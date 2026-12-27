import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Input, Progress, Tag } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import { actionsColumn } from '@/utils/actionsColumn'
import NodeDrawer from './NodeDrawer'
import { term } from '@/utils/bangla'

// ম্যাপ ও ফাইবার → স্প্লিটার: কোনটায় কত পোর্ট খালি; সারিতে চাপলে পোর্ট ম্যাপিং
export default function Splitters() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [search, setSearch] = useState('')
  const [open, setOpen] = useState(null)
  return (
    <>
      <PageHeader title={t('menu.splitters')} />
      <DataTable
        url="/studio/gis/splitters"
        queryKey={['gis', 'splitters']}
        filters={{ search }}
        toolbar={<Input.Search allowClear style={{ width: 260 }} placeholder={t('gis.searchSplitter')} onSearch={setSearch} />}
        onRow={(r) => ({ onClick: () => setOpen(r.node.id), style: { cursor: 'pointer' } })}
        columns={[
          { title: t('common.name'), dataIndex: 'name', render: (v) => <a>{v}</a> },
          { title: t('gis.point'), key: 'n', render: (_, r) => r.node.name },
          { title: t('gis.ratio'), dataIndex: 'ratio', render: (v) => <Tag color="cyan">1:{v}</Tag> },
          { title: t('gis.portsInUse'), key: 'u', width: 180, render: (_, r) => <Progress percent={(r.used / r.ratio) * 100} status={r.used === r.ratio ? 'exception' : 'normal'} size="small" format={() => `${r.used}/${r.ratio}`} /> },
          { title: t('gis.input'), dataIndex: 'has_input', render: (v) => <Tag color={v ? 'green' : 'orange'}>{t(v ? 'gis.connected' : 'gis.notConnected')}</Tag> },
          { title: t('gis.loss'), dataIndex: 'loss', align: 'right', render: (v) => `${v} ${term('dB')}` },
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => setOpen(r.node.id)}
              remove={can('gis.manage') && { title: t('gis.deleteAsk', { name: r.name }), url: `/studio/gis/splitters/${r.id}`, forever: true }}
              more={[{ key: 'map', label: t('gis.showOnMap'), onClick: () => navigate(`/studio/gis/map?node=${r.node.id}`) }]}
            />
          )),
        ]}
      />
      {open && <NodeDrawer id={open} onClose={() => setOpen(null)} onMap={(n, action) => navigate(`/studio/gis/map?node=${n.id}&do=${action}`)} />}
    </>
  )
}
