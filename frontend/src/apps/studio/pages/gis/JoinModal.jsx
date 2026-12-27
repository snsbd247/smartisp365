import { useEffect, useState } from 'react'
import { Input, Modal, Select, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CoreDot from '@/components/gis/CoreDot'
import { useAction } from '@/hooks/useAction'
import { term } from '@/utils/bangla'

// backend FiberService::PAIRS এর সাথে মিল রাখতে হবে
const PAIRS = { core: ['core', 'pon', 'sin', 'sout', 'svc'], pon: ['core', 'sin', 'svc'], sin: ['core', 'pon', 'sout'], sout: ['core', 'sin', 'svc'] }

// এক মাথার সাথে এই জায়গার ফাঁকা আরেক মাথা বা কাস্টমার জোড়া
export default function JoinModal({ node, end, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const [other, setOther] = useState(null)
  const [note, setNote] = useState('')
  const [saving, setSaving] = useState(false)
  const [search, setSearch] = useState('')
  const [lookup, setLookup] = useState('')
  const [type, own] = end.key.split(':')
  const fits = (kind) => PAIRS[type].includes(kind)

  useEffect(() => {
    const timer = setTimeout(() => setLookup(search.trim()), 300)
    return () => clearTimeout(timer)
  }, [search])
  const wantCustomers = fits('svc') && can('customers.view') && lookup.length >= 2
  const { data: services } = useQuery({
    queryKey: ['gis', 'services', lookup],
    queryFn: async () => (await api.get('/studio/gis/services', { params: { search: lookup } })).data.data,
    enabled: wantCustomers,
  })

  const has = (text) => !search.trim() || text.toLowerCase().includes(search.trim().toLowerCase())
  const free = (options) => options.filter((o) => !o.busy && o.value !== end.key && has(o.text)).map(({ value, label, text }) => ({ value, label: label ?? text }))
  const groups = [
    fits('svc') && { label: t('menu.customers'), options: (wantCustomers ? (services ?? []) : []).map((s) => ({ value: `svc:${s.id}`, disabled: !!s.joined_at, label: `${s.customer.code} ${s.customer.name}${s.username ? ` (${s.username})` : ''}${s.joined_at ? ` — ${s.joined_at}` : ''}` })) },
    ...(fits('sout') || fits('sin')
      ? node.splitters.filter((s) => !(['sin', 'sout'].includes(type) && String(s.id) === own)).map((s) => ({
          label: `${s.name} (1:${s.ratio})`,
          options: free([
            fits('sin') && { value: `sin:${s.id}`, text: `${s.name} ${t('gis.input')}`, busy: s.input },
            ...(fits('sout') ? s.ports.map((p) => ({ value: `sout:${s.id}:${p.number}`, text: `${s.name} ${t('gis.portN', { n: p.number })}`, busy: p.joined })) : []),
          ].filter(Boolean)),
        }))
      : []),
    fits('pon') && node.pon.length > 0 && { label: t('gis.ponPorts'), options: free(node.pon.map((p) => ({ value: `pon:${p.port}`, text: `${term('PON')} ${p.port}`, busy: p.joined }))) },
    ...(fits('core')
      ? node.cables.map((c) => ({
          label: `${c.name} → ${c.other.name}`,
          options: free(c.cores.filter((k) => k.status !== 'broken').map((k) => ({
            value: `core:${k.id}`, busy: k.joined, text: `${c.name} ${t('gis.coreN', { n: k.number })}`,
            label: <><CoreDot number={k.number} tubes={c.core_count > 12} />{`${c.name} ${t('gis.coreN', { n: k.number })}`}</>,
          }))),
        }))
      : []),
  ].filter((g) => g && g.options.length > 0)

  async function save() {
    setSaving(true)
    const res = await run(() => api.post(`/studio/gis/nodes/${node.id}/splices`, { a: end.key, b: other, note: note.trim() || null }))
    setSaving(false)
    if (res) onClose()
  }

  return (
    <Modal open title={t('gis.joinTitle', { name: end.label })} okText={t('gis.join')} cancelText={t('common.cancel')} confirmLoading={saving} okButtonProps={{ disabled: !other }} onOk={save} onCancel={onClose}>
      <Typography.Paragraph type="secondary">{t(fits('svc') ? 'gis.joinHelpCustomer' : 'gis.joinHelp')}</Typography.Paragraph>
      <Select
        autoFocus
        style={{ width: '100%' }}
        aria-label={t('gis.joinWith')}
        placeholder={t('gis.joinWith')}
        showSearch={{ filterOption: false, onSearch: setSearch }}
        value={other}
        onChange={setOther}
        options={groups}
        notFoundContent={t('gis.nothingFree')}
      />
      <Input style={{ marginTop: 12 }} maxLength={200} value={note} placeholder={t('cust.notes')} aria-label={t('cust.notes')} onChange={(e) => setNote(e.target.value)} />
    </Modal>
  )
}
