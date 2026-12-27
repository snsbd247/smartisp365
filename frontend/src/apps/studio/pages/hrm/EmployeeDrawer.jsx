import { useState } from 'react'
import { Button, Descriptions, Divider, Drawer, Result, Skeleton, Space, Table, Tag } from 'antd'
import { BookOutlined, DeleteOutlined, EditOutlined, IdcardOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import HrStatement from '@/components/hr/HrStatement'
import PayslipModal from '@/components/hr/PayslipModal'
import { monthText } from '@/components/hr/constants'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { money } from '@/utils/money'
import EmployeeForm from './EmployeeForm'
import EmployeePhoto from './EmployeePhoto'
import IdCards from './IdCards'
import { term } from '@/utils/bangla'

export default function EmployeeDrawer({ id, start = null, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [open, setOpen] = useState(start && { type: start }) // edit / statement / payslip; start = তালিকা থেকে সরাসরি
  const { data: e, error } = useQuery({ queryKey: ['hrm', 'employee', id], queryFn: async () => (await api.get(`/studio/hrm/employees/${id}`)).data.data })
  const salary = can('payroll.view')
  const rows = e && [
    [t('hr.code'), e.code], [t('login.mobile'), e.mobile], [t('hr.department'), e.department], [t('hr.designation'), e.designation], [t('profile.branch'), e.branch],
    [t('hr.joinDate'), <DateText key="j" value={e.join_date} withTime={false} />], e.left_date && [t('hr.leftDate'), <DateText key="l" value={e.left_date} withTime={false} />],
    [t('hr.login'), e.user], [t('hr.deviceId'), e.device_user_id], [term('NID'), e.nid_number], [t('hr.address'), e.address], [t('hr.emergency'), e.emergency_contact], [t('inv.note'), e.note],
    salary && [t('hr.basic'), money(e.basic_salary)], salary && [t('hr.bankAccount'), e.bank_account],
    salary && e.collection_percent > 0 && [t('hr.collectionPercent'), `${e.collection_percent}%`], salary && e.connection_bonus > 0 && [t('hr.connectionBonus'), money(e.connection_bonus)],
    ...(salary ? (e.salary_items ?? []).map((i) => [i.name, <Tag key="i" color={i.type === 'earning' ? 'green' : 'red'}>{i.type === 'earning' ? '+' : '−'} {i.calc === 'percent' ? `${i.amount}%` : money(i.amount)}</Tag>]) : []),
  ].filter(Boolean)
  return (
    <Drawer
      open
      size={640}
      title={e ? <Space>{e.name}<StatusTag status={e.status} label={t(`hr.status.${e.status}`)} /></Space> : t('hr.employee')}
      onClose={onClose}
      extra={e && (
        <Space>
          <Button icon={<IdcardOutlined />} onClick={() => setOpen({ type: 'card' })}>{t('hr.idCard')}</Button>
          {salary && <Button icon={<BookOutlined />} onClick={() => setOpen({ type: 'statement' })}>{t('hr.statement')}</Button>}
          {can('hrm.manage') && <Button type="primary" icon={<EditOutlined />} onClick={() => setOpen({ type: 'edit' })}>{t('common.edit')}</Button>}
          {can('hrm.manage') && <Button danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirm({ title: t('hr.deleteAsk', { name: e.name }), content: t('trash.note'), okText: t('common.delete'), request: () => api.delete(`/studio/hrm/employees/${id}`), onDone: onClose })} />}
        </Space>
      )}
    >
      {error ? <Result status="warning" title={apiErrorMessage(error)} /> : !e ? <Skeleton active /> : (
        <>
          <EmployeePhoto employee={e} manage={can('hrm.manage')} />
          <Descriptions size="small" column={{ xs: 1, sm: 2 }} items={rows.map(([label, children], i) => ({ key: i, label, children: children || '—' }))} />
          <Divider titlePlacement="start">{t('hr.leaveLeft')}</Divider>
          <Space wrap>{e.leave_balance.map((b) => <Tag key={b.id}>{b.name}: {b.left == null ? t('hr.nDays', { n: b.used }) : t('hr.leftOf', { left: b.left, total: b.total })}</Tag>)}</Space>
          {salary && e.advances.length > 0 && (
            <>
              <Divider titlePlacement="start">{t('hr.advances')}</Divider>
              <Table size="small" rowKey="id" pagination={false} dataSource={e.advances} columns={[
                { title: t('bill.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
                { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: money },
                { title: t('hr.advanceLeft'), dataIndex: 'left', align: 'right', render: money },
                { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} label={t(`hr.advanceStatus.${v}`)} /> },
              ]} />
            </>
          )}
          {salary && e.payslips.length > 0 && (
            <>
              <Divider titlePlacement="start">{t('hr.payslips')}</Divider>
              <Table size="small" rowKey="id" pagination={false} dataSource={e.payslips} columns={[
                { title: t('hr.month'), dataIndex: 'month', render: (v, p) => <a onClick={() => setOpen({ type: 'payslip', slip: p })}>{monthText(v)}</a> },
                { title: t('hr.net'), dataIndex: 'net', align: 'right', render: money },
                { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v === 'paid' ? 'paid' : 'unpaid'} /> },
              ]} />
            </>
          )}
        </>
      )}
      {e && open?.type === 'edit' && <EmployeeForm employee={e} onClose={() => setOpen(null)} />}
      {e && open?.type === 'card' && <IdCards employees={[e]} onClose={() => setOpen(null)} />}
      {open?.type === 'statement' && <HrStatement url={`/studio/hrm/employees/${id}/statement`} onClose={() => setOpen(null)} />}
      {open?.type === 'payslip' && <PayslipModal slip={open.slip} onClose={() => setOpen(null)} />}
    </Drawer>
  )
}
