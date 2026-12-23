import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Button, Card, Result, Skeleton, Space, Statistic, Typography } from 'antd'
import { ArrowLeftOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PayForm from '@/components/payment/PayForm'
import { usePayOptions } from '@/components/payment/payApi'
import PayResult from '@/components/payment/PayResult'
import { money } from '@/utils/money'

// /account/pay — অনলাইনে বিল: টাকা (বকেয়া, না থাকলে মাসিক বিল) → bKash / Nagad / কার্ড → গেটওয়ের পেজ
export default function PortalPay() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const home = useQuery({
    queryKey: ['customer', 'home'],
    queryFn: async () => (await api.get('/customer/home')).data.data,
  })
  const options = usePayOptions()

  const error = home.error || options.error
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!home.data || !options.data) return <Skeleton active />

  const { balance, services } = home.data
  const monthly = services.reduce((sum, s) => sum + Number(s.monthly_fee || 0), 0)

  return (
    <>
      <Button type="link" icon={<ArrowLeftOutlined />} onClick={() => navigate('/account')} style={{ padding: 0 }}>
        {t('portal.home')}
      </Button>
      <Typography.Title level={4} style={{ marginTop: 8 }}>
        {t('pay.title')}
      </Typography.Title>
      <Card style={{ marginBottom: 12 }}>
        <Statistic
          title={t(balance < 0 ? 'bill.advance' : 'portal.due')}
          value={money(Math.abs(balance))}
          styles={{ content: { color: balance > 0 ? '#C62828' : balance < 0 ? '#2E7D32' : undefined } }}
        />
        {balance <= 0 && (
          <Typography.Paragraph type="secondary" style={{ margin: '8px 0 0', fontSize: 13 }}>
            {t('pay.advanceHelp')}
          </Typography.Paragraph>
        )}
      </Card>
      <Card>
        <PayForm options={options.data} defaultAmount={balance > 0 ? balance : monthly} start={(values) => api.post('/customer/pay', values)} />
      </Card>
    </>
  )
}

// /account/pay/result?ref= — গেটওয়ে থেকে ফেরার পর (লগিন না থাকলেও দেখা যায়)
export function PortalPayResult() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  return (
    <div style={{ minHeight: '100vh', background: '#f5f7fa', padding: '16px 12px' }}>
      <Card style={{ maxWidth: 520, margin: '16px auto' }} styles={{ body: { padding: '8px 12px' } }}>
        <PayResult
          refId={params.get('ref')}
          retryTo="/account/pay"
          actions={(main) => (
            <Space wrap style={{ justifyContent: 'center' }}>
              <Link to="/account">
                <Button type={main ? 'primary' : 'default'}>{t('pay.goAccount')}</Button>
              </Link>
              <Link to="/account/bills?tab=payments">
                <Button>{t('bill.payments')}</Button>
              </Link>
            </Space>
          )}
        />
      </Card>
    </div>
  )
}
