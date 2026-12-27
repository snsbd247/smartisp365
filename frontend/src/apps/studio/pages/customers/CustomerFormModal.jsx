import { useEffect } from 'react'
import { Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { logoUrl } from '@/hooks/useCompany'
import PrintModal from '@/components/PrintModal'
import { money, speed } from '@/utils/money'

// কাস্টমার ফর্ম (A4): লোগো, কাস্টমারের ছবি ও তথ্য, কানেকশন, শর্তাবলি, দুই পক্ষের স্বাক্ষর।
// customer না দিলে ফাঁকা ফর্ম (নতুন কাস্টমারের হাতে লিখে পূরণের জন্য)। শর্তাবলি: সেটিংস → কোম্পানি।
export default function CustomerFormModal({ customer, autoPrint, onClose }) {
  const { t } = useTranslation()
  const { data: company, error } = useQuery({
    queryKey: ['studio', 'customer-form'],
    queryFn: async () => (await api.get('/studio/customer-form')).data.data,
    staleTime: 60_000,
  })
  const photoDoc = customer?.documents?.find((d) => d.type === 'photo' && d.mime?.startsWith('image/'))
  const { data: photo } = useQuery({
    queryKey: ['studio', 'document-blob', photoDoc?.id],
    enabled: !!photoDoc,
    queryFn: async () => URL.createObjectURL((await api.get(`/studio/documents/${photoDoc.id}`, { responseType: 'blob' })).data),
    staleTime: Infinity,
    gcTime: 0,
  })
  useEffect(() => () => photo && URL.revokeObjectURL(photo), [photo])

  const service = customer?.services?.[0]
  const terms = (company?.form_terms || '').split('\n').map((line) => line.trim()).filter(Boolean)
  const value = (v) => v ?? ''
  const row = (label, v) => (
    <tr key={label}>
      <th style={{ width: '32%' }}>{label}</th>
      <td style={{ height: 26 }}>{customer ? value(v) : ''}</td>
    </tr>
  )

  return (
    <PrintModal autoPrint={autoPrint} title={t(customer ? 'cust.form' : 'cust.blankForm')} width={820} header={false} loading={!company} error={error} onClose={onClose}>
      {company && (
        <div style={{ fontSize: 13 }}>
          <div style={{ display: 'flex', gap: 16, alignItems: 'flex-start', borderBottom: '2px solid #1565c0', paddingBottom: 8 }}>
            {company.logo_version && <img src={logoUrl(company.logo_version)} alt="" style={{ maxHeight: 64, maxWidth: 120 }} />}
            <div style={{ flex: 1 }}>
              <div style={{ fontSize: 20, fontWeight: 700 }}>{company.name || t('app.name')}</div>
              <div>{company.address}</div>
              <div>{[company.hotline, company.phone, company.email].filter(Boolean).join(' · ')}</div>
              {company.btrc_license && (
                <div>
                  {t('company.btrc_license')}: {company.btrc_license}
                </div>
              )}
            </div>
            <div
              style={{ width: 110, height: 130, border: '1px solid #8c8c8c', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#8c8c8c', overflow: 'hidden' }}
            >
              {photo ? <img src={photo} alt="" style={{ width: '100%', height: '100%', objectFit: 'cover' }} /> : t('cust.photo')}
            </div>
          </div>

          <div style={{ textAlign: 'center', fontSize: 16, fontWeight: 700, margin: '12px 0' }}>{t('cust.formTitle')}</div>
          <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }}>
            <span>
              {t('cust.code')}: <strong>{customer?.code || '____________'}</strong>
            </span>
            <span>
              {t('cust.signDate')}: {customer ? dayjs().format('DD-MM-YYYY') : '____________'}
            </span>
          </div>

          <table className="print-table" style={{ marginBottom: 12 }}>
            <tbody>
              {row(t('common.name'), customer?.name)}
              {row(t('cust.fatherName'), customer?.father_name)}
              {row(t('login.mobile'), [customer?.mobile, customer?.alt_mobile].filter(Boolean).join(', '))}
              {row(t('profile.email'), customer?.email)}
              {row(t('cust.nid'), customer?.nid_masked)}
              {row(t('cust.dob'), customer?.dob && dayjs(customer.dob).format('DD-MM-YYYY'))}
              {row(t('portal.address'), customer?.address)}
              {row(t('cust.area'), [customer?.area, customer?.zone, customer?.branch].filter(Boolean).join(', '))}
            </tbody>
          </table>

          <Typography.Text strong>{t('cust.connectionInfo')}</Typography.Text>
          <table className="print-table" style={{ margin: '4px 0 12px' }}>
            <tbody>
              {row(t('cust.package'), service?.package)}
              {row(t('pkg.speed'), service && `${speed(service.speed[0])} / ${speed(service.speed[1])}`)}
              {row(t('cust.monthlyFee'), service && money(service.fee))}
              {row(t('common.type'), service && t(`pkg.types.${service.connection_type}`, service.connection_type))}
              {row(t('cust.username'), service?.username && <span className="latin">{service.username}</span>)}
              {row(t('cust.connectionDate'), customer?.connection_date && dayjs(customer.connection_date).format('DD-MM-YYYY'))}
              {row(t('cust.billingDay'), service?.billing_day)}
            </tbody>
          </table>

          {terms.length ? (
            <>
              <Typography.Text strong>{t('cust.terms')}</Typography.Text>
              <ol style={{ margin: '4px 0 12px', paddingLeft: 20 }}>
                {terms.map((term, i) => (
                  <li key={i}>{term.replace(/^(?:[0-9০-৯]+[.)।:]|[-•*])\s*/, '')}</li>
                ))}
              </ol>
            </>
          ) : (
            <div className="no-print" style={{ margin: '4px 0 12px' }}>
              <Typography.Text strong>{t('cust.terms')}</Typography.Text>
              <div style={{ color: '#8c8c8c' }}>{t('cust.noTerms')}</div>
            </div>
          )}

          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 48, marginTop: 56 }}>
            {['cust.customerSign', 'cust.companySign'].map((label) => (
              <div key={label} style={{ flex: 1, textAlign: 'center' }}>
                <div style={{ borderTop: '1px solid #000', paddingTop: 4 }}>{t(label)}</div>
                <div style={{ marginTop: 16, textAlign: 'left' }}>{t('cust.signDate')}: ____________</div>
              </div>
            ))}
          </div>
        </div>
      )}
    </PrintModal>
  )
}
