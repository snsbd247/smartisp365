import { useState } from 'react'
import { Badge, Button, Checkbox, Popover, Tooltip } from 'antd'
import { AppstoreOutlined, PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useStored } from '@/hooks/useStored'
import { pageTitle } from '@/utils/title'
import { columnKey, isButtons } from './columns'
import ListSheet from './ListSheet'

/**
 * সব তালিকার ডান পাশের বাটন: কলাম বাছাই, প্রিন্ট / Excel।
 * id = এই তালিকার নাম (কলাম মনে রাখার জন্য); load() = সব সারি { rows, total }; canExport = Excel দেওয়া যাবে কি না
 * ফেরত: columns (যা দেখাতে হবে), tools (বাটন), sheet (প্রিন্টের জানালা)
 */
export function useTableTools({ id, title, columns, load, canExport }) {
  const { t } = useTranslation()
  const [hidden, setHidden] = useStored(`columns:${id}`, [])
  const [printing, setPrinting] = useState(false)

  const pickable = columns.filter((c) => !isButtons(c))
  const off = pickable.map(columnKey).filter((k) => hidden.includes(k))
  const shown = off.length < pickable.length ? columns.filter((c) => isButtons(c) || !off.includes(columnKey(c))) : columns

  const tools = (
    <div className="list-tools">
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
        <Badge count={off.length} size="small">
          <Button icon={<AppstoreOutlined />}>{t('list.columns')}</Button>
        </Badge>
      </Popover>
      <Tooltip title={t('list.print')}>
        <Button icon={<PrinterOutlined />} aria-label={t('list.print')} onClick={() => setPrinting(true)} />
      </Tooltip>
    </div>
  )

  const sheet = printing && <ListSheet title={title || pageTitle()} columns={shown} load={load} canExport={canExport} onClose={() => setPrinting(false)} />
  return { columns: shown, tools, sheet }
}
