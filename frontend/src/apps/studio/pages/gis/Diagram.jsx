import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Card, Empty, Result, Select, Skeleton } from 'antd'
import { Background, Controls, Handle, Position, ReactFlow } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { NODE_COLORS, cableColor, distance } from '@/components/gis/constants'
import { useGisMap } from '@/components/gis/useGisMap'
import { useThemeMode } from '@/hooks/useThemeMode'
import CableDrawer from './CableDrawer'
import { layout } from './layout'
import NodeDrawer from './NodeDrawer'

const nodeTypes = { point: PointNode }

// ম্যাপ ও ফাইবার → ডায়াগ্রাম: POP/OLT থেকে গাছের মতো নিচে; রঙ ম্যাপের মতোই
export default function Diagram() {
  const { t } = useTranslation()
  const { mode } = useThemeMode()
  const navigate = useNavigate()
  const { data, error } = useGisMap()
  const [root, setRoot] = useState(null)
  const [open, setOpen] = useState(null)

  const flow = useMemo(() => {
    if (!data) return null
    const place = layout(data.nodes, data.cables, root)
    return {
      nodes: data.nodes.filter((n) => place[n.id]).map((n) => ({ id: String(n.id), type: 'point', position: place[n.id], data: { ...n, typeLabel: t(`gis.types.${n.type}`), load: n.total ? t('gis.loadText', { total: n.total, offline: n.offline }) : null } })),
      edges: data.cables.filter((c) => place[c.from_node_id] && place[c.to_node_id]).map((c) => {
        const down = place[c.from_node_id].y <= place[c.to_node_id].y
        return {
          id: String(c.id), source: String(down ? c.from_node_id : c.to_node_id), target: String(down ? c.to_node_id : c.from_node_id),
          label: `${c.used}/${c.core_count} · ${distance(c.meters)}`, style: { stroke: cableColor(c), strokeWidth: 3, strokeDasharray: c.status === 'active' ? undefined : '8 6' },
        }
      }),
    }
  }, [data, root, t])

  if (error && !data) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />
  return (
    <>
      <PageHeader
        title={t('menu.diagram')}
        extra={
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            style={{ width: 240 }}
            value={root}
            placeholder={t('gis.fromPoint')}
            aria-label={t('gis.fromPoint')}
            onChange={(v) => setRoot(v ?? null)}
            options={data.nodes.map((n) => ({ value: n.id, label: n.name }))}
          />
        }
      />
      <Card styles={{ body: { padding: 0, height: 'calc(100vh - 210px)', minHeight: 420 } }}>
        {data.nodes.length === 0 ? (
          <Empty style={{ paddingTop: 80 }} description={t('gis.emptyMap')} />
        ) : (
          <ReactFlow
            ariaLabelConfig={{ 'controls.ariaLabel': t('gis.zoom'), 'controls.zoomIn.ariaLabel': t('gis.zoomIn'), 'controls.zoomOut.ariaLabel': t('gis.zoomOut'), 'controls.fitView.ariaLabel': t('gis.fitView') }}
            key={root ?? 'all'}
            nodes={flow.nodes}
            edges={flow.edges}
            nodeTypes={nodeTypes}
            className={mode} style={{ color: mode === 'dark' ? '#fff' : '#212121' }}
            fitView
            fitViewOptions={{ maxZoom: 1 }}
            minZoom={0.05}
            nodesDraggable={false}
            nodesConnectable={false}
            onNodeClick={(_, n) => setOpen({ kind: 'node', id: Number(n.id) })}
            onEdgeClick={(_, e) => setOpen({ kind: 'cable', id: Number(e.id) })}
          >
            <Background />
            <Controls showInteractive={false} />
          </ReactFlow>
        )}
      </Card>
      {open?.kind === 'node' && <NodeDrawer id={open.id} onClose={() => setOpen(null)} onMap={(n, action) => navigate(`/studio/gis/map?node=${n.id}&do=${action}`)} />}
      {open?.kind === 'cable' && <CableDrawer id={open.id} onClose={() => setOpen(null)} onMap={(c, action) => navigate(`/studio/gis/map?cable=${c.id}&do=${action}`)} />}
    </>
  )
}

function PointNode({ data: n }) {
  return (
    <div style={{ width: 170, borderRadius: 8, border: `2px solid ${n.offline ? (n.online ? '#EF6C00' : '#D32F2F') : NODE_COLORS[n.type]}`, background: 'var(--xy-node-background-color-default, #fff)', color: 'inherit', overflow: 'hidden', fontSize: 12, cursor: 'pointer' }}>
      <Handle type="target" position={Position.Top} style={{ opacity: 0 }} />
      <div style={{ background: NODE_COLORS[n.type], color: '#fff', padding: '2px 8px' }}>{n.typeLabel}</div>
      <div style={{ padding: '4px 8px' }}>
        <strong style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{n.name}</strong>
        <span style={{ opacity: 0.75 }}>{n.load ?? '—'}</span>
      </div>
      <Handle type="source" position={Position.Bottom} style={{ opacity: 0 }} />
    </div>
  )
}
