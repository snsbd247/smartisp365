import { useState } from 'react'
import { App, Badge, Button, Checkbox, Input, Popover, Space, Tooltip } from 'antd'
import { ClearOutlined, DeleteOutlined, PrinterOutlined, SettingOutlined, StarOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useStored } from '@/hooks/useStored'
import { pageTitle } from '@/utils/title'
import { activeFilters, columnKey, isButtons } from './columns'
import ListSheet from './ListSheet'

/**
 * সব তালিকার ডান পাশের বাটন: পছন্দের ফিল্টার, ফিল্টার মুছুন, কলাম বাছুন, প্রিন্ট / Excel।
 * id = এই তালিকার নাম (কলাম ও পছন্দ মনে রাখার জন্য); view = useFilters এর তৃতীয় মান (না থাকলে ফিল্টারের বাটন নেই);
 * load() = সব সারি { rows, total }; canExport = Excel দেওয়া যাবে কি না
 * ফেরত: columns (যা দেখাতে হবে), tools (বাটন), sheet (প্রিন্টের জানালা), version (ফিল্টার বাইরে থেকে বদলালে বাড়ে)
 */
export function useTableTools({ id, title, columns, view, load, canExport }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [hidden, setHidden] = useStored(`columns:${id}`, [])
  const [saved, setSaved] = useStored(view && `views:${id}`, [])
  const [version, setVersion] = useState(0)
  const [printing, setPrinting] = useState(false)
  const [name, setName] = useState('')

  const pickable = columns.filter((c) => !isButtons(c))
  const off = pickable.map(columnKey).filter((k) => hidden.includes(k))
  const shown = off.length < pickable.length ? columns.filter((c) => isButtons(c) || !off.includes(columnKey(c))) : columns

  const now = JSON.stringify(activeFilters(view?.filters))
  const changed = view && now !== JSON.stringify(activeFilters(view.initial))
  const apply = (filters) => {
    view.apply(filters)
    setVersion((v) => v + 1)
  }

  function save() {
    const label = name.trim()
    if (!label) return
    setSaved((list) => [...list.filter((v) => v.name !== label), { name: label, filters: activeFilters(view.filters) }].slice(-20))
    setName('')
    message.success(t('list.viewSaved', { name: label }))
  }

  const tools = (
    <Space size={4} style={{ marginInlineStart: 'auto' }}>
      {changed && (
        <Button icon={<ClearOutlined />} onClick={() => apply(view.initial)}>
          {t('list.clearFilters')}
        </Button>
      )}
      {view && (
        <Popover
          trigger="click"
          placement="bottomRight"
          title={t('list.views')}
          content={
            <div style={{ width: 250 }}>
              {saved.length === 0 && <p style={{ marginTop: 0 }}>{t('list.viewsEmpty')}</p>}
              {saved.map((v) => (
                <div key={v.name} style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <Button type="link" style={{ paddingInline: 0 }} onClick={() => apply(v.filters)}>
                    {v.name}
                  </Button>
                  <Button type="text" danger icon={<DeleteOutlined />} aria-label={`${t('common.delete')} ${v.name}`} onClick={() => setSaved((list) => list.filter((x) => x.name !== v.name))} />
                </div>
              ))}
              {changed && (
                <Space.Compact style={{ width: '100%', marginTop: 8 }}>
                  <Input value={name} maxLength={40} placeholder={t('list.viewName')} onChange={(e) => setName(e.target.value)} onPressEnter={save} />
                  <Button type="primary" disabled={!name.trim()} onClick={save}>
                    {t('common.add')}
                  </Button>
                </Space.Compact>
              )}
            </div>
          }
        >
          <Tooltip title={t('list.views')}>
            <Button icon={<StarOutlined />} aria-label={t('list.views')} />
          </Tooltip>
        </Popover>
      )}
      <Popover
        trigger="click"
        placement="bottomRight"
        title={t('list.columns')}
        content={
          <div style={{ display: 'grid', gap: 6, maxHeight: 360, overflow: 'auto' }}>
            {pickable.map((c) => {
              const key = columnKey(c)
              const on = !off.includes(key)
              return (
                <Checkbox key={key} checked={on} disabled={on && off.length >= pickable.length - 1} onChange={() => setHidden((list) => (on ? [...list, key] : list.filter((k) => k !== key)))}>
                  {c.title}
                </Checkbox>
              )
            })}
            {off.length > 0 && (
              <Button size="small" onClick={() => setHidden([])}>
                {t('list.allColumns')}
              </Button>
            )}
          </div>
        }
      >
        <Tooltip title={t('list.columns')}>
          <Badge count={off.length} size="small">
            <Button icon={<SettingOutlined />} aria-label={t('list.columns')} />
          </Badge>
        </Tooltip>
      </Popover>
      <Tooltip title={t('list.print')}>
        <Button icon={<PrinterOutlined />} aria-label={t('list.print')} onClick={() => setPrinting(true)} />
      </Tooltip>
    </Space>
  )

  const sheet = printing && <ListSheet title={title || pageTitle()} columns={shown} load={load} canExport={canExport} onClose={() => setPrinting(false)} />
  return { columns: shown, tools, sheet, version }
}
