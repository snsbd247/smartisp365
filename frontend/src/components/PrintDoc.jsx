import { Divider } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import PrintModal from '@/components/PrintModal'
import PrintRows from '@/apps/studio/pages/billing/PrintRows'

/**
 * তালিকার প্রিন্ট বাটন থেকে একটা কাগজ: কোম্পানির হেডার, তথ্যের সারি, মালের টেবিল, যোগফল ও স্বাক্ষর।
 * url দিলে সেখান থেকে তথ্য আনে, নাহলে data (তালিকার সারিই)। খুললেই প্রিন্টের জানালা আসে।
 * build(data) = { rows: [[লেবেল, মান, মোটা?]], columns: [{ title, num, render }], lines: [], totals: [[লেবেল, মান, মোটা?]], note }
 * signs = স্বাক্ষরের ঘর
 */
export default function PrintDoc({ title, url, data: given, build, signs, onClose, width = 720 }) {
  const { t } = useTranslation()
  const { data: fetched, error } = useQuery({ queryKey: ['print', url], enabled: !!url, queryFn: async () => (await api.get(url)).data.data })
  const data = url ? fetched : given
  const doc = data && build(data)
  return (
    <PrintModal autoPrint title={title} width={width} loading={!data} error={error} onClose={onClose}>
      {doc && (
        <>
          <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 16 }}>{title}</div>
          <PrintRows rows={doc.rows.filter(Boolean)} />
          {doc.lines?.length > 0 && (
            <table className="print-table">
              <thead>
                <tr>
                  {doc.columns.map((c) => (
                    <th key={c.title} className={c.num ? 'num' : undefined}>{c.title}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {doc.lines.map((line, i) => (
                  <tr key={line.id ?? i}>
                    {doc.columns.map((c) => (
                      <td key={c.title} className={c.num ? 'num' : undefined}>{c.render(line, i)}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          {doc.totals && <PrintRows rows={doc.totals.filter(Boolean)} />}
          {doc.note && (
            <>
              <Divider style={{ margin: '8px 0' }} />
              <div style={{ whiteSpace: 'pre-wrap' }}>{doc.note}</div>
            </>
          )}
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, marginTop: 64 }}>
            {(signs ?? [t('cust.customerSign'), t('cust.companySign')]).map((s) => (
              <span key={s} style={{ borderTop: '1px solid #8c8c8c', paddingTop: 4, minWidth: 160, textAlign: 'center' }}>{s}</span>
            ))}
          </div>
        </>
      )}
    </PrintModal>
  )
}
