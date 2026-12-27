import { DatePicker, Descriptions, Input, Select, Table, Tag, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { useFilters } from '@/hooks/useFilters'
import { rangeOf } from '@/utils/range'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'audit-logs']

function actionColor(action) {
  if (/failed|denied/.test(action)) return 'error'
  if (/deleted|reset|disabled/.test(action)) return 'warning'
  if (action === 'created') return 'success'
  if (/login|logout/.test(action)) return 'default'
  return 'processing'
}

function show(value) {
  if (value === null || value === undefined || value === '') return '—'
  return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

// সেটিংস → অডিট লগ (শুধু দেখা যায়)
export default function AuditLog() {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('audit')
  const set = (name) => (value) => setFilters((f) => ({ ...f, [name]: value }))
  const { data: options } = useQuery({
    queryKey: [...KEY, 'options'],
    queryFn: async () => (await api.get('/studio/audit-logs/options')).data.data,
  })
  const actionLabel = (action) => t(`audit.actions.${action}`, action)

  const columns = [
    { title: t('audit.time'), key: 'time', render: (_, r) => <DateText value={r.created_at} /> },
    { title: t('audit.user'), key: 'user', render: (_, r) => r.user?.name || '—' },
    { title: t('audit.action'), key: 'action', render: (_, r) => <Tag color={actionColor(r.action)}>{actionLabel(r.action)}</Tag> },
    {
      title: t('audit.subject'),
      key: 'subject',
      render: (_, r) =>
        r.type ? (
          <>
            <Typography.Text type="secondary">{t(`audit.types.${r.type}`)}:</Typography.Text> {r.type === 'role' ? t(`roles.${r.subject}`, r.subject) : r.subject || `#${r.subject_id}`}
          </>
        ) : (
          r.new_values?.login || (r.new_values?.group && t(`audit.groups.${r.new_values.group}`, r.new_values.group)) || '—'
        ),
    },
    { title: term('IP'), key: 'ip', dataIndex: 'ip' },
  ]

  return (
    <>
      <PageHeader title={t('menu.auditLog')} />
      <DataTable
        url="/studio/audit-logs"
        queryKey={[...KEY, 'list']}
        filters={filters}
        view={view}
        columns={columns}
        expandable={{ expandedRowRender: (row) => <Details row={row} /> }}
        toolbar={
          <>
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              value={rangeOf(filters)}
              onChange={(range) => setFilters((f) => ({ ...f, from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('audit.user')}
              style={{ width: 190 }}
              value={filters.user_id}
              onChange={set('user_id')}
              options={options?.users.map((u) => ({ value: u.id, label: u.name }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('audit.action')}
              style={{ width: 190 }}
              value={filters.action}
              onChange={set('action')}
              options={options?.actions.map((a) => ({ value: a, label: actionLabel(a) }))}
            />
            <Select
              allowClear
              placeholder={t('common.type')}
              style={{ width: 140 }}
              value={filters.type}
              onChange={set('type')}
              options={options?.types.map((value) => ({ value, label: t(`audit.types.${value}`) }))}
            />
            <Input.Search allowClear placeholder={term('IP')} style={{ width: 170 }} defaultValue={filters.ip} onSearch={(v) => set('ip')(v.trim())} />
          </>
        }
      />
    </>
  )
}

// সারি খুললে: কোন ঘর আগে কী ছিল, এখন কী
function Details({ row }) {
  const { t } = useTranslation()
  const fields = [...new Set([...Object.keys(row.old_values || {}), ...Object.keys(row.new_values || {})])]
  return (
    <div style={{ maxWidth: 900 }}>
      {fields.length > 0 && (
        <Table
          size="small"
          pagination={false}
          rowKey="field"
          style={{ marginBottom: 12 }}
          dataSource={fields.map((field) => ({ field, old: row.old_values?.[field], new: row.new_values?.[field] }))}
          columns={[
            { title: t('audit.field'), dataIndex: 'field', width: 180 },
            { title: t('audit.old'), dataIndex: 'old', render: (v) => <span style={{ wordBreak: 'break-word' }}>{show(v)}</span> },
            { title: t('audit.new'), dataIndex: 'new', render: (v) => <span style={{ wordBreak: 'break-word' }}>{show(v)}</span> },
          ]}
        />
      )}
      <Descriptions size="small" column={1} items={[{ key: 'ua', label: t('audit.device'), children: row.user_agent || '—' }]} />
    </div>
  )
}
