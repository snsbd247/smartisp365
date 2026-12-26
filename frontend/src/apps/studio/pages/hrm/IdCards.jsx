import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import { useBlobUrl } from '@/hooks/useBlobUrl'
import { useCompany } from '@/hooks/useCompany'
import { photoUrl } from './photoUrl'

function Photo({ employee }) {
  const src = useBlobUrl(photoUrl(employee))
  return src ? <img className="id-photo" src={src} alt="" /> : <div className="id-photo" />
}

// কর্মচারীর আইডি কার্ড: সামনে ও পেছনে পাশাপাশি, সাধারণ কার্ডের মাপে (৫৪ × ৮৬ মিমি); কেটে মাঝখানে ভাঁজ করে ল্যামিনেট করা যায়
export default function IdCards({ employees, onClose }) {
  const { t } = useTranslation()
  const company = useCompany()
  const contact = [company.hotline, company.phone].filter(Boolean).join(', ')
  return (
    <PrintModal title={`${t('hr.idCard')} (${employees.length})`} width={760} header={false} onClose={onClose} toolbar={t('hr.idCardHelp')}>
      <div className="id-cards">
        {employees.map((e) => (
          <div key={e.id} className="id-pair">
            <div className="id-card">
              <div className="id-top">{company.logo ? <img src={company.logo} alt={company.name} /> : <strong>{company.name}</strong>}</div>
              {e.photo ? <Photo employee={e} /> : <div className="id-photo" />}
              <div className="id-name">{e.name}</div>
              <div className="id-role">{e.designation || e.department}</div>
              <table>
                <tbody>
                  <tr><td>{t('hr.idNo')}</td><td>{e.code}</td></tr>
                  {e.department && e.designation && <tr><td>{t('hr.department')}</td><td>{e.department}</td></tr>}
                  {e.mobile && <tr><td>{t('login.mobile')}</td><td>{e.mobile}</td></tr>}
                </tbody>
              </table>
              <div className="id-band">{company.name}</div>
            </div>
            <div className="id-card id-back">
              <div className="id-band">{t('hr.idCard')}</div>
              <p>{t('hr.idFound')}</p>
              <strong>{company.name}</strong>
              <div>{company.address}</div>
              <div>{contact}</div>
              <table>
                <tbody>
                  {e.branch && <tr><td>{t('profile.branch')}</td><td>{e.branch}</td></tr>}
                  <tr><td>{t('hr.joinDate')}</td><td><DateText value={e.join_date} withTime={false} /></td></tr>
                </tbody>
              </table>
              <div className="id-sign">{t('cust.companySign')}</div>
            </div>
          </div>
        ))}
      </div>
    </PrintModal>
  )
}
