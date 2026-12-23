import { useState } from 'react'
import { DatePicker } from 'antd'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import { money } from '@/utils/money'
import { amount, DAY, rangePresets } from './utils'

// একজন স্টাফের হাতের টাকার হিসাব: কার থেকে কত নিয়েছে, কত জমা দিয়েছে। url = Studio বা স্টাফ অ্যাপের API
export default function WalletStatement({ url, name, onClose }) {
  const { t } = useTranslation()
  const [range, setRange] = useState(() => [dayjs().subtract(29, 'day'), dayjs()])
  const params = { from: range[0].format(DAY), to: range[1].format(DAY) }
  const { data, error } = useQuery({
    queryKey: ['wallet-statement', url, params],
    queryFn: async () => (await api.get(url, { params })).data.data,
    placeholderData: (previous) => previous,
  })

  return (
    <PrintModal
      title={t('acc.walletStatement', { name: name ?? '' })}
      width={760}
      loading={!data}
      error={error}
      onClose={onClose}
      toolbar={
        <DatePicker.RangePicker
          value={range}
          format="DD-MM-YYYY"
          allowClear={false}
          inputReadOnly
          disabledDate={(d) => d.isAfter(dayjs(), 'day')}
          onChange={(value) => value && setRange(value)}
          presets={rangePresets(t)}
        />
      }
    >
      {data && (
        <>
          <div style={{ textAlign: 'center', marginBottom: 12 }}>
            <div style={{ fontWeight: 700, fontSize: 16 }}>{t('acc.walletStatement', { name: data.user.name })}</div>
            <DateText value={data.from} withTime={false} /> — <DateText value={data.to} withTime={false} />
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table">
              <thead>
                <tr>
                  <th>{t('bill.date')}</th>
                  <th>{t('bill.description')}</th>
                  <th className="num">{t('acc.cashIn')}</th>
                  <th className="num">{t('acc.cashOut')}</th>
                  <th className="num">{t('acc.inHand')}</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td colSpan={2}>
                    <strong>{t('bill.closing')}</strong>
                  </td>
                  <td className="num">
                    <strong>{money(data.in)}</strong>
                  </td>
                  <td className="num">
                    <strong>{money(data.out)}</strong>
                  </td>
                  <td className="num">
                    <strong>{money(data.closing)}</strong>
                  </td>
                </tr>
                {data.rows.map((r) => (
                  <tr key={r.id}>
                    <td style={{ whiteSpace: 'nowrap' }}>
                      <DateText value={r.date} withTime={false} />
                    </td>
                    <td>{r.note}</td>
                    <td className="num">{amount(r.in)}</td>
                    <td className="num">{amount(r.out)}</td>
                    <td className="num">{money(r.balance)}</td>
                  </tr>
                ))}
                {data.rows.length === 0 && (
                  <tr>
                    <td colSpan={5} style={{ textAlign: 'center', color: '#8c8c8c' }}>
                      {t('bill.noEntries')}
                    </td>
                  </tr>
                )}
                <tr>
                  <td colSpan={4}>
                    <strong>{t('bill.opening')}</strong>
                  </td>
                  <td className="num">
                    <strong>{money(data.opening)}</strong>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </>
      )}
    </PrintModal>
  )
}
