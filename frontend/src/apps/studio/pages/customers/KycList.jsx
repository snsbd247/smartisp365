import { Link } from 'react-router-dom'
import { Input, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import CustomerActions from './CustomerActions'
import { KYC_STATUSES } from './constants'

// Studio → KYC যাচাই: কাগজ দেখা ও যাচাই কাস্টমারের প্রোফাইলে হয়
export default function KycList() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [filters, setFilters, view] = useFilters('kyc', { kyc_status: 'pending' })
  const link = (text, c) => <Link to={`/studio/customers/${c.id}`}>{text}</Link>

  return (
    <>
      <PageHeader title={t('menu.kyc')} />
      <DataTable
        url="/studio/customers"
        queryKey={['studio', 'customers', 'kyc']}
        filters={filters}
        view={view}
        canExport={can('customers.manage')}
        toolbar={
          <>
            <Select
              style={{ width: 180 }}
              aria-label={t('common.status')}
              value={filters.kyc_status}
              onChange={(kyc_status) => setFilters((f) => ({ ...f, kyc_status }))}
              options={KYC_STATUSES.map((value) => ({ value, label: t(`cust.kycStatus.${value}`) }))}
            />
            <Input.Search allowClear placeholder={t('common.search')} style={{ width: 320 }} defaultValue={filters.search} onSearch={(search) => setFilters((f) => ({ ...f, search }))} />
          </>
        }
        columns={[
          { title: t('cust.code'), dataIndex: 'code', render: link },
          { title: t('common.name'), dataIndex: 'name', render: link },
          { title: t('login.mobile'), dataIndex: 'mobile' },
          { title: t('cust.area'), dataIndex: 'location' },
          { title: t('cust.kyc'), dataIndex: 'kyc_status', render: (s) => <StatusTag status={s} label={t(`cust.kycStatus.${s}`)} /> },
          { title: t('cust.addedAt'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
          actionsColumn(t, (c) => <CustomerActions customer={c} />),
        ]}
      />
    </>
  )
}
