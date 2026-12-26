import { useState } from 'react'
import { Alert, Button, Drawer, Result, Skeleton, Space, Statistic, Table } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import PayslipModal from '@/components/hr/PayslipModal'
import { monthText } from '@/components/hr/constants'
import MoneyAccountField from '@/components/MoneyAccountField'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { AccDrawer, Sub } from '../accounts/shared'
import { noFuture, today } from '../accounts/utils'

const BASE = '/studio/hrm'

// এক মাসের বেতন: খসড়া দেখা → অনুমোদন → টাকা দেওয়া
export default function PayrollRun({ id, onClose }) {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { run, confirm } = useAction()
  const [slip, setSlip] = useState(null)
  const [paying, setPaying] = useState(null) // { ids, total }
  const [selected, setSelected] = useState([])
  const { data: r, error } = useQuery({ queryKey: ['hrm', 'payroll', id], queryFn: async () => (await api.get(`${BASE}/payroll/${id}`)).data.data })
  const head = !user.branch_id
  const approve = can('payroll.approve') && head
  const due = r?.payslips.filter((p) => p.status === 'due' && (!selected.length || selected.includes(p.id))) ?? []
  const total = due.reduce((s, p) => s + p.net, 0)
  const minus = (v) => (v ? `− ${money(v)}` : '')
  return (
    <Drawer
      open
      size={1000}
      title={r ? <Space>{t('hr.salaryOf', { month: monthText(r.month) })}<StatusTag status={r.status} label={t(`hr.runStatus.${r.status}`)} /></Space> : t('menu.payroll')}
      onClose={onClose}
      extra={r && head && (
        <Space wrap>
          {r.status === 'draft' && can('payroll.manage') && <Button onClick={() => run(() => api.post(`${BASE}/payroll`, { month: r.month }))}>{t('hr.recalculate')}</Button>}
          {((r.status === 'draft' && can('payroll.manage')) || (['approved', 'paid'].includes(r.status) && approve)) && (
            <Button danger onClick={() => confirm({ title: t('hr.cancelRunAsk', { month: monthText(r.month) }), content: r.status !== 'draft' && t('hr.cancelRunHelp'), okText: t('hr.cancelRun'), request: () => api.post(`${BASE}/payroll/${id}/cancel`), onDone: onClose })}>{t('hr.cancelRun')}</Button>
          )}
          {r.status === 'draft' && approve && <Button type="primary" onClick={() => confirm({ title: t('hr.approveAsk', { amount: money(r.totals.net) }), content: t('hr.approveHelp'), okText: t('hr.approve'), danger: false, request: () => api.post(`${BASE}/payroll/${id}/approve`) })}>{t('hr.approve')}</Button>}
          {r.status === 'approved' && approve && <Button type="primary" disabled={!due.length} onClick={() => setPaying({ ids: due.map((p) => p.id), total, n: due.length })}>{t(selected.length ? 'hr.paySelected' : 'hr.payAll', { amount: money(total) })}</Button>}
        </Space>
      )}
    >
      {error ? <Result status="warning" title={apiErrorMessage(error)} /> : !r ? <Skeleton active /> : (
        <>
          {r.status === 'draft' && <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('hr.draftHelp')} />}
          <Space wrap size={32} style={{ marginBottom: 16 }}>
            <Statistic title={t('hr.gross')} value={money(r.totals.gross)} />
            <Statistic title={t('hr.cuts')} value={money(r.totals.deductions + r.totals.advance_recovery)} />
            <Statistic title={t('hr.net')} value={money(r.totals.net)} />
          </Space>
          <Table
            rowKey="id"
            size="middle"
            scroll={{ x: 'max-content' }}
            pagination={false}
            dataSource={r.payslips}
            rowSelection={r.status === 'approved' && approve ? { selectedRowKeys: selected, onChange: setSelected, getCheckboxProps: (p) => ({ disabled: p.status !== 'due' }) } : undefined}
            columns={[
              { title: t('hr.employee'), key: 'e', render: (_, p) => <><a onClick={() => setSlip({ slip: p })}>{p.employee}</a><Sub>{[p.code, p.designation].filter(Boolean).join(' · ')}</Sub></> },
              { title: t('hr.daysInJob'), key: 'd', align: 'center', render: (_, p) => `${p.breakdown.days.active}/${p.breakdown.days.total}` },
              { title: t('hr.gross'), dataIndex: 'gross', align: 'right', render: (v, p) => <>{money(v)}{p.commission > 0 && <Sub>{t('hr.commissionN', { amount: money(p.commission) })}</Sub>}</> },
              { title: t('hr.deduction'), dataIndex: 'deductions', align: 'right', render: minus },
              { title: t('hr.advance'), dataIndex: 'advance_recovery', align: 'right', render: minus },
              { title: t('hr.net'), dataIndex: 'net', align: 'right', render: (v) => <strong>{money(v)}</strong> },
              ...(r.status === 'draft' ? [] : [{
                title: t('common.status'), key: 's',
                render: (_, p) => (
                  <Space>
                    <div><StatusTag status={p.status === 'paid' ? 'paid' : 'unpaid'} /><Sub>{p.paid_on && <><DateText value={p.paid_on} withTime={false} /> {p.account}</>}</Sub></div>
                    {p.cancellable && approve && r.status !== 'cancelled' && <Button size="small" type="text" danger onClick={() => confirm({ title: t('hr.unpayAsk', { name: p.employee, amount: money(p.net) }), request: () => api.post(`${BASE}/payslips/${p.id}/unpay`) })}>{t('hr.unpay')}</Button>}
                  </Space>
                ),
              }]),
              actionsColumn(t, (p) => <RowActions onView={() => setSlip({ slip: p })} onPrint={() => setSlip({ slip: p, autoPrint: true })} />),
            ]}
          />
        </>
      )}
      {slip && <PayslipModal {...slip} onClose={() => setSlip(null)} />}
      {paying && (
        <AccDrawer title={t('hr.payTitle', { n: paying.n, amount: money(paying.total) })} submitText={t('hr.pay')} initialValues={{ date: today() }} onClose={() => { setPaying(null); setSelected([]) }} onSubmit={(v) => api.post(`${BASE}/payroll/${id}/pay`, { ...v, ids: paying.ids })}>
          <MoneyAccountField required label={t('hr.payFrom')} />
          <DateField name="date" label={t('bill.date')} allowClear={false} disabledDate={noFuture} />
        </AccDrawer>
      )}
    </Drawer>
  )
}
