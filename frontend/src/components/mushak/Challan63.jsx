import { Button } from 'antd'
import { FileProtectOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PrintModal from '@/components/PrintModal'
import { useAction } from '@/hooks/useAction'
import { inWords } from '@/utils/words'
import MushakInfo from './MushakInfo'
import { plain } from './plain'

/**
 * মূসক-৬.৩ (কর চালানপত্র) — সরকারি ছক, তাই প্যানেলের ভাষা যা-ই হোক লেখা বাংলায়।
 * সাধারণ কাস্টমারের বিল ও ডেডিকেটেড বিল দুটোতেই এই এক ছক; সার্ভার MushakView দিয়ে
 * দুই ধরনের বিলকেই এক চেহারায় পাঠায়।
 */
export default function Challan63({ url, permission = 'billing.manage', onClose }) {
  const { t, i18n } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const { data, error, refetch } = useQuery({ queryKey: ['mushak-challan', url], queryFn: async () => (await api.get(url)).data.data })
  const issued = !!data?.challan_no

  async function issue() {
    if (await run(() => api.post(url))) refetch()
  }

  return (
    <PrintModal title={t('acc.challanTitle')} width={1060} loading={!data} error={error} header={false} onClose={onClose}>
      {data && !issued && (
        <div style={{ textAlign: 'center', padding: 24 }}>
          <p>{t('acc.challanHelp')}</p>
          {can(permission) && (
            <Button type="primary" icon={<FileProtectOutlined />} onClick={issue}>
              {t('acc.issueChallan')}
            </Button>
          )}
        </div>
      )}
      {data && issued && (
        <div style={{ fontSize: 13 }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <div style={{ flex: 1 }} />
            <div style={{ textAlign: 'center', flex: 3 }}>
              <div style={{ fontWeight: 700 }}>{t('acc.mushak.government')}</div>
              <div style={{ fontWeight: 700 }}>{t('acc.mushak.board')}</div>
              <div style={{ fontWeight: 700, fontSize: 16, marginTop: 6 }}>{t('acc.mushak.title')}</div>
              <div>{t('acc.mushak.rule')}</div>
            </div>
            <div style={{ flex: 1, textAlign: 'right' }}>
              <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{t('acc.mushak.form')}</span>
            </div>
          </div>
          {data.status === 'cancelled' && (
            <div style={{ textAlign: 'center', color: '#cf1322', fontWeight: 700, marginTop: 8 }}>{t('acc.mushak.cancelled')}</div>
          )}
          <div style={{ margin: '12px 0' }}>
            <MushakInfo
              rows={[
                [t('acc.mushak.sellerName'), data.seller.name || t('app.name')],
                [t('acc.mushak.sellerBin'), data.seller.bin || '………………………………'],
                [t('acc.mushak.sellerAddress'), data.seller.address],
              ]}
            />
          </div>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, flexWrap: 'wrap', marginBottom: 12 }}>
            <div style={{ flex: '1 1 360px' }}>
              <MushakInfo
                rows={[
                  [t('acc.mushak.buyerName'), data.buyer.name],
                  [t('acc.mushak.buyerBin'), data.buyer.bin || '—'],
                  [t('acc.mushak.buyerAddress'), data.buyer.address || '—'],
                  [t('acc.mushak.destination'), data.buyer.address || '—'],
                ]}
              />
            </div>
            <MushakInfo
              rows={[
                [t('acc.mushak.number'), <strong key="n">{data.challan_no}</strong>],
                [t('acc.mushak.date'), dayjs(data.challan_at).format('DD-MM-YYYY')],
                [t('acc.mushak.time'), dayjs(data.challan_at).format('hh:mm A')],
                [t('acc.mushak.bill'), data.bill_number],
              ]}
            />
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table print-wide">
              <thead>
                <tr>
                  <th>{t('acc.mushak.serial')}</th>
                  <th>{t('acc.mushak.description')}</th>
                  <th>{t('acc.mushak.unit')}</th>
                  <th>{t('acc.mushak.quantity')}</th>
                  <th>{t('acc.mushak.unitPrice')}</th>
                  <th>{t('acc.mushak.price')}</th>
                  <th>{t('acc.mushak.sdRate')}</th>
                  <th>{t('acc.mushak.sd')}</th>
                  <th>{t('acc.mushak.vatRate')}</th>
                  <th>{t('acc.mushak.vat')}</th>
                  <th>{t('acc.mushak.total')}</th>
                </tr>
              </thead>
              <tbody>
                {data.lines.map((l, i) => (
                  <tr key={`${l.description}-${i}`}>
                    <td>{i + 1}</td>
                    <td>{l.description}</td>
                    <td>{l.unit === 'Mbps' ? 'Mbps' : t('acc.mushak.service')}</td>
                    <td className="num">{l.qty}</td>
                    <td className="num">{plain(l.unit_price)}</td>
                    <td className="num">{plain(l.net)}</td>
                    <td className="num">{l.sd_rate}%</td>
                    <td className="num">{plain(l.sd)}</td>
                    <td className="num">{l.vat_rate}%</td>
                    <td className="num">{plain(l.vat)}</td>
                    <td className="num">{plain(l.total)}</td>
                  </tr>
                ))}
                <tr style={{ fontWeight: 700 }}>
                  <td colSpan={5} className="num">
                    {t('acc.mushak.grand')}
                  </td>
                  <td className="num">{plain(data.totals.net)}</td>
                  <td />
                  <td className="num">{plain(data.totals.sd)}</td>
                  <td />
                  <td className="num">{plain(data.totals.vat)}</td>
                  <td className="num">{plain(data.totals.total)}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div style={{ marginTop: 8 }}>
            {t('acc.mushak.words')}: <strong>{inWords(data.totals.total, i18n.language)}</strong>
          </div>
          <div style={{ marginTop: 32 }}>
            <MushakInfo
              rows={[
                [t('acc.mushak.signatory'), data.seller.signatory || '………………………………'],
                [t('acc.mushak.post'), data.seller.signatory_title || '………………………………'],
                [t('acc.mushak.signature'), '………………………………'],
                [t('acc.mushak.seal'), ' '],
              ]}
            />
          </div>
          <div style={{ marginTop: 40, fontSize: 11, borderTop: '1px solid #d9d9d9', paddingTop: 4 }}>
            {t('acc.mushak.note')}
            <br />
            {t('acc.mushak.without')}
          </div>
        </div>
      )}
    </PrintModal>
  )
}
