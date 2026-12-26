import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import { money } from '@/utils/money'
import { lineLabel, monthText } from './constants'

// বেতনের রসিদ (Studio ও নিজের পাতায়)
export default function PayslipModal({ slip, autoPrint, onClose }) {
  const { t } = useTranslation()
  const { days, earnings, deductions } = slip.breakdown
  const cell = (label, value) => value && <div>{label}: <strong>{value}</strong></div>
  return (
    <PrintModal autoPrint={autoPrint} title={t('hr.payslipOf', { month: monthText(slip.month) })} onClose={onClose}>
      <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 16, marginBottom: 12 }}>{t('hr.payslipOf', { month: monthText(slip.month) })}</div>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '4px 16px', marginBottom: 12 }}>
        {cell(t('common.name'), slip.employee)}
        {cell(t('hr.code'), slip.code)}
        {cell(t('hr.designation'), slip.designation)}
        {cell(t('profile.branch'), slip.branch)}
        {cell(t('hr.daysInJob'), `${days.active} / ${days.total}`)}
        {cell(t('hr.day.present'), days.present + days.late || null)}
        {cell(t('hr.day.leave'), days.leave + days.unpaid || null)}
      </div>
      <table className="print-table">
        <tbody>
          {earnings.map((l, i) => (
            <tr key={`e${i}`}>
              <td>{lineLabel(l, t)}</td>
              <td className="num">{money(l.amount)}</td>
            </tr>
          ))}
          <tr>
            <td><strong>{t('hr.gross')}</strong></td>
            <td className="num"><strong>{money(slip.gross)}</strong></td>
          </tr>
          {deductions.map((l, i) => (
            <tr key={`d${i}`}>
              <td>{lineLabel(l, t)}</td>
              <td className="num">− {money(l.amount)}</td>
            </tr>
          ))}
          {slip.advance_recovery > 0 && (
            <tr>
              <td>{t('hr.advanceRecovery')}</td>
              <td className="num">− {money(slip.advance_recovery)}</td>
            </tr>
          )}
          <tr>
            <td><strong>{t('hr.net')}</strong></td>
            <td className="num"><strong style={{ fontSize: 16 }}>{money(slip.net)}</strong></td>
          </tr>
        </tbody>
      </table>
      <div style={{ marginTop: 12 }}>
        {slip.status === 'paid' && slip.paid_on ? (
          <>
            {t('hr.paidOn')}: <DateText value={slip.paid_on} withTime={false} /> {slip.account && `(${slip.account})`}
          </>
        ) : (
          t('hr.notPaid')
        )}
      </div>
      <div style={{ display: 'flex', justifyContent: 'space-between', marginTop: 56 }}>
        <span style={{ borderTop: '1px solid #333', paddingTop: 4 }}>{t('hr.employeeSign')}</span>
        <span style={{ borderTop: '1px solid #333', paddingTop: 4 }}>{t('hr.officeSign')}</span>
      </div>
    </PrintModal>
  )
}
