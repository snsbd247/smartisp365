import { Table } from 'antd'
import FilterCard from './FilterCard'
import { splitToolbar } from './parts'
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
  const { columns: shown, tools, sheet } = useTableTools({ id: name, title, columns, canExport, load })
  const parts = splitToolbar(view && toolbar)
  return (
    <>
      {view && (
        <FilterCard id={name} view={view} fields={parts.fields} />
      )}
      {((toolbar && !view) || parts.buttons.length > 0 || rows.length > 0) && (
        <div className="list-plain">
          {view ? parts.buttons : toolbar}
          {tools}
        </div>
      )}
      <div className="panel-card list-card">
        {/* নিচের যোগফলের সারি কলামের ঘর গুনে বসে, তাই কলাম লুকানো থাকলে আসে না */}
        <Table rowKey="id" size="middle" scroll={{ x: 'max-content' }} pagination={false} {...props} columns={shown} summary={shown.length === columns.length ? summary : undefined} />
      </div>
      {sheet}
    </>
  )
}
