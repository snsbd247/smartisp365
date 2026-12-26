import { useState } from 'react'
import { Button, Card, Col, DatePicker, Form, Input, InputNumber, Radio, Row, Space, Tabs, Tag } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import { monthText } from '@/components/hr/constants'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { actionsColumn } from '@/utils/actionsColumn'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import { AccDrawer, AmountField, NoteField, Sub } from '../accounts/shared'
import { noFuture, today } from '../accounts/utils'
import EmployeeSelect from './EmployeeSelect'
import PayrollRun from './PayrollRun'

const BASE = '/studio/hrm'

function RunsTab() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { run } = useAction()
  const [month, setMonth] = useState(() => dayjs().subtract(dayjs().date() > 20 ? 0 : 1, 'month'))
  const [open, setOpen] = useState(null)
  const [printing, setPrinting] = useState(null)
  return (
    <>
      <DataTable
        title={t('hr.monthlySalary')}
        url={`${BASE}/payroll`}
        queryKey={['hrm', 'payroll-runs']}
        toolbar={can('payroll.manage') && !user.branch_id && (
          <>
            <DatePicker picker="month" format="MM-YYYY" allowClear={false} value={month} disabledDate={(d) => d.isAfter(dayjs(), 'month')} onChange={setMonth} />
            <Button type="primary" onClick={async () => { const res = await run(() => api.post(`${BASE}/payroll`, { month: month.format('YYYY-MM') })); if (res) setOpen(res.data.data.id) }}>{t('hr.makeSalary')}</Button>
          </>
        )}
        columns={[
          { title: t('hr.month'), dataIndex: 'month', render: (v, r) => <a onClick={() => setOpen(r.id)}>{monthText(v)}</a> },
          { title: t('hr.employees'), dataIndex: 'employees', align: 'center' },
          { title: t('hr.net'), dataIndex: 'net', align: 'right', render: money },
          { title: t('hr.dueSalary'), dataIndex: 'due', align: 'right', render: (v, r) => (r.status === 'approved' ? money(v) : '—') },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} label={t(`hr.runStatus.${v}`)} /> },
          { title: t('hr.approvedBy'), key: 'a', render: (_, r) => (r.approved_by ? <>{r.approved_by}<Sub><DateText value={r.approved_at} /></Sub></> : '—') },
          actionsColumn(t, (r) => <RowActions onView={() => setOpen(r.id)} onPrint={() => setPrinting(r)} />),
        ]}
      />
      {printing && (
        <PrintDoc
          title={t('hr.salaryOf', { month: monthText(printing.month) })}
          url={`${BASE}/payroll/${printing.id}`}
          width={900}
          signs={[t('acc.preparedBy'), t('cust.companySign')]}
          onClose={() => setPrinting(null)}
          build={(r) => ({
            rows: [[t('common.status'), t(`hr.runStatus.${r.status}`)]],
            columns: [
              { title: '#', render: (_, i) => i + 1 },
              { title: t('hr.employee'), render: (p) => <>{p.employee}<div style={{ fontSize: 12 }}>{[p.code, p.designation].filter(Boolean).join(' · ')}</div></> },
              { title: t('hr.gross'), num: true, render: (p) => money(p.gross) },
              { title: t('hr.deduction'), num: true, render: (p) => money(p.deductions) },
              { title: t('hr.advance'), num: true, render: (p) => money(p.advance_recovery) },
              { title: t('hr.net'), num: true, render: (p) => <strong>{money(p.net)}</strong> },
              { title: t('hr.employeeSign'), render: () => <div style={{ minWidth: 100 }} /> },
            ],
            lines: r.payslips,
            totals: [[t('hr.net'), money(r.totals.net), true]],
          })}
        />
      )}
      {open && <PayrollRun id={open} onClose={() => setOpen(null)} />}
    </>
  )
}

function AdvancesTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [open, setOpen] = useState(null) // add / advance
  const manage = can('payroll.manage')
  const monthly = <Form.Item name="monthly" label={t('hr.monthlyCut')} extra={t('hr.monthlyCutHelp')}><InputNumber min={0} prefix="৳" style={{ width: '100%' }} /></Form.Item>
  return (
    <>
      <DataTable
        title={t('hr.advances')}
        url={`${BASE}/advances`}
        queryKey={['hrm', 'advances']}
        toolbar={manage && <Button type="primary" icon={<PlusOutlined />} onClick={() => setOpen('add')}>{t('hr.giveAdvance')}</Button>}
        columns={[
          { title: t('bill.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('hr.employee'), key: 'e', render: (_, a) => <>{a.employee}<Sub>{a.note}</Sub></> },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: money },
          { title: t('hr.monthlyCut'), dataIndex: 'monthly', align: 'right', render: money },
          { title: t('hr.advanceLeft'), dataIndex: 'left', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('acc.whichAccount'), dataIndex: 'account' },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} label={t(`hr.advanceStatus.${v}`)} /> },
          ...(manage ? [{
            title: '', key: 'a', align: 'right',
            render: (_, a) => a.status === 'open' && (
              <Space>
                <Button size="small" onClick={() => setOpen(a)}>{t('hr.changeCut')}</Button>
                {a.recovered === 0 && <Button size="small" danger onClick={() => confirm({ title: t('hr.cancelAdvanceAsk', { name: a.employee, amount: money(a.amount) }), request: () => api.post(`${BASE}/advances/${a.id}/cancel`) })}>{t('common.cancel')}</Button>}
              </Space>
            ),
          }] : []),
        ]}
      />
      {open === 'add' && (
        <AccDrawer title={t('hr.giveAdvance')} initialValues={{ date: today() }} onClose={() => setOpen(null)} onSubmit={(v) => api.post(`${BASE}/advances`, withNulls(v))}>
          <EmployeeSelect />
          <AmountField min={1} />
          {monthly}
          <MoneyAccountField required label={t('hr.payFrom')} />
          <DateField name="date" label={t('bill.date')} allowClear={false} disabledDate={noFuture} />
          <NoteField max={255} />
        </AccDrawer>
      )}
      {open?.id && <AccDrawer title={`${open.employee} · ${money(open.amount)}`} initialValues={{ monthly: open.monthly }} onClose={() => setOpen(null)} onSubmit={(v) => api.put(`${BASE}/advances/${open.id}`, { monthly: v.monthly ?? 0 })}>{monthly}</AccDrawer>}
    </>
  )
}

function AdjustmentsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [month, setMonth] = useState(dayjs().format('YYYY-MM'))
  const [adding, setAdding] = useState(false)
  const { data, isFetching } = useQuery({ queryKey: ['hrm', 'adjustments', month], queryFn: async () => (await api.get(`${BASE}/adjustments`, { params: { month } })).data.data })
  const required = [{ required: true, message: t('login.required') }]
  return (
    <Card>
      <Space wrap style={{ marginBottom: 16 }}>
        <DatePicker picker="month" format="MM-YYYY" allowClear={false} value={dayjs(`${month}-01`)} onChange={(d) => setMonth(d.format('YYYY-MM'))} />
        {can('payroll.manage') && <Button type="primary" icon={<PlusOutlined />} onClick={() => setAdding(true)}>{t('hr.addAdjustment')}</Button>}
      </Space>
      <ListTable title={t('hr.bonusCut')} name="adjustments" rowKey="id" size="middle" loading={isFetching} dataSource={data} pagination={false} scroll={{ x: 'max-content' }} columns={[
        { title: t('hr.employee'), dataIndex: 'employee' },
        { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag color={v === 'bonus' ? 'green' : 'red'}>{t(`hr.adjust.${v}`)}</Tag> },
        { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: money },
        { title: t('field.reason'), dataIndex: 'note' },
        ...(can('payroll.manage') ? [{ title: '', key: 'a', align: 'right', render: (_, a) => <Button size="small" type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirm({ title: t('hr.deleteAsk', { name: `${a.employee}, ${money(a.amount)}` }), okText: t('common.delete'), request: () => api.delete(`${BASE}/adjustments/${a.id}`) })} /> }] : []),
      ]} />
      {adding && (
        <AccDrawer title={`${t('hr.addAdjustment')} · ${monthText(month)}`} initialValues={{ type: 'bonus' }} onClose={() => setAdding(false)} onSubmit={(v) => api.post(`${BASE}/adjustments`, { ...v, month })}>
          <Form.Item name="type"><Radio.Group optionType="button" buttonStyle="solid" options={['bonus', 'cut'].map((v) => ({ value: v, label: t(`hr.adjust.${v}`) }))} /></Form.Item>
          <EmployeeSelect />
          <Row><Col span={24}><AmountField min={1} /></Col></Row>
          <Form.Item name="note" label={t('field.reason')} rules={required}><Input maxLength={255} /></Form.Item>
        </AccDrawer>
      )}
    </Card>
  )
}

// HRM → বেতন: মাসের তালিকা, অগ্রিম, বোনাস ও জরিমানা
export default function Payroll() {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t('menu.payroll')} />
      <Tabs items={[
        { key: 'runs', label: t('hr.monthlySalary'), children: <RunsTab /> },
        { key: 'advances', label: t('hr.advances'), children: <AdvancesTab /> },
        { key: 'adjustments', label: t('hr.bonusCut'), children: <AdjustmentsTab /> },
      ]} />
    </>
  )
}
