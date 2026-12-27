import { Link, useNavigate } from 'react-router-dom'
import { Button, Input, Select } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import OnlineTag from '@/components/OnlineTag'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { CUSTOMER_STATUSES } from '@/apps/studio/pages/customers/constants'
import RowActions from '@/components/RowActions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'

// রিসেলার → আমার কাস্টমার; recharge = true হলে বকেয়া বা মেয়াদ শেষের তালিকা
export default function Customers({ recharge }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [filters, setFilters, view] = useFilters(recharge ? 'recharge' : 'customers', recharge ? { due: 1 } : {})
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  return (
    <>
      <PageHeader
        title={t(recharge ? 'reseller.recharge' : 'reseller.customers')}
        extra={
          <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/reseller/customers/new')}>
            {t('menu.customerNew')}
          </Button>
        }
      />
      <DataTable
        url="/reseller/customers"
        queryKey={['reseller', 'customers']}
        filters={filters}
        view={view}
        sort={recharge ? '-balance' : undefined}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('common.search')} style={{ width: 300 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            {recharge ? (
              <Select
                aria-label={t('common.status')}
                style={{ width: 200 }}
                defaultValue="due"
                onChange={(v) => set(v === 'due' ? { due: 1, expiring_days: undefined, status: undefined } : v === 'all' ? { due: undefined, expiring_days: undefined } : { due: undefined, expiring_days: v })}
                options={[
                  { value: 'due', label: t('reseller.withDue') },
                  ...[3, 7].map((n) => ({ value: n, label: `${t('cust.expiringSoon')}: ${t('cust.withinDays', { n })}` })),
                  { value: 'all', label: t('reseller.all') },
                ]}
              />
            ) : (
              <Select allowClear style={{ width: 160 }} placeholder={t('common.status')} value={filters.status} onChange={(status) => set({ status })} options={CUSTOMER_STATUSES.filter((value) => value !== 'hotspot').map((value) => ({ value, label: t(`status.${value}`) }))} />
            )}
          </>
        }
        columns={[
          {
            title: t('common.name'),
            dataIndex: 'name',
            render: (name, c) => (
              <>
                <Link to={`/reseller/customers/${c.id}`}>
                  <strong>{name}</strong>
                </Link>
                <div>
                  {c.code} · {c.mobile}
                </div>
              </>
            ),
          },
          { title: t('cust.package'), key: 'package', render: (_, c) => c.services.map((s) => <div key={s.id}><OnlineTag online={s.is_online} dot /> {[s.package, s.username].filter(Boolean).join(' · ')}</div>) },
          { title: t('cust.expiry'), key: 'expiry', render: (_, c) => c.services.map((s) => <div key={s.id}><DateText value={s.expiry_at} withTime={false} /></div>) },
          { title: t('bill.due'), dataIndex: 'balance', align: 'right', render: (v) => <Balance value={v} /> },
          { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} /> },
          actionsColumn(t, (c) => (
            <RowActions onView={() => navigate(`/reseller/customers/${c.id}`)}>
              {recharge && (
                <Button size="small" type="primary" onClick={() => navigate(`/reseller/customers/${c.id}`)}>
                  {t('reseller.doRecharge')}
                </Button>
              )}
            </RowActions>
          )),
        ].filter(Boolean)}
      />
    </>
  )
}
