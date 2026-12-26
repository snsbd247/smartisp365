import { useState } from 'react'
import { Button, Input, Select, Space } from 'antd'
import { PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import { Sub } from '../accounts/shared'
import EmployeeDrawer from './EmployeeDrawer'
import EmployeeForm from './EmployeeForm'
import SetupDrawer from './SetupDrawer'
import { useHrmOptions } from './useHrmOptions'

// HRM → কর্মচারী
export default function Employees() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useHrmOptions()
  const [filters, setFilters] = useState({ status: 'active' })
  const [open, setOpen] = useState(null) // { id } / add / setup
  const set = (key) => (value) => setFilters((f) => ({ ...f, [key]: value }))
  return (
    <>
      <PageHeader
        title={t('menu.employees')}
        extra={
          <Space wrap>
            {can('hrm.manage') && can('settings.manage') && <Button icon={<SettingOutlined />} disabled={!options} onClick={() => setOpen('setup')}>{t('hr.setup')}</Button>}
            {can('hrm.manage') && <Button type="primary" icon={<PlusOutlined />} disabled={!options} onClick={() => setOpen('add')}>{t('hr.addEmployee')}</Button>}
          </Space>
        }
      />
      <DataTable
        url="/studio/hrm/employees"
        queryKey={['hrm', 'employees']}
        filters={filters}
        toolbar={
          <>
            <Input.Search allowClear style={{ width: 240 }} placeholder={t('hr.search')} onSearch={set('search')} />
            <Select allowClear style={{ width: 150 }} placeholder={t('common.status')} value={filters.status} onChange={set('status')} options={['active', 'left'].map((v) => ({ value: v, label: t(`hr.status.${v}`) }))} />
            <Select allowClear style={{ width: 170 }} placeholder={t('hr.department')} onChange={set('department_id')} options={options?.departments.map((d) => ({ value: d.id, label: d.name }))} />
            {options?.branches.length > 1 && <Select allowClear style={{ width: 170 }} placeholder={t('profile.branch')} onChange={set('branch_id')} options={options.branches.map((d) => ({ value: d.id, label: d.name }))} />}
          </>
        }
        columns={[
          { title: t('common.name'), key: 'name', render: (_, e) => <><a onClick={() => setOpen({ id: e.id })}>{e.name}</a><Sub>{e.code}</Sub></> },
          { title: t('login.mobile'), dataIndex: 'mobile', render: (v) => v || '—' },
          { title: t('hr.designation'), key: 'd', render: (_, e) => <>{e.designation || '—'}<Sub>{e.department}</Sub></> },
          { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || '—' },
          { title: t('hr.joinDate'), dataIndex: 'join_date', render: (v) => <DateText value={v} withTime={false} /> },
          ...(can('payroll.view') ? [{ title: t('hr.basic'), dataIndex: 'basic_salary', align: 'right', render: money }] : []),
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} label={t(`hr.status.${v}`)} /> },
        ]}
      />
      {open?.id && <EmployeeDrawer id={open.id} onClose={() => setOpen(null)} />}
      {open === 'add' && <EmployeeForm onClose={() => setOpen(null)} />}
      {open === 'setup' && <SetupDrawer options={options} onClose={() => setOpen(null)} />}
    </>
  )
}
