import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import MushakInfo from './MushakInfo'
import { plain } from './plain'

/**
 * মূসক-৯.১ (মূল্য সংযোজন কর দাখিলপত্র) — জাতীয় রাজস্ব বোর্ডের অফিসিয়াল ছক হুবহু:
 * অংশ-১ থেকে অংশ-১০, সারি (নোট) ১ থেকে ৬৪। অপ্রযোজ্য সারি ছক থেকে বাদ যায় না, ০ বসে।
 * সারির লেখা সার্ভার (MushakReturn) থেকেই আসে — সরকারি ফরমের ভাষা, তাই অনুবাদ হয় না।
 *
 * data = GET /studio/accounts/mushak/return91 এর ডেটা (MushakReturn::build()).
 * শুধু কাগজের অংশটুকু — PrintModal এর ভেতরে বসাতে হয়।
 */
export default function Return91({ data }) {
  const { t } = useTranslation()
  if (!data) return null
  const seller = data.seller ?? {}

  return (
    <div style={{ fontSize: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
        <div style={{ flex: 1 }} />
        <div style={{ textAlign: 'center', flex: 3 }}>
          <div style={{ fontWeight: 700 }}>{t('acc.mushak.government')}</div>
          <div style={{ fontWeight: 700 }}>{t('acc.mushak.board')}</div>
          <div style={{ fontWeight: 700, fontSize: 16, marginTop: 6 }}>{t('acc.mushak.r91.title')}</div>
          <div>{t('acc.mushak.rules.return')}</div>
        </div>
        <div style={{ flex: 1, textAlign: 'right' }}>
          <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{t('acc.mushak.forms.return')}</span>
        </div>
      </div>

      <Facts part={data.part1} />
      <Facts part={data.part2} />

      <Part part={data.part3} t={t} cols={['value', 'vat', 'sd']} grouped />
      <Part part={data.part4} t={t} cols={['value', 'vat']} grouped />
      <Part part={data.part5} t={t} cols={['amount']} />
      <Part part={data.part6} t={t} cols={['amount']} />
      <Part part={data.part7} t={t} cols={['amount']} noSubform />
      <Part part={data.part8} t={t} cols={['amount']} code />
      <Part part={data.part9} t={t} cols={['amount']} noSubform />

      <Caption>{t('acc.mushak.r91.declarationTitle')}</Caption>
      <div style={{ border: '1px solid #262626', borderTop: 0, padding: '6px 8px' }}>{t('acc.mushak.r91.declaration')}</div>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, marginTop: 12 }}>
        <MushakInfo
          rows={[
            [t('acc.mushak.r91.personName'), seller.signatory || '………………………………'],
            [t('acc.mushak.post'), seller.signatory_title || '………………………………'],
            [t('acc.mushak.r91.filedOn'), dayjs(`${data.month}-01`).add(1, 'month').date(15).format('DD-MM-YYYY')],
            [t('acc.mushak.r91.mobile'), '………………………………'],
            [t('acc.mushak.r91.email'), '………………………………'],
          ]}
        />
        <div style={{ alignSelf: 'flex-end', textAlign: 'center' }}>
          <div>………………………………</div>
          <div>{t('acc.mushak.signature')}</div>
        </div>
      </div>
    </div>
  )
}

// অংশের শিরোনামের পট্টি — অফিসিয়াল ছকে প্রতিটি অংশের উপরে
function Caption({ children }) {
  return (
    <div style={{ background: '#fbe3d0', border: '1px solid #262626', fontWeight: 700, textAlign: 'center', padding: '3px 0', marginTop: 14 }}>{children}</div>
  )
}

// অংশ-১ ও অংশ-২: শুধু "বিবরণ : মান" সারি, টাকার অঙ্ক নেই
function Facts({ part }) {
  if (!part) return null
  return (
    <>
      <Caption>{part.title}</Caption>
      <table className="print-table" style={{ marginTop: 0 }}>
        <tbody>
          {part.rows.map((row) => (
            <tr key={row.note}>
              <td style={{ width: 50 }} className="num">
                ({row.note})
              </td>
              <td>{row.item}</td>
              <td style={{ width: '55%' }}>{row.text || '—'}</td>
            </tr>
          ))}
          {part.note && (
            <tr>
              <td />
              <td colSpan={2} style={{ fontSize: 11 }}>
                {part.note}
              </td>
            </tr>
          )}
        </tbody>
      </table>
    </>
  )
}

// অংশ-৩ থেকে ৯: নোট নম্বরসহ অঙ্কের ছক
function Part({ part, t, cols, grouped = false, code = false, noSubform = false }) {
  if (!part) return null
  const spans = grouped ? groupSpans(part.rows) : {}

  return (
    <>
      <Caption>{part.title}</Caption>
      <table className="print-table print-wide" style={{ marginTop: 0 }}>
        <thead>
          <tr>
            <th colSpan={grouped ? 2 : 1}>{part.nature}</th>
            <th style={{ width: 50 }}>{t('acc.mushak.r91.note')}</th>
            {code && <th>{t('acc.mushak.r91.code')}</th>}
            {cols.map((col) => (
              <th key={col} className="num" style={{ width: 130 }}>
                {t(`acc.mushak.r91.${col}`)}
              </th>
            ))}
            {!noSubform && <th style={{ width: 90 }}>{t('acc.mushak.r91.subform')}</th>}
          </tr>
        </thead>
        <tbody>
          {part.rows.map((row) => (
            <tr key={row.note} style={row.total ? { fontWeight: 700 } : undefined}>
              {grouped ? <GroupCells row={row} span={spans[row.note]} /> : <td>{row.group ?? row.item}</td>}
              <td className="num">{row.note}</td>
              {code && <td>{row.code}</td>}
              {cols.map((col) => (
                <td key={col} className="num">
                  {row[col] === undefined ? '' : plain(row[col])}
                </td>
              ))}
              {!noSubform && <td>{row.total ? '' : row.subform}</td>}
            </tr>
          ))}
        </tbody>
      </table>
    </>
  )
}

// একই গ্রুপের পরপর সারিগুলো এক ঘরে জোড়া লাগে (অফিসিয়াল ছকের মতো)
function groupSpans(rows) {
  const spans = {}
  for (let i = 0; i < rows.length; i++) {
    if (rows[i].total || !rows[i].item) continue
    if (i > 0 && rows[i - 1].group === rows[i].group && rows[i - 1].item && !rows[i - 1].total) continue
    let n = 1
    while (i + n < rows.length && rows[i + n].group === rows[i].group && rows[i + n].item && !rows[i + n].total) n++
    spans[rows[i].note] = n
  }
  return spans
}

function GroupCells({ row, span }) {
  if (row.total || !row.item) {
    return (
      <td colSpan={2} style={row.total ? undefined : { fontWeight: 500 }}>
        {row.group}
      </td>
    )
  }
  return (
    <>
      {span ? <td rowSpan={span}>{row.group}</td> : null}
      <td>{row.item}</td>
    </>
  )
}
