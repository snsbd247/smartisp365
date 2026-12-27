import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Input, Select } from 'antd'
import { MessageOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import BulkSmsDrawer from '../sms/BulkSmsDrawer'
import CollectButton from './CollectButton'
import CustomerCell from './CustomerCell'
import StatementModal from './StatementModal'
import { term } from '@/utils/bangla'

// Studio → বকেয়া তালিকা: বেশি বকেয়া আগে
export default function Dues() {
  const { t } = useTranslation()
  const { data: options } = useCustomerOptions()
  const [filters, setFilters, view] = useFilters('dues', { due: 1 })
  const [printing, setPrinting] = useState(null)
  const [texting, setTexting] = useState(null) // SMS এর জন্য বাছা কাস্টমার
  const { can } = useAuth()
  const navigate = useNavigate()
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  return (
    <>
      <PageHeader title={t('menu.dues')} />
      <DataTable
        url="/studio/customers"
        queryKey={['studio', 'customers', 'dues']}
        filters={filters}
        view={view}
        canExport={can('customers.manage')}
        bulk={[can('sms.send') && { key: 'sms', label: term('SMS'), icon: <MessageOutlined />, open: (rows, done) => setTexting({ rows, done }) }]}
        sort="-balance"
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('common.search')} style={{ width: 320 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              style={{ width: 180 }}
              placeholder={t('locations.zone')}
              value={filters.zone_id}
              onChange={(zone_id) => set({ zone_id })}
              options={options?.zones.map((z) => ({ value: z.id, label: z.name }))}
            />
            <Select
              allowClear
              style={{ width: 160 }}
              placeholder={t('common.status')}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={['active', 'suspended', 'left'].map((value) => ({ value, label: t(`status.${value}`) }))}
            />
          </>
        }
        columns={[
          { title: t('menu.customers'), key: 'customer', render: (_, c) => <CustomerCell customer={c} /> },
          { title: t('cust.area'), dataIndex: 'location' },
          { title: t('cust.package'), key: 'package', render: (_, c) => c.services.map((s) => <div key={s.id}>{s.package}</div>) },
          { title: t('cust.expiry'), key: 'expiry', render: (_, c) => c.services.map((s) => <div key={s.id}><DateText value={s.expiry_at} withTime={false} /></div>) },
          { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} /> },
          { title: t('bill.due'), dataIndex: 'balance', align: 'right', render: (v) => <Balance value={v} strong /> },
          actionsColumn(t, (c) => (
            <RowActions onView={() => navigate(`/studio/customers/${c.id}`)} onPrint={() => setPrinting(c)}>
              <CollectButton customer={c} size="small" />
            </RowActions>
          )),
        ]}
      />
      {texting && <BulkSmsDrawer customers={texting.rows} text={t('sms.dueText')} onDone={texting.done} onClose={() => setTexting(null)} />}
      {printing && <StatementModal customer={printing} onClose={() => setPrinting(null)} />}
    </>
  )
}
