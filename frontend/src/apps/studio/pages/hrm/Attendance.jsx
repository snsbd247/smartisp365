import { useState } from 'react'
import { Alert, App, Button, Card, DatePicker, Form, Input, Result, Select, Space, Tabs, Upload } from 'antd'
import { DeleteOutlined, PlusOutlined, UploadOutlined } from '@ant-design/icons'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import { mapsUrl } from '@/components/field/constants'
import DayCounts from '@/components/hr/DayCounts'
import DayTag from '@/components/hr/DayTag'
import { DAY_FILL, DAY_KEYS, minutesText } from '@/components/hr/constants'
import PageHeader from '@/components/PageHeader'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { AccDrawer, NoteField, Sub } from '../accounts/shared'

const DAY = 'YYYY-MM-DD'
const BASE = '/studio/hrm'

function SetForm({ row, date, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={`${row.name} · ${dayjs(date).format('DD-MM-YYYY')}`}
      initialValues={{ in: row.attendance?.in, out: row.attendance?.out, note: row.attendance?.note }}
      onClose={onClose}
      onSubmit={(v) => api.post(`${BASE}/attendance`, { employee_id: row.id, date, ...withNulls(v) })}
    >
      <Form.Item name="in" label={t('hr.inTime')}><Input type="time" /></Form.Item>
      <Form.Item name="out" label={t('hr.outTime')}><Input type="time" /></Form.Item>
      <Form.Item name="status" label={t('common.status')} extra={t('hr.statusAuto')}>
        <Select allowClear placeholder={t('hr.auto')} options={['present', 'late', 'absent'].map((v) => ({ value: v, label: t(`hr.day.${v}`) }))} />
      </Form.Item>
      <NoteField max={255} />
    </AccDrawer>
  )
}

function DayTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [date, setDate] = useState(dayjs().format(DAY))
  const [edit, setEdit] = useState(null)
  const { data, error, isFetching } = useQuery({ queryKey: ['hrm', 'attendance', date], queryFn: async () => (await api.get(`${BASE}/attendance`, { params: { date } })).data.data, placeholderData: keepPreviousData })
  const place = (lat, lng, text) => (lat == null ? null : <a href={mapsUrl({ lat, lng })} target="_blank" rel="noreferrer">{text}</a>)
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return (
    <Card>
      <Space wrap style={{ marginBottom: 16 }}>
        <DatePicker allowClear={false} format="DD-MM-YYYY" value={dayjs(date)} disabledDate={(d) => d.isAfter(dayjs(), 'day')} onChange={(d) => setDate(d.format(DAY))} />
        <DayCounts counts={data?.counts} extra={data?.waiting > 0 && <span>{t('hr.waitingN', { n: data.waiting })}</span>} />
      </Space>
      {data?.holiday && <Alert type="info" showIcon style={{ marginBottom: 12 }} title={data.holiday} />}
      <ListTable
        title={t('hr.daily')}
        name="attendance-day"
        rowKey="id"
        size="middle"
        scroll={{ x: 'max-content' }}
        loading={isFetching}
        dataSource={data?.rows}
        pagination={{ pageSize: 50, hideOnSinglePage: true }}
        columns={[
          { title: t('common.name'), key: 'n', render: (_, r) => <>{r.name}<Sub>{[r.code, r.designation].filter(Boolean).join(' · ')}</Sub></> },
          { title: t('common.status'), dataIndex: 'day', render: (v) => <DayTag status={v} /> },
          { title: t('hr.in'), key: 'i', render: (_, r) => (r.attendance?.in ? <>{r.attendance.in}<Sub>{place(r.attendance.lat, r.attendance.lng, r.attendance.distance == null ? t('hr.onMap') : t('hr.distance', { n: r.attendance.distance }))}</Sub></> : '—') },
          { title: t('hr.out'), key: 'o', render: (_, r) => (r.attendance?.out ? <>{r.attendance.out}<Sub>{place(r.attendance.out_lat, r.attendance.out_lng, t('hr.onMap'))}</Sub></> : '—') },
          { title: t('hr.worked'), key: 'w', render: (_, r) => minutesText(r.attendance?.minutes, t) || '—' },
          { title: t('hr.source'), key: 's', render: (_, r) => (r.attendance ? <>{t(`hr.sources.${r.attendance.source}`)}<Sub>{r.attendance.note}</Sub></> : '—') },
          ...(can('hrm.manage') ? [{ title: '', key: 'a', align: 'right', render: (_, r) => <Button size="small" onClick={() => setEdit(r)}>{t('hr.correct')}</Button> }] : []),
        ]}
      />
      {edit && <SetForm row={edit} date={date} onClose={() => setEdit(null)} />}
    </Card>
  )
}

function MonthTab() {
  const { t } = useTranslation()
  const [month, setMonth] = useState(dayjs().format('YYYY-MM'))
  const { data, error, isFetching } = useQuery({ queryKey: ['hrm', 'month', month], queryFn: async () => (await api.get(`${BASE}/attendance/month`, { params: { month } })).data.data, placeholderData: keepPreviousData })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return (
    <Card>
      <Space wrap style={{ marginBottom: 16 }}>
        <DatePicker picker="month" allowClear={false} format="MM-YYYY" value={dayjs(`${month}-01`)} disabledDate={(d) => d.isAfter(dayjs(), 'month')} onChange={(d) => setMonth(d.format('YYYY-MM'))} />
        {DAY_KEYS.map((k) => (
          <span key={k} style={{ display: 'inline-flex', alignItems: 'center', gap: 4 }}>
            <i style={{ width: 12, height: 12, borderRadius: 3, background: DAY_FILL[k] }} /> {t(`hr.day.${k}`)}
          </span>
        ))}
      </Space>
      <ListTable
        title={t('hr.monthly')}
        name="attendance-month"
        rowKey="id"
        size="small"
        scroll={{ x: 'max-content' }}
        loading={isFetching}
        dataSource={data?.rows}
        pagination={{ pageSize: 50, hideOnSinglePage: true }}
        columns={[
          { title: t('common.name'), key: 'n', fixed: 'left', render: (_, r) => <span style={{ whiteSpace: 'nowrap' }}>{r.name}</span> },
          ...['present', 'late', 'absent', 'leave'].map((k) => ({ title: t(`hr.day.${k}`), key: k, align: 'center', render: (_, r) => (k === 'leave' ? r.counts.leave + r.counts.unpaid : r.counts[k]) || '' })),
          ...Array.from({ length: data?.days ?? 0 }, (_, i) => ({
            title: i + 1, key: `d${i}`, align: 'center', width: 26,
            render: (_, r) => <span title={r.days[i] && r.days[i] !== 'none' ? t(`hr.day.${r.days[i]}`) : ''} style={{ display: 'inline-block', width: 18, height: 18, borderRadius: 4, background: DAY_FILL[r.days[i]] ?? 'rgba(128,128,128,0.12)' }} />,
          })),
        ]}
      />
    </Card>
  )
}

function HolidayTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [year, setYear] = useState(dayjs().year())
  const [adding, setAdding] = useState(false)
  const { data, isFetching } = useQuery({ queryKey: ['hrm', 'holidays', year], queryFn: async () => (await api.get(`${BASE}/holidays`, { params: { year } })).data.data })
  const required = [{ required: true, message: t('login.required') }]
  return (
    <Card>
      <Space style={{ marginBottom: 16 }}>
        <DatePicker picker="year" allowClear={false} value={dayjs(`${year}-01-01`)} onChange={(d) => setYear(d.year())} />
        {can('hrm.manage') && <Button type="primary" icon={<PlusOutlined />} onClick={() => setAdding(true)}>{t('hr.addHoliday')}</Button>}
      </Space>
      <ListTable title={t('hr.holidays')} name="holidays" rowKey="id" size="middle" loading={isFetching} dataSource={data} pagination={false} columns={[
        { title: t('bill.date'), dataIndex: 'date', render: (v) => <><DateText value={v} withTime={false} /> ({t(`hr.week.${dayjs(v).day()}`)})</> },
        { title: t('common.name'), dataIndex: 'name' },
        ...(can('hrm.manage') ? [{ title: '', key: 'a', align: 'right', render: (_, r) => <Button size="small" danger type="text" icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => confirm({ title: t('hr.deleteAsk', { name: r.name }), okText: t('common.delete'), request: () => api.delete(`${BASE}/holidays/${r.id}`) })} /> }] : []),
      ]} />
      {adding && (
        <AccDrawer title={t('hr.addHoliday')} onClose={() => setAdding(false)} onSubmit={(v) => api.post(`${BASE}/holidays`, withNulls(v))}>
          <Form.Item name="name" label={t('hr.holidayName')} rules={required}><Input maxLength={100} placeholder={t('hr.holidayHint')} /></Form.Item>
          <DateField name="from" label={t('hr.from')} rules={required} />
          <DateField name="to" label={t('hr.toOptional')} />
        </AccDrawer>
      )}
    </Card>
  )
}

function ImportButton() {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()
  const [busy, setBusy] = useState(false)
  async function send(file) {
    setBusy(true)
    try {
      const body = new FormData()
      body.append('file', file)
      const { data } = await api.post(`${BASE}/attendance/import`, body)
      queryClient.invalidateQueries({ queryKey: ['hrm'] })
      modal.info({ title: data.message, content: [data.data.unknown.length > 0 && t('hr.unknownIds', { ids: data.data.unknown.join(', ') }), data.data.skipped > 0 && t('hr.skippedLines', { n: data.data.skipped })].filter(Boolean).map((x) => <p key={x}>{x}</p>) })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }
  return (
    <Upload accept=".dat,.txt,.csv,.log" showUploadList={false} beforeUpload={(file) => { send(file); return false }}>
      <Button icon={<UploadOutlined />} loading={busy} title={t('hr.importHelp')}>{t('hr.import')}</Button>
    </Upload>
  )
}

// HRM → হাজিরা: দিনের তালিকা, মাসের ছক, সরকারি ছুটি
export default function Attendance() {
  const { t } = useTranslation()
  const { can } = useAuth()
  return (
    <>
      <PageHeader title={t('menu.attendance')} extra={can('hrm.manage') && <ImportButton />} />
      <Tabs items={[
        { key: 'day', label: t('hr.daily'), children: <DayTab /> },
        { key: 'month', label: t('hr.monthly'), children: <MonthTab /> },
        { key: 'holidays', label: t('hr.holidays'), children: <HolidayTab /> },
      ]} />
    </>
  )
}
