import { useCompany } from '@/hooks/useCompany'

// কাগজের মাথায় কোম্পানির লোগো, নাম ও যোগাযোগ
export default function PrintHeader() {
  const company = useCompany()
  return (
    <div className="print-head">
      {company.logo && <img src={company.logo} alt="" />}
      <div className="print-head-name">{company.name}</div>
      <div>{company.address}</div>
      <div>{[company.hotline, company.phone].filter(Boolean).join(' · ')}</div>
    </div>
  )
}
