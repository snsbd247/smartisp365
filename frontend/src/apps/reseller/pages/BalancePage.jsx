import { useTranslation } from 'react-i18next'
import PageHeader from '@/components/PageHeader'
import ResellerLedger from '@/components/ResellerLedger'

// রিসেলার → ব্যালেন্স ও লেনদেন
export default function BalancePage() {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t('reseller.balanceLedger')} />
      <ResellerLedger url="/reseller/transactions" queryKey={['reseller', 'transactions']} />
    </>
  )
}
