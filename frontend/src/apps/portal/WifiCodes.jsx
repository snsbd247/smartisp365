import { useNavigate } from 'react-router-dom'
import { Button, Typography } from 'antd'
import { WifiOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import PagedList from './PagedList'

// অনলাইনে কেনা WiFi কোড: কোড, অবস্থা, মেয়াদ, আবার কেনা
export default function WifiCodes({ customer }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const buy = (router) => navigate(`/hotspot${router ? `?router=${router}` : ''}`, { state: { name: customer.name, mobile: customer.mobile } })

  return (
    <section style={{ marginBottom: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 8 }}>
        <Typography.Text strong style={{ fontSize: 16 }}>
          <WifiOutlined /> {t('hotspot.myCodes')}
        </Typography.Text>
        <Button type="primary" onClick={() => buy()}>
          {t('hotspot.buyNew')}
        </Button>
      </div>
      <PagedList
        url="/customer/vouchers"
        empty={t('hotspot.noCodes')}
        renderItem={(v) => (
          <>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <Typography.Text copyable strong style={{ fontSize: 18, fontFamily: 'monospace', letterSpacing: 1 }}>
                {v.code}
              </Typography.Text>
              <StatusTag status={v.status} label={t(`hotspot.status.${v.status}`)} />
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'end', gap: 8 }}>
              <Typography.Text type="secondary" style={{ fontSize: 13 }}>
                {v.package} · {v.validity} {t(`pkg.units.${v.validity_unit}`)}
                <br />
                {v.expires_at ? (
                  <>
                    {t('portal.expiry')}: <DateText value={v.expires_at} />
                  </>
                ) : (
                  t('hotspot.startsOnLogin')
                )}
              </Typography.Text>
              {v.status === 'expired' && (
                <Button size="small" onClick={() => buy(v.router_id)}>
                  {t('hotspot.buyAgain')}
                </Button>
              )}
            </div>
          </>
        )}
      />
    </section>
  )
}
