import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import PrintModal from '@/components/PrintModal'
import { plain } from './plain'

/**
 * মূসক-৬.১ (ক্রয় হিসাব পুস্তক) — NBR এর অফিসিয়াল ছক হুবহু: ২১ কলাম, গ্রুপ হেডার, আড়াআড়ি A4।
 * সরকারি ফরম, তাই প্যানেলের ভাষা যা-ই হোক লেখা বাংলায় (i18n key acc.mushak.b6* — bn ও en দুটোতেই বাংলা)।
 * আমরা ISP: মজুদ, উৎপাদনে ব্যবহার ও প্রান্তিক জেরের ঘর প্রযোজ্য নয় — কলাম থাকে, ঘর ফাঁকা ("-")।
 * data = GET /studio/accounts/mushak/purchases এর রেসপন্স।
 */

// কলাম নম্বরের সারি — (১৫) ও (১৬) এর সূত্রসহ, সরকারি ছকের মতো
const NUMBERS = ['(১)', '(২)', '(৩)', '(৪)', '(৫)', '(৬)', '(৭)', '(৮)', '(৯)', '(১০)', '(১১)', '(১২)', '(১৩)', '(১৪)', '(১৫)=(৩+১১)', '(১৬)=(৪+১২)', '(১৭)', '(১৮)', '(১৯)', '(২০)', '(২১)']

const DASH = '-'
const showDay = (d) => (d ? dayjs(d).format('DD-MM-YYYY') : DASH)
const showQty = (row) => (row.qty ? `${row.qty} ${row.unit || ''}`.trim() : DASH)

export default function Book61({ data, onClose }) {
  const { t } = useTranslation()
  const seller = data?.seller ?? {}
  const rows = data?.rows ?? []
  const totals = data?.totals ?? {}

  return (
    <PrintModal title={`${t('acc.mushak.forms.purchases')} · ${t('acc.mushak.books.purchases')}`} width={1180} header={false} loading={!data} onClose={onClose}>
      {data && (
        <div style={{ fontSize: 12 }}>
          <div style={{ textAlign: 'right', marginBottom: 4 }}>
            <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{t('acc.mushak.forms.purchases')}</span>
          </div>
          <div style={{ border: '1px solid #262626', borderBottom: 0, padding: '6px 8px', textAlign: 'center' }}>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b61.head')}</div>
            <div>{[seller.name, seller.address, seller.bin].filter(Boolean).join(', ') || '………………………………'}</div>
            <div style={{ fontWeight: 700, marginTop: 4 }}>{t('acc.mushak.books.purchases')}</div>
            <div>{t('acc.mushak.b6.applies')}</div>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b61.rule')}</div>
            <div style={{ marginTop: 4 }}>
              {t('acc.mushak.taxPeriod')}: {dayjs(`${data.month}-01`).format('MM-YYYY')}
            </div>
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table print-wide" style={{ textAlign: 'center' }}>
              <thead>
                <tr>
                  <th colSpan={21} style={{ textAlign: 'center' }}>
                    {t('acc.mushak.b61.banner')}
                  </th>
                </tr>
                <tr>
                  <th rowSpan={3}>{t('acc.mushak.b6.serial')}</th>
                  <th rowSpan={3}>{t('acc.mushak.b6.date')}</th>
                  <th colSpan={2}>{t('acc.mushak.b61.opening')}</th>
                  <th colSpan={10}>{t('acc.mushak.b61.purchased')}</th>
                  <th colSpan={2}>{t('acc.mushak.b61.totalInput')}</th>
                  <th colSpan={2}>{t('acc.mushak.b61.used')}</th>
                  <th colSpan={2}>{t('acc.mushak.b61.closing')}</th>
                  <th rowSpan={3}>{t('acc.mushak.b6.remarks')}</th>
                </tr>
                <tr>
                  <th rowSpan={2}>{t('acc.mushak.b6.qtyUnit')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.valueNoTax')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b61.challanNo')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.date')}</th>
                  <th colSpan={3}>{t('acc.mushak.b61.seller')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.description')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qty')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.valueNoTax')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.sd')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.vat')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qtyUnit')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.valueNoTax')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qtyUnit')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.valueNoTax')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.qtyUnit')}</th>
                  <th rowSpan={2}>{t('acc.mushak.b6.valueNoTax')}</th>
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
                  <tr key={`${row.challan_no ?? ''}-${row.date}-${i}`}>
                    <td>{i + 1}</td>
                    <td className="day">{showDay(row.date)}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{row.challan_no || DASH}</td>
                    <td className="day">{showDay(row.challan_date)}</td>
                    <td style={{ textAlign: 'left' }}>{row.supplier || DASH}</td>
                    <td style={{ textAlign: 'left' }}>{row.address || DASH}</td>
                    <td>{row.supplier_bin || DASH}</td>
                    <td style={{ textAlign: 'left' }}>{row.description}</td>
                    <td>{showQty(row)}</td>
                    <td className="num">{plain(row.net)}</td>
                    <td className="num">{plain(row.sd)}</td>
                    <td className="num">{plain(row.vat)}</td>
                    <td>{showQty(row)}</td>
                    <td className="num">{plain(row.net)}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                    <td>{DASH}</td>
                  </tr>
                ))}
                <tr style={{ fontWeight: 700 }}>
                  <td colSpan={11}>{t('acc.mushak.grand')}</td>
                  <td className="num">{plain(totals.net)}</td>
                  <td className="num">{plain(totals.sd)}</td>
                  <td className="num">{plain(totals.vat)}</td>
                  <td />
                  <td className="num">{plain(totals.net)}</td>
                  <td colSpan={5} />
                </tr>
              </tbody>
            </table>
          </div>
          <div style={{ marginTop: 10, fontSize: 11 }}>
            <div style={{ fontWeight: 700 }}>{t('acc.mushak.b6.specialNote')}</div>
            <div>{t('acc.mushak.b61.note1')}</div>
            <div>{t('acc.mushak.b61.note2')}</div>
            <div>{t('acc.mushak.b61.note3')}</div>
          </div>
        </div>
      )}
    </PrintModal>
  )
}
