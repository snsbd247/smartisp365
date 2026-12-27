import { useState } from 'react'
import { Button, Input, Select, Space } from 'antd'
import { IdcardOutlined, PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { Sub } from '../accounts/shared'
import EmployeeDrawer from './EmployeeDrawer'
import EmployeeForm from './EmployeeForm'
import { EmployeeAvatar } from './EmployeePhoto'
import IdCards from './IdCards'
import SetupDrawer from './SetupDrawer'
import { useHrmOptions } from './useHrmOptions'
import { term } from '@/utils/bangla'

// HRM → কর্মচারী
export default function Employees() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useHrmOptions()
  const [filters, setFilters, view] = useFilters('employees', { status: 'active' })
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
        view={view}
        bulk={[{ key: 'cards', label: t('hr.idCard'), icon: <IdcardOutlined />, open: (cards) => setOpen({ cards }) }]}
        toolbar={
          <>
            <Input.Search allowClear style={{ width: 240 }} placeholder={t('hr.search')} defaultValue={filters.search} onSearch={set('search')} />
            <Select allowClear style={{ width: 150 }} placeholder={t('common.status')} value={filters.status} onChange={set('status')} options={['active', 'left'].map((v) => ({ value: v, label: t(`hr.status.${v}`) }))} />
            <Select allowClear style={{ width: 170 }} placeholder={t('hr.department')} value={filters.department_id} onChange={set('department_id')} options={options?.departments.map((d) => ({ value: d.id, label: d.name }))} />
            {options?.branches.length > 1 && <Select allowClear style={{ width: 170 }} placeholder={t('profile.branch')} value={filters.branch_id} onChange={set('branch_id')} options={options.branches.map((d) => ({ value: d.id, label: d.name }))} />}
          </>
        }
        columns={[
          { title: t('common.name'), key: 'name', render: (_, e) => <Space><EmployeeAvatar employee={e} /><div><a onClick={() => setOpen({ id: e.id })}>{e.name}</a><Sub>{e.code}</Sub></div></Space> },
          { title: t('login.mobile'), dataIndex: 'mobile', render: (v) => v || '—' },
          { title: t('hr.designation'), key: 'd', render: (_, e) => <>{e.designation || '—'}<Sub>{e.department}</Sub></> },
          { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || '—' },
          { title: t('hr.joinDate'), dataIndex: 'join_date', render: (v) => <DateText value={v} withTime={false} /> },
          ...(can('payroll.view') ? [{ title: t('hr.basic'), dataIndex: 'basic_salary', align: 'right', render: money }] : []),
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} label={t(`hr.status.${v}`)} /> },
          actionsColumn(t, (e) => (
            <RowActions
              onView={() => setOpen({ id: e.id })}
              onEdit={can('hrm.manage') && (() => setOpen({ id: e.id, start: 'edit' }))}
              onPrint={() => setOpen({ print: e.id })}
              remove={can('hrm.manage') && { title: t('hr.deleteAsk', { name: e.name }), url: `/studio/hrm/employees/${e.id}` }}
              more={[
                { key: 'card', label: t('hr.idCard'), onClick: () => setOpen({ cards: [e] }) },
                can('payroll.view') && { key: 'statement', label: t('hr.statement'), onClick: () => setOpen({ id: e.id, start: 'statement' }) },
              ]}
            />
          )),
        ]}
      />
      {open?.print && (
        <PrintDoc
          title={t('hr.employee')}
          url={`/studio/hrm/employees/${open.print}`}
          onClose={() => setOpen(null)}
          signs={[t('hr.employeeSign'), t('cust.companySign')]}
          build={(e) => ({
            rows: [
              [t('common.name'), e.name, true],
              [t('hr.code'), e.code],
              [t('hr.designation'), e.designation],
              [t('hr.department'), e.department],
              [t('profile.branch'), e.branch],
              [t('login.mobile'), e.mobile],
              [term('NID'), e.nid_number],
              [t('hr.address'), e.address],
              [t('hr.emergency'), e.emergency_contact],
              [t('hr.joinDate'), <DateText key="j" value={e.join_date} withTime={false} />],
              e.left_date && [t('hr.leftDate'), <DateText key="l" value={e.left_date} withTime={false} />],
              can('payroll.view') && [t('hr.basic'), money(e.basic_salary)],
              [t('common.status'), t(`hr.status.${e.status}`)],
            ],
            note: e.note,
          })}
        />
      )}
      {open?.cards && <IdCards employees={open.cards} onClose={() => setOpen(null)} />}
      {open?.id && <EmployeeDrawer {...open} onClose={() => setOpen(null)} />}
      {open === 'add' && <EmployeeForm onClose={() => setOpen(null)} />}
      {open === 'setup' && <SetupDrawer options={options} onClose={() => setOpen(null)} />}
    </>
  )
}
