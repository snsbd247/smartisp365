import { useState } from 'react'
import { Button, Card, DatePicker, Empty, Flex, Form, Input, Result, Select, Skeleton, Space, Typography } from 'antd'
import { BookOutlined, CalendarOutlined, FieldTimeOutlined } from '@ant-design/icons'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import { currentPosition } from '@/components/field/constants'
import FormDrawer from '@/components/FormDrawer'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { money } from '@/utils/money'
import DayCounts from './DayCounts'
import DayTag from './DayTag'
import HrStatement from './HrStatement'
import PayslipModal from './PayslipModal'
import { DAY_FILL, minutesText, monthText } from './constants'

const row = { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, padding: '10px 0', borderTop: '1px solid rgba(128,128,128,0.2)' }

function LeaveForm({ base, balance, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('hr.askLeave')}
      submitText={t('hr.sendRequest')}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`${base}/leaves`, values)
        queryClient.invalidateQueries({ queryKey: ['my-hr'] })
        return res
      }}
    >
      <Form.Item name="leave_type_id" label={t('hr.leaveType')} rules={[{ required: true, message: t('login.required') }]}>
        <Select options={balance.map((b) => ({ value: b.id, label: b.left == null ? b.name : `${b.name} (${t('hr.leftDays', { n: b.left })})` }))} />
      </Form.Item>
      <DateField name="from_date" label={t('hr.from')} rules={[{ required: true, message: t('login.required') }]} />
      <DateField name="to_date" label={t('hr.to')} rules={[{ required: true, message: t('login.required') }]} />
      <Form.Item name="reason" label={t('field.reason')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </FormDrawer>
  )
}

// নিজের হাজিরা, ছুটি, বেতন ও স্টেটমেন্ট। base = '/studio/me/hr' বা '/staff/me/hr'
// quiet = কর্মচারী তালিকায় না থাকলে কিছুই দেখায় না (Studio প্রোফাইল)
export default function MyHr({ base, quiet }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const [month, setMonth] = useState(dayjs().format('YYYY-MM'))
  const [open, setOpen] = useState(null) // leave / statement / payslip
  const [busy, setBusy] = useState(false)
  const { data, error } = useQuery({ queryKey: ['my-hr', base, month], queryFn: async () => (await api.get(base, { params: { month } })).data.data, placeholderData: keepPreviousData })

  if (error) return quiet ? null : <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return quiet ? null : <Skeleton active />
  if (!data.employee) return quiet ? null : <Empty description={t('hr.notInList')} />

  async function punch() {
    setBusy(true)
    const position = await currentPosition()
    await run(() => api.post(`${base}/punch`, position ? { lat: position.lat, lng: position.lng } : {}))
    setBusy(false)
  }

  const today = data.today
  const first = dayjs(`${data.month}-01`).day()
  return (
    <Flex vertical gap={16}>
      <Card title={t('hr.myAttendance')} extra={<DatePicker picker="month" format="MM-YYYY" allowClear={false} inputReadOnly value={dayjs(`${month}-01`)} disabledDate={(d) => d.isAfter(dayjs(), 'month')} onChange={(d) => setMonth(d.format('YYYY-MM'))} />}>
        <Flex wrap justify="space-between" align="center" gap={12} style={{ marginBottom: 16 }}>
          <div>
            <div>{t('hr.today')}: <DayTag status={today?.status} /></div>
            {today?.in && (
              <Typography.Text strong style={{ fontSize: 16 }}>
                {t('hr.in')} {today.in}{today.out && ` · ${t('hr.out')} ${today.out}`}
              </Typography.Text>
            )}
          </div>
          <Button type="primary" size="large" icon={<FieldTimeOutlined />} loading={busy} onClick={() => (today?.in ? confirm({ title: t('hr.punchOutAsk'), danger: false, request: async () => { const p = await currentPosition(); return api.post(`${base}/punch`, p ? { lat: p.lat, lng: p.lng } : {}) } }) : punch())}>
            {t(today?.in ? 'hr.punchOut' : 'hr.punchIn')}
          </Button>
        </Flex>
        {data.rules.gps && !window.isSecureContext && <Typography.Paragraph type="warning">{t('hr.gpsNeedsHttps')}</Typography.Paragraph>}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 4, maxWidth: 420, marginBottom: 12 }}>
          {Array.from({ length: first }, (_, i) => <span key={`x${i}`} />)}
          {data.days.map((d) => (
            <div
              key={d.date}
              title={[d.status && d.status !== 'none' && t(`hr.day.${d.status}`), d.attendance?.in, d.attendance?.out, minutesText(d.attendance?.minutes, t)].filter(Boolean).join(' · ')}
              style={{ textAlign: 'center', borderRadius: 6, padding: '6px 0', fontSize: 13, background: DAY_FILL[d.status], color: DAY_FILL[d.status] ? '#fff' : '#90A4AE', border: DAY_FILL[d.status] ? '1px solid transparent' : '1px solid rgba(128,128,128,0.25)' }}
            >
              {Number(d.date.slice(8))}
            </div>
          ))}
        </div>
        <DayCounts counts={data.counts} />
      </Card>

      <Card title={t('hr.mySalary')} extra={<Button icon={<BookOutlined />} onClick={() => setOpen({ type: 'statement' })}>{t('hr.statement')}</Button>}>
        <Flex justify="space-between"><span>{t('hr.basic')}</span><strong>{money(data.employee.basic_salary)}</strong></Flex>
        <Flex justify="space-between" style={{ margin: '8px 0 12px' }}>
          <span>{t(data.balance < 0 ? 'hr.iOwe' : 'hr.iGet')}</span>
          <Typography.Text strong type={data.balance < 0 ? 'danger' : 'success'}>{money(Math.abs(data.balance))}</Typography.Text>
        </Flex>
        {data.payslips.map((p) => (
          <div key={p.id} style={row}>
            <div>
              <a onClick={() => setOpen({ type: 'payslip', slip: p })}>{monthText(p.month)}</a>
              <div style={{ fontSize: 12, color: '#607D8B' }}>{p.paid_on ? <DateText value={p.paid_on} withTime={false} /> : t('hr.notPaid')}</div>
            </div>
            <Space><strong>{money(p.net)}</strong><StatusTag status={p.status === 'paid' ? 'paid' : 'unpaid'} /></Space>
          </div>
        ))}
        {!data.payslips.length && <Typography.Text type="secondary">{t('hr.noPayslips')}</Typography.Text>}
      </Card>

      <Card title={t('hr.myLeave')} extra={<Button icon={<CalendarOutlined />} onClick={() => setOpen({ type: 'leave' })}>{t('hr.askLeave')}</Button>}>
        {data.leave_balance.filter((b) => b.left != null).map((b) => (
          <Flex key={b.id} justify="space-between" style={{ marginBottom: 4 }}><span>{b.name}</span><span>{t('hr.leftOf', { left: b.left, total: b.total })}</span></Flex>
        ))}
        {data.leaves.map((l) => (
          <div key={l.id} style={row}>
            <div>
              <strong>{l.type}</strong> · {t('hr.nDays', { n: l.days })}
              <div style={{ fontSize: 12, color: '#607D8B' }}><DateText value={l.from_date} withTime={false} /> — <DateText value={l.to_date} withTime={false} /></div>
              {l.decision_note && <div style={{ fontSize: 12 }}>{l.decision_note}</div>}
            </div>
            <Space>
              <StatusTag status={l.status} label={t(`hr.leaveStatus.${l.status}`)} />
              {l.status === 'pending' && <Button size="small" onClick={() => confirm({ title: t('hr.withdrawAsk'), request: () => api.delete(`${base}/leaves/${l.id}`) })}>{t('approval.withdraw')}</Button>}
            </Space>
          </div>
        ))}
      </Card>

      {open?.type === 'leave' && <LeaveForm base={base} balance={data.leave_balance} onClose={() => setOpen(null)} />}
      {open?.type === 'statement' && <HrStatement url={`${base}/statement`} onClose={() => setOpen(null)} />}
      {open?.type === 'payslip' && <PayslipModal slip={open.slip} onClose={() => setOpen(null)} />}
    </Flex>
  )
}
