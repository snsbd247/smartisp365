import { Fragment } from 'react'
import { Table } from 'antd'
import { useTableTools } from './useTableTools'

const flat = (rows) => rows.flatMap((r) => [r, ...flat(r.children ?? [])])

/**
 * একবারে সব সারি আসে এমন তালিকা: antd Table + কলাম বাছাই, প্রিন্ট ও Excel।
 * name = তালিকার নাম (কলাম মনে রাখার জন্য) · title = কাগজের শিরোনাম (না দিলে পেজের নাম) · toolbar = বাম পাশের ফিল্টার · view = useFilters এর তৃতীয় মান
 */
export default function ListTable({ name, title, toolbar, view, columns: all, canExport, summary, ...props }) {
  const columns = all.filter(Boolean)
  const rows = props.dataSource ?? []
  const load = () => {
    const list = flat(rows)
    return { rows: list, total: list.length }
  }
  const { columns: shown, tools, sheet, version } = useTableTools({ id: name, title, columns, view, canExport, load })
  return (
    <>
      {(toolbar || view || rows.length > 0) && (
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 12 }}>
          <Fragment key={version}>{toolbar}</Fragment>
          {tools}
        </div>
      )}
      {/* নিচের যোগফলের সারি কলামের ঘর গুনে বসে, তাই কলাম লুকানো থাকলে আসে না */}
      <Table rowKey="id" size="middle" scroll={{ x: 'max-content' }} pagination={false} {...props} columns={shown} summary={shown.length === columns.length ? summary : undefined} />
      {sheet}
    </>
  )
}
