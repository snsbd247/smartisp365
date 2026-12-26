import { useRef, useState } from 'react'
import { Alert, App, Button } from 'antd'
import { FileExcelOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import dayjs from 'dayjs'
import { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PrintModal from '@/components/PrintModal'
import { downloadPost } from '@/utils/download'
import { columnKey, isButtons } from './columns'

const cell = (c, row, i) => {
  const value = [].concat(c.dataIndex ?? []).reduce((v, k) => v?.[k], c.dataIndex === undefined ? undefined : row)
  return c.render ? c.render(value, row, i) : value
}

// ডানে সাজানো কলামের "৳ 1,234.50" Excel এ সংখ্যা হয়; মোবাইল বা কোডের মতো বাকি সব লেখা থাকে
function excelValue(td) {
  const text = td.innerText.replace(/\s*\n\s*/g, ' · ').replace(/\s+/g, ' ').trim()
  if (!td.classList.contains('num')) return text
  const n = text.replace(/[৳,\s]/g, '')
  return /^-?\d+(\.\d+)?$/.test(n) ? Number(n) : text
}

/**
 * পুরো তালিকা (সব পেজ) কাগজের মতো দেখায়; সেখান থেকে প্রিন্ট বা Excel।
 * যে কলামগুলো তালিকায় দেখানো আছে সেগুলোই আসে, অ্যাকশন বাদে। load() = { rows, total }
 */
export default function ListSheet({ title, columns, load, canExport = true, onClose }) {
  const { t } = useTranslation()
  const { base } = useAuth()
  const { message } = App.useApp()
  const table = useRef(null)
  const [saving, setSaving] = useState(false)
  const { data, error } = useQuery({ queryKey: ['list-sheet'], queryFn: load, staleTime: 0, gcTime: 0, retry: false, refetchOnWindowFocus: false })
  const shown = columns.filter((c) => !isButtons(c))

  async function excel() {
    setSaving(true)
    try {
      const [head, ...body] = [...table.current.rows].map((tr) => [...tr.cells].map(excelValue))
      await downloadPost(`${base}/list-export`, { title, header: head.map(String), rows: body })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <PrintModal
      title={title}
      width="min(1200px, 96vw)"
      loading={!data}
      error={error}
      onClose={onClose}
      extra={
        canExport && (
          <Button key="excel" icon={<FileExcelOutlined />} loading={saving} disabled={!data?.rows.length} onClick={excel}>
            {t('common.excel')}
          </Button>
        )
      }
      toolbar={data && data.total > data.rows.length && <Alert type="warning" showIcon title={t('list.tooMany', { shown: data.rows.length, total: data.total })} />}
    >
      {data && (
        <div className="list-sheet">
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, marginBottom: 8 }}>
            <strong>{title}</strong>
            <span>
              {t('common.total', { total: data.rows.length })} · {dayjs().format('DD-MM-YYYY hh:mm A')}
            </span>
          </div>
          <table className="print-table" ref={table}>
            <thead>
              <tr>
                <th>#</th>
                {shown.map((c) => (
                  <th key={columnKey(c)} className={c.align === 'right' ? 'num' : undefined}>
                    {c.title}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.rows.map((row, i) => (
                <tr key={i}>
                  <td>{i + 1}</td>
                  {shown.map((c) => (
                    <td key={columnKey(c)} className={c.align === 'right' ? 'num' : undefined}>
                      {cell(c, row, i)}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </PrintModal>
  )
}
