import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import PrintModal from '@/components/PrintModal'
import { plain } from './plain'

/**
 * মূসক-৬.২ (বিক্রয় হিসাব পুস্তক) — NBR এর অফিসিয়াল ছক হুবহু: ১৯ কলাম, গ্রুপ হেডার, আড়াআড়ি A4।
 * সরকারি ফরম, তাই লেখা বাংলায় (i18n key acc.mushak.b6* — bn ও en দুটোতেই বাংলা)।
 * আমরা ISP: উৎপাদন ও মজুদের ঘর প্রযোজ্য নয় — কলাম থাকে, ঘর ফাঁকা ("-")।
 * data = GET /studio/accounts/mushak/sales এর রেসপন্স।
 */

const NUMBERS = ['(১)', '(২)', '(৩)', '(৪)', '(৫)', '(৬)', '(৭)', '(৮)', '(৯)', '(১০)', '(১১)', '(১২)', '(১৩)', '(১৪)', '(১৫)', '(১৬)', '(১৭)', '(১৮)', '(১৯)']

const DASH = '-'
const showDay = (d) => (d ? dayjs(d).format('DD-MM-YYYY') : DASH)
const showQty = (row) => (row.qty ? `${row.qty} ${row.unit || ''}`.trim() : DASH)

export default function Book62({ data, onClose }) {
  const { t } = useTranslation()
  const seller = data?.seller ?? {}
  const rows = data?.rows ?? []
  const totals = data?.totals ?? {}

  return (
    <PrintModal title={`${t('acc.mushak.forms.sales')} · ${t('acc.mushak.books.sales')}`} width={1180} header={false} loading={!data} onClose={onClose}>
      {data && (
        <div style={{ fontSize: 12 }}>
          <div style={{ textAlign: 'center', fontWeight: 700 }}>{t('acc.mushak.government')}</div>
          <div style={{ textAlign: 'center', fontWeight: 700 }}>{t('acc.mushak.board')}</div>
          <div style={{ textAlign: 'right', marginBottom: 4 }}>
            <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{t('acc.mushak.forms.sales')}</span>
          </div>
          <div style={{ border: '1px solid #262626', borderBottom: 0, padding: '6px 8px', textAlign: 'center' }}>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b62.head')}</div>
            <div>{[seller.name, seller.address, seller.bin].filter(Boolean).join(', ') || '………………………………'}</div>
            <div style={{ fontWeight: 700, marginTop: 4 }}>{t('acc.mushak.books.sales')}</div>
            <div>{t('acc.mushak.b6.applies')}</div>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b62.rule')}</div>
            <div style={{ marginTop: 4 }}>
              {t('acc.mushak.taxPeriod')}: {dayjs(`${data.month}-01`).format('MM-YYYY')}
            </div>
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table print-wide" style={{ textAlign: 'center' }}>
              <thead>
                <tr>
                  <th colSpan={19} style={{ textAlign: 'center' }}>
                    {t('acc.mushak.b62.banner')}
                  </th>
                </tr>
                <tr>
                  <th rowSpan={3}>{t('acc.mushak.b6.serial')}</th>
                  <th rowSpan={3}>{t('acc.mushak.b6.date')}</th>
                  <th colSpan={2}>{t('acc.mushak.b62.opening')}</th>
                  <th colSpan={2}>{t('acc.mushak.b62.production')}</th>
                  <th colSpan={3}>{t('acc.mushak.b62.buyer')}</th>
                  <th colSpan={2}>{t('acc.mushak.b62.challan')}</th>
                  <th colSpan={5}>{t('acc.mushak.b62.sold')}</th>
                  <th colSpan={2}>{t('acc.mushak.b62.closing')}</th>
                  <th rowSpan={3}>{t('acc.mushak.b6.remarks')}</th>
                </tr>
                <tr>
                  <th rowSpan={2}>{t('acc.mushak.b6.qty')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.value')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qty')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.value')}</th>
                  <th colSpan={3} />
                  <th rowSpan={2}>{t('acc.mushak.b6.number')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.date')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.description')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qty')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b62.taxableValue')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.sd')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.vat')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qty')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.value')}</th>
                </tr>
                <tr>
                  <th>{t('acc.mushak.b6.name')}</th>
                  <th>{t('acc.mushak.b6.address')}</th>
                  <th>{t('acc.mushak.b6.reg')}</th>
                </tr>
                <tr>
                  {NUMBERS.map((n) => (
                    <th key={n} style={{ fontWeight: 400 }}>
                      {n}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {rows.map((row, i) => (
                  <tr key={`${row.challan_no ?? ''}-${row.date}-${i}`} style={row.cancelled ? { color: '#8c8c8c', background: '#fafafa' } : undefined}>
                    <td>{i + 1}</td>
                    <td className="day">{showDay(row.date)}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td style={{ textAlign: 'left' }}>{row.buyer || DASH}</td>
                    <td style={{ textAlign: 'left' }}>{row.address || DASH}</td>
                    <td>{row.buyer_bin || DASH}</td>
                    <td>{row.challan_no || DASH}</td>
                    <td className="day">{showDay(row.challan_date)}</td>
                    <td style={{ textAlign: 'left' }}>{row.description}</td>
                    <td>{showQty(row)}</td>
                    <td className="num">{plain(row.net)}</td>
                    <td className="num">{plain(row.sd)}</td>
                    <td className="num">{plain(row.vat)}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{row.cancelled ? t('acc.mushak.cancelled') : DASH}</td>
                  </tr>
                ))}
                <tr style={{ fontWeight: 700 }}>
                  <td colSpan={13}>{t('acc.mushak.grand')}</td>
                  <td className="num">{plain(totals.net)}</td>
                  <td className="num">{plain(totals.sd)}</td>
                  <td className="num">{plain(totals.vat)}</td>
                  <td colSpan={3} />
                </tr>
              </tbody>
            </table>
          </div>
          <div style={{ marginTop: 10, fontSize: 11 }}>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b6.specialNote')}</div>
            <div>{t('acc.mushak.b62.note1')}</div>
          </div>
        </div>
      )}
    </PrintModal>
  )
}
