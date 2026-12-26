import { useState } from 'react'
import { Button, Descriptions, Drawer, Dropdown, Input, Modal, Radio, Result, Skeleton, Space, Table, Tag } from 'antd'
import { AimOutlined, DownOutlined, TeamOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CoreDot from '@/components/gis/CoreDot'
import { CORE_STATUSES, distance } from '@/components/gis/constants'
import { useAction } from '@/hooks/useAction'
import CableForm from './CableForm'
import ImpactDrawer from './ImpactDrawer'

// ক্যাবলের তথ্য ও প্রতিটা কোর দুই মাথায় কার সাথে জোড়া। onMap(cable, tool) = ম্যাপের কাজ (দেখা, নতুন করে আঁকা, মাঝে বক্স)
export default function CableDrawer({ id, start = false, onClose, onMap }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [editing, setEditing] = useState(start)
  const [impact, setImpact] = useState(false)
  const [core, setCore] = useState(null)
  const { data: c, error } = useQuery({ queryKey: ['gis', 'cable', id], queryFn: async () => (await api.get(`/studio/gis/cables/${id}`)).data.data })
  const manage = can('gis.manage')

  return (
    <Drawer open size={640} title={c?.name ?? t('gis.cable')} onClose={onClose}>
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!c && !error && <Skeleton active />}
      {c && (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <Space wrap>
            {can('customers.view') && <Button icon={<TeamOutlined />} onClick={() => setImpact(true)}>{t('gis.whoAffected')}</Button>}
            <Button icon={<AimOutlined />} onClick={() => onMap(c, 'show')}>{t('gis.showOnMap')}</Button>
            {manage && <Button onClick={() => setEditing(true)}>{t('common.edit')}</Button>}
            {manage && (
              <Dropdown
                trigger={['click']}
                menu={{
                  items: [
                    { key: 'split', label: t('gis.insertBox') },
                    { key: 'redraw', label: t('gis.redraw') },
                    { key: 'delete', label: t('common.delete'), danger: true },
                  ],
                  onClick: ({ key }) =>
                    key === 'delete'
                      ? confirm({ title: t('gis.deleteAsk', { name: c.name }), content: t('common.cannotUndo'), okText: t('common.delete'), request: () => api.delete(`/studio/gis/cables/${c.id}`), onDone: onClose })
                      : onMap(c, key),
                }}
              >
                <Button>{t('gis.more')} <DownOutlined /></Button>
              </Dropdown>
            )}
          </Space>
          <Descriptions
            size="small"
            column={1}
            items={[
              { key: 'e', label: t('gis.ends'), children: `${c.from_name} → ${c.to_name}` },
              { key: 's', label: t('common.status'), children: <CableStatus status={c.status} /> },
              { key: 'l', label: t('gis.length'), children: `${distance(c.meters)}${c.length_m ? '' : ` (${t('gis.fromMap')})`}` },
              c.notes && { key: 'n', label: t('cust.notes'), children: c.notes },
            ].filter(Boolean)}
          />
          <Table
            size="small"
            rowKey="id"
            dataSource={c.cores}
            scroll={{ x: 'max-content' }}
            pagination={{ pageSize: 24, hideOnSinglePage: true, showSizeChanger: false }}
            columns={[
              { title: t('gis.core'), key: 'n', render: (_, k) => <><CoreDot number={k.number} tubes={c.core_count > 12} />{k.number}</> },
              { title: c.from_name, dataIndex: 'from', render: (v) => v || '—' },
              { title: c.to_name, dataIndex: 'to', render: (v) => v || '—' },
              {
                title: t('common.status'),
                key: 's',
                render: (_, k) => (
                  <Space size={4} wrap>
                    {k.status !== 'ok' && <Tag color={k.status === 'broken' ? 'red' : 'gold'}>{t(`gis.coreStatus.${k.status}`)}</Tag>}
                    {k.note}
                    {manage && <Button type="link" size="small" onClick={() => setCore(k)}>{t('common.edit')}</Button>}
                  </Space>
                ),
              },
            ]}
          />
        </Space>
      )}
      {c && editing && <CableForm cable={c} onClose={() => setEditing(false)} />}
      {impact && <ImpactDrawer target={{ type: 'cable', id: c.id, label: c.name }} onClose={() => setImpact(false)} />}
      {core && <CoreModal core={core} onClose={() => setCore(null)} />}
    </Drawer>
  )
}

export function CableStatus({ status }) {
  const { t } = useTranslation()
  return <Tag color={{ active: 'green', cut: 'red', planned: 'default' }[status]}>{t(`gis.cableStatus.${status}`)}</Tag>
}

function CoreModal({ core, onClose }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [status, setStatus] = useState(core.status)
  const [note, setNote] = useState(core.note ?? '')
  const [saving, setSaving] = useState(false)
  async function save() {
    setSaving(true)
    const res = await run(() => api.put(`/studio/gis/cores/${core.id}`, { status, note: note.trim() || null }))
    setSaving(false)
    if (res) onClose()
  }
  return (
    <Modal open title={t('gis.coreN', { n: core.number })} okText={t('common.save')} cancelText={t('common.cancel')} confirmLoading={saving} onOk={save} onCancel={onClose}>
      <Radio.Group optionType="button" value={status} onChange={(e) => setStatus(e.target.value)} options={CORE_STATUSES.map((value) => ({ value, label: t(`gis.coreStatus.${value}`) }))} />
      <Input style={{ marginTop: 12 }} maxLength={200} value={note} placeholder={t('cust.notes')} aria-label={t('cust.notes')} onChange={(e) => setNote(e.target.value)} />
    </Modal>
  )
}
