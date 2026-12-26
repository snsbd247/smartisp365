import { useState } from 'react'
import { DatePicker } from 'antd'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import { money } from '@/utils/money'

const DAY = 'YYYY-MM-DD'

// কর্মচারীর স্টেটমেন্ট: বেতন, অগ্রিম ও পেমেন্ট; শেষে তার পাওনা (ঋণাত্মক = অগ্রিম বাকি)
export default function HrStatement({ url, onClose }) {
  const { t } = useTranslation()
  const [range, setRange] = useState(() => [dayjs().subtract(11, 'month').startOf('month'), dayjs()])
  const params = { from: range[0].format(DAY), to: range[1].format(DAY) }
  const { data, error } = useQuery({
    queryKey: ['hr-statement', url, params],
    queryFn: async () => (await api.get(url, { params })).data.data,
    placeholderData: (previous) => previous,
  })
  return (
    <PrintModal
      title={t('hr.statement')}
      width={760}
      loading={!data}
      error={error}
      onClose={onClose}
      toolbar={<DatePicker.RangePicker value={range} format="DD-MM-YYYY" allowClear={false} inputReadOnly onChange={(v) => v && setRange(v)} />}
    >
      {data && (
        <>
          <div style={{ textAlign: 'center', marginBottom: 12 }}>
            <div style={{ fontWeight: 700, fontSize: 16 }}>{data.employee.name} ({data.employee.code})</div>
            <DateText value={data.from} withTime={false} /> — <DateText value={data.to} withTime={false} />
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table">
              <thead>
                <tr>
                  <th>{t('bill.date')}</th>
                  <th>{t('bill.description')}</th>
                  <th className="num">{t('hr.earned')}</th>
                  <th className="num">{t('hr.received')}</th>
                  <th className="num">{t('hr.balance')}</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td colSpan={4}><strong>{t('bill.opening')}</strong></td>
                  <td className="num"><strong>{money(data.opening)}</strong></td>
                </tr>
                {data.rows.map((r) => (
                  <tr key={r.id}>
                    <td><DateText value={r.date} withTime={false} /></td>
                    <td>{r.narration}</td>
                    <td className="num">{r.earned ? money(r.earned) : ''}</td>
                    <td className="num">{r.paid ? money(r.paid) : ''}</td>
                    <td className="num">{money(r.balance)}</td>
                  </tr>
                ))}
                <tr>
                  <td colSpan={4}><strong>{t('bill.closing')}</strong></td>
                  <td className="num"><strong>{money(data.closing)}</strong></td>
                </tr>
              </tbody>
            </table>
          </div>
          <p style={{ marginTop: 8, color: '#607D8B' }}>{t('hr.balanceHelp')}</p>
        </>
      )}
    </PrintModal>
  )
}
