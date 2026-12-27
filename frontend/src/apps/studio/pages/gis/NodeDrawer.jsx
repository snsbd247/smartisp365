import { useState } from 'react'
import { Button, Card, Descriptions, Drawer, Dropdown, Empty, Form, Input, Modal, Result, Select, Skeleton, Space, Tag, Typography } from 'antd'
import { AimOutlined, DownOutlined, LinkOutlined, PlusOutlined, TeamOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import OnlineTag from '@/components/OnlineTag'
import CoreDot from '@/components/gis/CoreDot'
import { RATIOS } from '@/components/gis/constants'
import { mapsUrl } from '@/components/field/constants'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import ImpactDrawer from './ImpactDrawer'
import JoinModal from './JoinModal'
import NodeForm from './NodeForm'
import { term } from '@/utils/bangla'

// একটা বক্স/পোল/OLT এর ভেতর: কোন ক্যাবল আসে, কোন কোর কার সাথে জোড়া, স্প্লিটারের পোর্ট
export default function NodeDrawer({ id, onClose, onMap }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run, confirm } = useAction()
  const queryClient = useQueryClient()
  const [editing, setEditing] = useState(false)
  const [splitter, setSplitter] = useState(null)
  const [impact, setImpact] = useState(null)
  const [join, setJoin] = useState(null) // { key, label }
  const [through, setThrough] = useState(false)
  const [newPon, setNewPon] = useState('')
  const [allCores, setAllCores] = useState({})
  const { data: n, error } = useQuery({ queryKey: ['gis', 'node', id], queryFn: async () => (await api.get(`/studio/gis/nodes/${id}`)).data.data })
  const manage = can('gis.manage')
  const affected = can('customers.view')

  const unlink = (joined, label) =>
    confirm({ title: t('gis.unjoinAsk'), content: `${label} ↔ ${joined.label}`, okText: t('gis.unjoin'), request: () => api.delete(`/studio/gis/splices/${joined.splice_id}`) })

  // এক মাথার সারি: রঙ/নাম, কার সাথে জোড়া, আর কাজের বোতাম
  const end = (key, name, label, joined, extra) => (
    <div key={key} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 0', borderTop: '1px solid rgba(128,128,128,.18)', minHeight: 36 }}>
      <span style={{ minWidth: 76, flexShrink: 0 }}>{name}</span>
      <span style={{ flex: 1, minWidth: 0, overflowWrap: 'anywhere' }}>{joined ? joined.label : <Typography.Text type="secondary">{t('gis.free')}</Typography.Text>}</span>
      {extra}
      {manage && (joined
        ? <Button size="small" type="text" danger onClick={() => unlink(joined, label)}>{t('gis.unjoin')}</Button>
        : <Button size="small" icon={<LinkOutlined />} aria-label={`${t('gis.join')} ${label}`} onClick={() => setJoin({ key, label })}>{t('gis.join')}</Button>)}
    </div>
  )

  return (
    <Drawer open size={600} title={n ? <Space wrap>{n.name}<Tag>{t(`gis.types.${n.type}`)}</Tag></Space> : t('gis.point')} onClose={onClose}>
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!n && !error && <Skeleton active />}
      {n && (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <Space wrap>
            {affected && <Button icon={<TeamOutlined />} onClick={() => setImpact({ type: 'node', id: n.id, nodeId: n.id, label: n.name })}>{t('gis.whoAffected')}</Button>}
            <Button icon={<AimOutlined />} onClick={() => onMap(n, 'show')}>{t('gis.showOnMap')}</Button>
            {manage && <Button onClick={() => setEditing(true)}>{t('common.edit')}</Button>}
            <Dropdown
              trigger={['click']}
              menu={{
                items: [
                  { key: 'road', label: <a href={mapsUrl(n)} target="_blank" rel="noreferrer">{t('gis.directions')}</a> },
                  manage && { key: 'move', label: t('gis.movePoint') },
                  manage && { key: 'cable', label: t('gis.cableFromHere') },
                  manage && { key: 'delete', label: t('common.delete'), danger: true },
                ].filter(Boolean),
                onClick: ({ key }) => {
                  if (key === 'delete') confirm({ title: t('gis.deleteAsk', { name: n.name }), content: t('trash.note'), okText: t('common.delete'), request: () => api.delete(`/studio/gis/nodes/${n.id}`), onDone: onClose })
                  else if (key !== 'road') onMap(n, key)
                },
              }}
            >
              <Button>{t('gis.more')} <DownOutlined /></Button>
            </Dropdown>
          </Space>
          {(n.device || n.address || n.notes) && (
            <Descriptions
              size="small"
              column={1}
              items={[
                n.device && { key: 'd', label: t('gis.oltDevice'), children: <Space>{n.device.name}<OnlineTag online={{ online: true, offline: false }[n.device.status] ?? null} /></Space> },
                n.address && { key: 'a', label: t('gis.address'), children: n.address },
                n.notes && { key: 'n', label: t('cust.notes'), children: n.notes },
              ].filter(Boolean)}
            />
          )}

          {n.type === 'olt' && (
            <Card size="small" title={t('gis.ponPorts')}>
              {n.pon.map((p) => end(`pon:${p.port}`, <strong>{p.port}</strong>, `PON ${p.port}`, p.joined,
                affected && p.joined && <Button size="small" type="text" icon={<TeamOutlined />} aria-label={t('gis.whoAffected')} onClick={() => setImpact({ type: 'pon', id: n.id, port: p.port, nodeId: n.id, label: `${n.name} ${term('PON')} ${p.port}` })} />))}
              {manage && (
                <Space.Compact style={{ marginTop: 8 }}>
                  <Input value={newPon} maxLength={50} placeholder={t('gis.ponHint')} aria-label={t('gis.ponPorts')} onChange={(e) => setNewPon(e.target.value)} />
                  <Button disabled={!newPon.trim() || n.pon.some((p) => p.port === newPon.trim() && p.joined)} onClick={() => setJoin({ key: `pon:${newPon.trim()}`, label: `${term('PON')} ${newPon.trim()}` })}>{t('gis.join')}</Button>
                </Space.Compact>
              )}
            </Card>
          )}

          {n.splitters.map((s) => (
            <Card
              key={s.id}
              size="small"
              title={<Space wrap>{s.name}<Tag color="cyan">1:{s.ratio}</Tag><Typography.Text type="secondary" style={{ fontWeight: 400 }}>{t('gis.portsUsed', { used: s.ports.filter((p) => p.joined).length, total: s.ratio })}</Typography.Text></Space>}
              extra={
                <Space size={4}>
                  {affected && <Button size="small" type="text" icon={<TeamOutlined />} aria-label={t('gis.whoAffected')} onClick={() => setImpact({ type: 'splitter', id: s.id, nodeId: n.id, label: `${n.name} — ${s.name}` })} />}
                  {manage && <Button size="small" type="text" onClick={() => setSplitter(s)}>{t('common.edit')}</Button>}
                  {manage && <Button size="small" type="text" danger onClick={() => confirm({ title: t('gis.deleteAsk', { name: s.name }), okText: t('common.delete'), request: () => api.delete(`/studio/gis/splitters/${s.id}`) })}>{t('common.delete')}</Button>}
                </Space>
              }
            >
              {end(`sin:${s.id}`, t('gis.input'), `${s.name} ${t('gis.input')}`, s.input)}
              {s.ports.map((p) => end(`sout:${s.id}:${p.number}`, t('gis.portN', { n: p.number }), `${s.name} ${t('gis.portN', { n: p.number })}`, p.joined))}
            </Card>
          ))}

          {n.cables.map((c) => {
            const used = c.cores.filter((k) => k.joined)
            const list = allCores[c.id] || c.cores.length <= 12 ? c.cores : c.cores.filter((k, i) => k.joined || i < 6)
            return (
              <Card key={c.id} size="small" title={`${c.name} → ${c.other.name}`} extra={t('gis.coresUsed', { used: used.length, total: c.core_count })}>
                {list.map((k) => end(`core:${k.id}`, <><CoreDot number={k.number} tubes={c.core_count > 12} />{k.number}</>, `${c.name} ${t('gis.coreN', { n: k.number })}`, k.joined,
                  k.status !== 'ok' && <Tag color={k.status === 'broken' ? 'red' : 'gold'}>{t(`gis.coreStatus.${k.status}`)}</Tag>))}
                {list.length < c.cores.length && <Button type="link" size="small" onClick={() => setAllCores((a) => ({ ...a, [c.id]: true }))}>{t('gis.allCores', { n: c.core_count })}</Button>}
              </Card>
            )
          })}
          {n.cables.length === 0 && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('gis.noCableHere')} />}

          {manage && (
            <Space wrap>
              <Button icon={<PlusOutlined />} onClick={() => setSplitter({})}>{t('gis.addSplitter')}</Button>
              {n.cables.length > 1 && <Button icon={<LinkOutlined />} onClick={() => setThrough(true)}>{t('gis.joinThrough')}</Button>}
            </Space>
          )}
        </Space>
      )}
      {editing && <NodeForm node={n} onClose={() => setEditing(false)} />}
      {impact && <ImpactDrawer target={impact} onClose={() => setImpact(null)} />}
      {join && <JoinModal node={n} end={join} onClose={() => { setJoin(null); setNewPon('') }} />}
      {through && <ThroughModal node={n} onClose={() => setThrough(false)} run={run} />}
      {splitter && (
        <FormDrawer
          title={t(splitter.id ? 'gis.editSplitter' : 'gis.addSplitter')}
          initialValues={{ ratio: 8, ...splitter }}
          onClose={() => setSplitter(null)}
          onSubmit={async (values) => {
            const res = splitter.id ? await api.put(`/studio/gis/splitters/${splitter.id}`, withNulls(values)) : await api.post(`/studio/gis/nodes/${n.id}/splitters`, withNulls(values))
            queryClient.invalidateQueries({ queryKey: ['gis'] })
            return res
          }}
        >
          <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
            <Input maxLength={100} placeholder="S1" />
          </Form.Item>
          <Form.Item name="ratio" label={t('gis.ratio')}>
            <Select options={RATIOS.map((value) => ({ value, label: `1:${value}` }))} />
          </Form.Item>
          <Form.Item name="notes" label={t('cust.notes')}>
            <Input maxLength={300} />
          </Form.Item>
        </FormDrawer>
      )}
    </Drawer>
  )
}

function ThroughModal({ node, run, onClose }) {
  const { t } = useTranslation()
  const [a, setA] = useState(node.cables[0].id)
  const [b, setB] = useState(node.cables[1].id)
  const [saving, setSaving] = useState(false)
  const options = node.cables.map((c) => ({ value: c.id, label: `${c.name} (${t('gis.coresN', { n: c.core_count })})` }))
  async function save() {
    setSaving(true)
    const res = await run(() => api.post(`/studio/gis/nodes/${node.id}/through`, { cable_a: a, cable_b: b }))
    setSaving(false)
    if (res) onClose()
  }
  return (
    <Modal open title={t('gis.joinThrough')} okText={t('gis.join')} cancelText={t('common.cancel')} confirmLoading={saving} okButtonProps={{ disabled: a === b }} onOk={save} onCancel={onClose}>
      <Typography.Paragraph type="secondary">{t('gis.joinThroughHelp')}</Typography.Paragraph>
      <Space orientation="vertical" style={{ width: '100%' }}>
        <Select aria-label={t('gis.cable')} style={{ width: '100%' }} value={a} onChange={setA} options={options} />
        <Select aria-label={t('gis.cable')} style={{ width: '100%' }} value={b} onChange={setB} options={options} />
      </Space>
    </Modal>
  )
}
