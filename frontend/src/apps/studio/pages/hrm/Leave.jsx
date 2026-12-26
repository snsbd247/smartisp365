import { useState } from 'react'
import { Button, Form, Input, Select } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import ReasonModal from '@/components/ReasonModal'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { AccDrawer, Sub } from '../accounts/shared'
import EmployeeSelect from './EmployeeSelect'
import { employeeOptions, useHrmOptions } from './useHrmOptions'

const BASE = '/studio/hrm'

function TypeField() {
  const { t } = useTranslation()
  const id = Form.useWatch('employee_id')
  const { data } = useQuery({ queryKey: ['hrm', 'leave-balance', id], enabled: !!id, queryFn: async () => (await api.get(`${BASE}/employees/${id}/leave-balance`)).data.data })
  return (
    <Form.Item name="leave_type_id" label={t('hr.leaveType')} rules={[{ required: true, message: t('login.required') }]}>
      <Select disabled={!id} options={(data ?? []).map((b) => ({ value: b.id, label: b.left == null ? b.name : `${b.name} (${t('hr.leftDays', { n: b.left })})` }))} />
    </Form.Item>
  )
}

// HRM → ছুটি: আবেদন অনুমোদন, অফিস থেকে সরাসরি ছুটি দেওয়া
export default function Leave() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run, confirm } = useAction()
  const { data: options } = useHrmOptions()
  const [filters, setFilters, view] = useFilters('leave')
  const [adding, setAdding] = useState(false)
  const [rejecting, setRejecting] = useState(null)
  const [printing, setPrinting] = useState(null)
  const required = [{ required: true, message: t('login.required') }]
  return (
    <>
      <PageHeader title={t('menu.leave')} extra={can('hrm.manage') && <Button type="primary" icon={<PlusOutlined />} onClick={() => setAdding(true)}>{t('hr.giveLeave')}</Button>} />
      <DataTable
        url={`${BASE}/leaves`}
        queryKey={['hrm', 'leaves']}
        filters={filters}
        view={view}
        toolbar={
          <>
            <Select allowClear style={{ width: 170 }} placeholder={t('common.status')} value={filters.status} onChange={(status) => setFilters((f) => ({ ...f, status }))} options={['pending', 'approved', 'rejected', 'cancelled'].map((v) => ({ value: v, label: t(`hr.leaveStatus.${v}`) }))} />
            <Select allowClear style={{ width: 220 }} placeholder={t('hr.employee')} showSearch={{ optionFilterProp: 'label' }} value={filters.employee_id} onChange={(employee_id) => setFilters((f) => ({ ...f, employee_id }))} options={employeeOptions(options?.employees, true)} />
          </>
        }
        columns={[
          { title: t('hr.employee'), key: 'e', render: (_, l) => <>{l.employee}<Sub>{l.code}</Sub></> },
          { title: t('hr.leaveType'), dataIndex: 'type' },
          { title: t('bill.date'), key: 'd', render: (_, l) => <><DateText value={l.from_date} withTime={false} /> — <DateText value={l.to_date} withTime={false} /></> },
          { title: t('hr.dayUnit'), dataIndex: 'days', align: 'center' },
          { title: t('field.reason'), dataIndex: 'reason', render: (v) => v || '—' },
          { title: t('common.status'), key: 's', render: (_, l) => <><StatusTag status={l.status} label={t(`hr.leaveStatus.${l.status}`)} /><Sub>{[l.decided_by, l.decision_note].filter(Boolean).join(': ')}</Sub></> },
          actionsColumn(t, (l) => (
            <RowActions onPrint={() => setPrinting(l)}>
              {can('hrm.manage') && l.status === 'pending' && <Button size="small" type="primary" onClick={() => run(() => api.post(`${BASE}/leaves/${l.id}/approve`))}>{t('hr.approve')}</Button>}
              {can('hrm.manage') && l.status === 'pending' && <Button size="small" danger onClick={() => setRejecting(l)}>{t('hr.refuse')}</Button>}
              {can('hrm.manage') && l.status === 'approved' && <Button size="small" onClick={() => confirm({ title: t('hr.cancelLeaveAsk', { name: l.employee }), request: () => api.post(`${BASE}/leaves/${l.id}/cancel`) })}>{t('common.cancel')}</Button>}
            </RowActions>
          )),
        ]}
      />
      {adding && (
        <AccDrawer title={t('hr.giveLeave')} onClose={() => setAdding(false)} onSubmit={(v) => api.post(`${BASE}/leaves`, v)}>
          <EmployeeSelect />
          <TypeField />
          <DateField name="from_date" label={t('hr.from')} rules={required} />
          <DateField name="to_date" label={t('hr.to')} rules={required} />
          <Form.Item name="reason" label={t('field.reason')}><Input.TextArea rows={2} maxLength={500} /></Form.Item>
        </AccDrawer>
      )}
      {printing && (
        <PrintDoc
          title={t('hr.leaveForm')}
          data={printing}
          onClose={() => setPrinting(null)}
          signs={[t('hr.employeeSign'), t('cust.companySign')]}
          build={(l) => ({
            rows: [
              [t('hr.employee'), `${l.employee} (${l.code})`, true],
              [t('hr.leaveType'), l.type],
              [t('hr.from'), <DateText key="f" value={l.from_date} withTime={false} />],
              [t('hr.to'), <DateText key="t" value={l.to_date} withTime={false} />],
              [t('hr.dayUnit'), l.days],
              [t('field.reason'), l.reason],
              [t('common.status'), t(`hr.leaveStatus.${l.status}`), true],
              [t('hr.approvedBy'), l.decided_by],
              [t('inv.note'), l.decision_note],
            ],
          })}
        />
      )}
      {rejecting && <ReasonModal danger title={t('hr.refuseTitle', { name: rejecting.employee })} okText={t('hr.refuse')} request={(reason) => api.post(`${BASE}/leaves/${rejecting.id}/reject`, { reason })} onClose={() => setRejecting(null)} />}
    </>
  )
}
