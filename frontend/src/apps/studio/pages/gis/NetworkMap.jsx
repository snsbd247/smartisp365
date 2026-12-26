import { useMemo, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Alert, App, Badge, Button, Card, Checkbox, Drawer, Result, Select, Skeleton, Space, Tooltip } from 'antd'
import { AimOutlined, EnvironmentOutlined, NodeIndexOutlined, SettingOutlined, UserAddOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import PageHeader from '@/components/PageHeader'
import { currentPosition } from '@/components/field/constants'
import LeafletMap from '@/components/gis/LeafletMap'
import TracePath from '@/components/gis/TracePath'
import { NODE_COLORS, NODE_TYPES, STATE_COLORS, distance } from '@/components/gis/constants'
import { useGisMap, useTrace } from '@/components/gis/useGisMap'
import { useAction } from '@/hooks/useAction'
import CableDrawer from './CableDrawer'
import CableForm from './CableForm'
import MapSettings from './MapSettings'
import NodeDrawer from './NodeDrawer'
import NodeForm from './NodeForm'

const LAYERS = [...NODE_TYPES, 'fiber', 'customer']

// ম্যাপ ও ফাইবার → নেটওয়ার্ক ম্যাপ। অন্য পেজ থেকে ?node= / ?cable= / ?service= (আর &do=move…) দিয়ে সরাসরি খোলে
export default function NetworkMap() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const { data, error } = useGisMap()
  if (error && !data) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />
  return (
    <>
      <PageHeader title={t('menu.networkMap')} />
      <Board key={params.toString()} data={data} params={params} />
    </>
  )
}

function start(data, params) {
  const node = data.nodes.find((n) => n.id === Number(params.get('node')))
  const cable = data.cables.find((c) => c.id === Number(params.get('cable')))
  if (node) return { focus: { lat: node.lat, lng: node.lng }, marker: node, tool: toolFor(params.get('do'), node) }
  if (cable) return { focus: { bounds: cable.line }, tool: toolFor(params.get('do'), cable) }
  const all = [...data.nodes, ...data.customers].map((p) => [p.lat, p.lng])
  return { focus: all.length ? { bounds: all } : null }
}

function toolFor(action, item) {
  if (action === 'move') return { type: 'move', node: item }
  if (action === 'cable') return { type: 'cable', from: item, path: [] }
  if (action === 'split' || action === 'redraw') return { type: action, cable: item, path: [] }
  return null
}

function Board({ data, params }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message } = App.useApp()
  const { run } = useAction()
  const [initial] = useState(() => start(data, params))
  const [layers, setLayers] = useState(LAYERS)
  const [tool, setTool] = useState(initial.tool ?? null)
  const [form, setForm] = useState(null) // { kind: node | split | cable, … }
  const [open, setOpen] = useState(null) // { kind: node | cable, id }
  const [service, setService] = useState(Number(params.get('service')) || null)
  const [focus, setFocus] = useState(initial.focus)
  const [marker, setMarker] = useState(initial.marker ?? null)
  const [search, setSearch] = useState('')
  const [settings, setSettings] = useState(false)
  const view = useRef(null)
  const manage = can('gis.manage')
  const { data: trace } = useTrace(`/studio/gis/trace/${service}`, !!service)

  const nodes = useMemo(() => data.nodes.filter((n) => layers.includes(n.type)), [data.nodes, layers])
  const cables = useMemo(() => (layers.includes('fiber') ? data.cables : []), [data.cables, layers])
  const customers = useMemo(() => (layers.includes('customer') ? data.customers : []), [data.customers, layers])
  const labels = useMemo(() => {
    const load = (x) => (x.total ? t('gis.loadText', { total: x.total, offline: x.offline }) : null)
    return {
      node: (n) => [t(`gis.types.${n.type}`), load(n)].filter(Boolean).join(' · '),
      cable: (c) => [t('gis.coresUsed', { used: c.used, total: c.core_count }), distance(c.meters), c.status !== 'active' && t(`gis.cableStatus.${c.status}`), load(c)].filter(Boolean).join(' · '),
      customer: (c) => t(`gis.states.${c.state}`),
    }
  }, [t])

  // রাস্তা দেখানোর সময় সেই জায়গা ও ক্যাবলগুলোই উজ্জ্বল
  const highlight = useMemo(() => {
    if (!service || !trace || trace.service_id !== service || trace.end === 'none') return null
    const pick = (type, key) => new Set(trace.steps.filter((s) => s.type === type).map((s) => s[key]))
    return { nodes: pick('node', 'id'), cables: pick('core', 'cable'), customer: trace.customer.id }
  }, [service, trace])
  const traceFocus = useMemo(() => {
    if (!highlight) return null
    const points = trace.steps.filter((s) => s.type === 'node' && s.lat != null).map((s) => [s.lat, s.lng])
    if (trace.customer.lat != null) points.push([trace.customer.lat, trace.customer.lng])
    return { bounds: points }
  }, [highlight, trace])

  const show = (point) => {
    setFocus({ lat: point.lat, lng: point.lng })
    setMarker(point)
  }
  const found = useMemo(() => {
    const term = search.trim().toLowerCase()
    if (!term) return []
    const has = (...texts) => texts.some((x) => x?.toLowerCase().includes(term))
    return [
      { label: t('gis.points'), options: data.nodes.filter((n) => has(n.name, n.address)).slice(0, 20).map((n) => ({ value: `n${n.id}`, label: n.name, item: n })) },
      { label: t('menu.customers'), options: data.customers.filter((c) => has(c.name, c.code)).slice(0, 20).map((c) => ({ value: `c${c.id}`, label: `${c.code} ${c.name}`, item: c })) },
    ].filter((g) => g.options.length)
  }, [search, data, t])

  async function onMap(point) {
    if (!tool) return
    if (tool.type === 'point') setForm({ kind: 'node', node: point })
    else if (tool.type === 'split') setForm({ kind: 'split', cable: tool.cable, node: point })
    else if (tool.type === 'move') {
      const full = (await run(() => api.get(`/studio/gis/nodes/${tool.node.id}`)))?.data.data
      if (full && (await run(() => api.put(`/studio/gis/nodes/${full.id}`, { ...pickNode(full), ...point })))) {
        setTool(null)
        setMarker(point)
      }
    } else if (tool.type === 'customer') {
      if (!tool.customer) message.info(t('gis.pickCustomerFirst'))
      else if (await run(() => api.put(`/studio/gis/customers/${tool.customer.id}/location`, point))) setTool({ type: 'customer', customer: null, round: (tool.round ?? 0) + 1 })
    } else if (tool.type === 'redraw' || tool.from) setTool({ ...tool, path: [...tool.path, [point.lat, point.lng]] })
    else message.info(t('gis.startOnPoint'))
  }

  async function onNode(n) {
    if (!tool || ['point', 'split', 'move', 'customer'].includes(tool.type)) {
      if (!tool) setOpen({ kind: 'node', id: n.id })
      else onMap({ lat: n.lat, lng: n.lng })
    } else if (tool.type === 'redraw') {
      if (n.id !== tool.cable.to_node_id) message.info(t('gis.endOn', { name: data.nodes.find((x) => x.id === tool.cable.to_node_id)?.name }))
      else {
        const full = (await run(() => api.get(`/studio/gis/cables/${tool.cable.id}`)))?.data.data
        if (full && (await run(() => api.put(`/studio/gis/cables/${full.id}`, { ...pickCable(full), path: tool.path })))) setTool(null)
      }
    } else if (!tool.from) setTool({ ...tool, from: n })
    else if (n.id !== tool.from.id) setForm({ kind: 'cable', cable: { from_node_id: tool.from.id, to_node_id: n.id, path: tool.path, name: `${tool.from.name} — ${n.name}`.slice(0, 100) } })
  }

  function onCable(c, point) {
    if (!tool) setOpen({ kind: 'cable', id: c.id })
    else if (tool.type === 'point') setForm({ kind: 'split', cable: c, node: point })
    else onMap(point)
  }

  const onCustomer = (c) => (tool ? onMap({ lat: c.lat, lng: c.lng }) : c.service_id ? setService(c.service_id) : message.info(t('gis.noConnection')))

  function fromDrawer(item, action) {
    setOpen(null)
    if (action === 'show') {
      if (item.lat != null) show(item)
      else setFocus({ bounds: data.cables.find((c) => c.id === item.id)?.line ?? [] })
    } else {
      const next = toolFor(action, item)
      if (next.type === 'redraw') setFocus({ bounds: data.cables.find((c) => c.id === item.id)?.line ?? [] })
      setTool(next)
    }
  }

  async function here() {
    const point = await currentPosition()
    if (point) show(point)
    else message.warning(t('gis.noGps'))
  }

  const redrawFrom = tool?.type === 'redraw' ? data.nodes.find((n) => n.id === tool.cable.from_node_id) : tool?.from
  const draft = redrawFrom ? [[redrawFrom.lat, redrawFrom.lng], ...tool.path] : null
  const counts = data.customers.reduce((a, c) => ({ ...a, [c.state]: (a[c.state] ?? 0) + 1 }), {})
  const names = {
    from: tool?.from?.name ?? redrawFrom?.name, cable: tool?.cable?.name, node: tool?.node?.name,
    to: tool?.type === 'redraw' ? data.nodes.find((n) => n.id === tool.cable.to_node_id)?.name : '',
  }
  const help = tool && t(`gis.help.${tool.type === 'cable' && !tool.from ? 'cableStart' : tool.type}`, names)

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, height: 'calc(100vh - 190px)', minHeight: 460 }}>
      <Space wrap>
        <Select
          allowClear
          showSearch={{ filterOption: false, onSearch: setSearch }}
          style={{ width: 260 }}
          value={null}
          placeholder={t('gis.search')}
          aria-label={t('gis.search')}
          notFoundContent={null}
          options={found}
          onChange={(_, o) => o && show(o.item)}
        />
        {manage && (
          <>
            <Button icon={<EnvironmentOutlined />} type={tool?.type === 'point' ? 'primary' : 'default'} onClick={() => setTool({ type: 'point' })}>{t('gis.addPoint')}</Button>
            <Button icon={<NodeIndexOutlined />} type={tool?.type === 'cable' ? 'primary' : 'default'} disabled={data.nodes.length < 2} onClick={() => setTool({ type: 'cable', from: null, path: [] })}>{t('gis.addCable')}</Button>
          </>
        )}
        {can('customers.manage') && (
          <Badge count={data.no_location} overflowCount={9999} color="#EF6C00">
            <Button icon={<UserAddOutlined />} type={tool?.type === 'customer' ? 'primary' : 'default'} onClick={() => setTool({ type: 'customer', customer: null })}>{t('gis.placeCustomer')}</Button>
          </Badge>
        )}
        <Tooltip title={t('gis.myPlace')}><Button icon={<AimOutlined />} aria-label={t('gis.myPlace')} onClick={here} /></Tooltip>
        {can('settings.manage') && <Tooltip title={t('gis.settings')}><Button icon={<SettingOutlined />} aria-label={t('gis.settings')} onClick={() => setSettings(true)} /></Tooltip>}
      </Space>

      {tool && (
        <Alert
          type="info"
          showIcon
          title={help}
          description={tool.type === 'customer' && <CustomerSearchSelect key={tool.round ?? 0} style={{ width: 'min(100%, 360px)' }} onChange={(_, customer) => setTool({ ...tool, customer })} />}
          action={
            <Space>
              {tool.path?.length > 0 && <Button size="small" onClick={() => setTool({ ...tool, path: tool.path.slice(0, -1) })}>{t('gis.undo')}</Button>}
              <Button size="small" onClick={() => setTool(null)}>{t('common.cancel')}</Button>
            </Space>
          }
        />
      )}

      <div style={{ position: 'relative', flex: 1, minHeight: 0, borderRadius: 8, overflow: 'hidden', isolation: 'isolate' }}>
        <LeafletMap
          settings={data.settings}
          nodes={nodes}
          cables={cables}
          customers={customers}
          highlight={highlight}
          draft={draft}
          marker={marker}
          focus={traceFocus ?? focus}
          drawing={!!tool}
          labels={labels}
          viewRef={view}
          onMap={onMap}
          onNode={onNode}
          onCable={onCable}
          onCustomer={onCustomer}
        />
        <Card size="small" style={{ position: 'absolute', top: 10, left: 10, zIndex: 1, maxWidth: 190, opacity: 0.95 }} styles={{ body: { padding: '6px 12px' } }}>
          <details open={window.innerWidth > 768}>
            <summary style={{ cursor: 'pointer', fontWeight: 600 }}>{t('gis.layers')}</summary>
            <Checkbox.Group value={layers} onChange={setLayers} style={{ display: 'flex', flexDirection: 'column', gap: 2, marginTop: 4 }}>
              {LAYERS.map((l) => (
                <Checkbox key={l} value={l}>
                  <span aria-hidden style={{ display: 'inline-block', width: 10, height: 10, borderRadius: l === 'customer' ? '50%' : 2, background: NODE_COLORS[l] ?? (l === 'fiber' ? '#1565C0' : STATE_COLORS.online), marginInlineEnd: 6 }} />
                  {l === 'fiber' ? t('gis.cable') : l === 'customer' ? t('menu.customers') : t(`gis.types.${l}`)}
                </Checkbox>
              ))}
            </Checkbox.Group>
            <div style={{ borderTop: '1px solid rgba(128,128,128,.3)', marginTop: 6, paddingTop: 4, fontSize: 12 }}>
              {Object.keys(STATE_COLORS).filter((s) => counts[s]).map((s) => <div key={s}><Badge color={STATE_COLORS[s]} text={`${t(`gis.states.${s}`)}: ${counts[s]}`} /></div>)}
            </div>
          </details>
        </Card>
      </div>

      {data.nodes.length === 0 && !tool && <Alert type="info" showIcon title={t('gis.emptyMap')} description={t('gis.emptyMapHelp')} />}

      {service && (
        <Drawer open mask={false} size={400} title={t('gis.trace')} onClose={() => setService(null)}>
          <TracePath url={`/studio/gis/trace/${service}`} />
        </Drawer>
      )}
      {open?.kind === 'node' && <NodeDrawer id={open.id} onClose={() => setOpen(null)} onMap={fromDrawer} />}
      {open?.kind === 'cable' && <CableDrawer id={open.id} onClose={() => setOpen(null)} onMap={fromDrawer} />}
      {(form?.kind === 'node' || form?.kind === 'split') && (
        <NodeForm
          node={form.node}
          splitCable={form.cable}
          onClose={() => setForm(null)}
          onSaved={() => {
            // একের পর এক পোল বসানোর সুবিধায় "পয়েন্ট যোগ" চালুই থাকে
            if (form.kind === 'split') setTool(null)
          }}
        />
      )}
      {form?.kind === 'cable' && <CableForm cable={form.cable} onClose={() => setForm(null)} onSaved={() => setTool(null)} />}
      {settings && <MapSettings settings={data.settings} view={() => view.current?.()} onClose={() => setSettings(false)} />}
    </div>
  )
}

const pickCable = ({ name, core_count, from_node_id, to_node_id, length_m, status, notes }) => ({ name, core_count, from_node_id, to_node_id, length_m, status, notes })
const pickNode = ({ branch_id, type, name, address, notes, network_device_id }) => ({ branch_id, type, name, address, notes, network_device_id })
