import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Input, Segmented, Select, Space, Typography } from 'antd'
import { PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { REQUEST_ACTIVE, REQUEST_SOURCES } from '@/components/field/constants'
import { RequestStatusTag } from '@/components/field/tags'
import LoadThen from '@/components/LoadThen'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useFieldCounts } from '@/hooks/useField'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import FieldSettings from './FieldSettings'
import RequestDrawer from './RequestDrawer'
import RequestForm from './RequestForm'

const VIEWS = ['active', 'new', 'survey', 'surveyed', 'approved', 'installing', 'completed', 'rejected', 'all']

// Studio → কাস্টমার → নতুন কানেকশনের আবেদন (ওয়েবসাইট, ফোন, অফিস, স্টাফ)
export default function ConnectionRequests() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [params, setParams] = useSearchParams()
  const [filters, setFilters, filterView] = useFilters('requests')
  const [dialog, setDialog] = useState(null)
  const { data: counts } = useFieldCounts()
  const { data: options } = useCustomerOptions()
  const view = VIEWS.includes(params.get('status')) ? params.get('status') : 'active'
  const openId = Number(params.get('id')) || null
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const open = (id) => setParams({ ...(view !== 'active' && { status: view }), ...(id && { id }) })
  const count = { active: counts?.requests_active, surveyed: counts?.surveyed, ...counts?.requests }

  return (
    <>
      <PageHeader
        title={t('menu.connectionRequests')}
        extra={
          <Space wrap>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => setDialog('settings')}>
                {t('field.settings')}
              </Button>
            )}
            {can('field.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setDialog('new')}>
                {t('field.newRequest')}
              </Button>
            )}
          </Space>
        }
      />
      <div style={{ overflowX: 'auto', marginBottom: 16 }}>
        <Segmented
          value={view}
          onChange={(status) => setParams(status === 'active' ? {} : { status })}
          options={VIEWS.map((v) => ({ value: v, label: `${t(`field.views.${v}`)}${count[v] ? ` (${count[v]})` : ''}` }))}
        />
      </div>
      <DataTable
        url="/studio/connection-requests"
        queryKey={['studio', 'connection-requests']}
        filters={{ ...filters, status: view === 'surveyed' ? 'survey' : view, surveyed: view === 'surveyed' ? 1 : undefined }}
        view={filterView}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('field.searchHint')} style={{ width: 280 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <Select
              allowClear
              style={{ width: 150 }}
              placeholder={t('ticket.source')}
              value={filters.source}
              onChange={(source) => set({ source })}
              options={REQUEST_SOURCES.map((value) => ({ value, label: t(`field.sources.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              style={{ width: 180 }}
              placeholder={t('report.zone')}
              value={filters.zone_id}
              onChange={(zone_id) => set({ zone_id })}
              options={(options?.zones ?? []).map((z) => ({ value: z.id, label: z.name }))}
            />
          </>
        }
        columns={[
          {
            title: t('field.request'),
            key: 'r',
            render: (_, r) => (
              <div style={{ minWidth: 180 }}>
                <Typography.Link strong onClick={() => open(r.id)}>
                  {r.number}
                </Typography.Link>
                <div>{r.name}</div>
              </div>
            ),
          },
          { title: t('login.mobile'), dataIndex: 'mobile', render: (v) => <a href={`tel:${v}`}>{v}</a> },
          { title: t('portal.address'), key: 'a', render: (_, r) => <div style={{ maxWidth: 260, whiteSpace: 'normal' }}>{[r.address, r.area].filter(Boolean).join(', ')}</div> },
          { title: t('cust.package'), key: 'p', render: (_, r) => r.package?.name || '—' },
          { title: t('common.status'), key: 's', render: (_, r) => <RequestStatusTag request={r} /> },
          { title: t('ticket.source'), dataIndex: 'source', render: (v) => t(`field.sources.${v}`) },
          { title: t('field.receivedAt'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => open(r.id)}
              onEdit={can('field.manage') && REQUEST_ACTIVE.includes(r.status) && (() => setDialog({ type: 'edit', id: r.id }))}
              onPrint={() => setDialog({ type: 'print', id: r.id })}
            />
          )),
        ]}
      />
      {openId && <RequestDrawer key={openId} id={openId} onClose={() => open(null)} />}
      {dialog?.type === 'edit' && (
        <LoadThen url={`/studio/connection-requests/${dialog.id}`} onClose={() => setDialog(null)}>
          {(r) => <RequestForm request={r} onClose={() => setDialog(null)} />}
        </LoadThen>
      )}
      {dialog?.type === 'print' && (
        <PrintDoc
          title={t('field.request')}
          url={`/studio/connection-requests/${dialog.id}`}
          onClose={() => setDialog(null)}
          build={(r) => ({
            rows: [
              [t('field.request'), r.number, true],
              [t('field.receivedAt'), <DateText key="d" value={r.created_at} />],
              [t('common.name'), r.name],
              [t('login.mobile'), [r.mobile, r.alt_mobile].filter(Boolean).join(', ')],
              [t('portal.address'), r.address],
              [t('cust.area'), [r.area, r.zone, r.branch].filter(Boolean).join(', ')],
              [t('cust.package'), r.package && `${r.package.name} · ${money(r.package.price)}`],
              [t('ticket.source'), t(`field.sources.${r.source}`)],
              [t('common.status'), t(`field.views.${r.status}`)],
            ],
            note: r.note,
          })}
        />
      )}
      {dialog === 'new' && <RequestForm onClose={() => setDialog(null)} onSaved={(r) => open(r.id)} />}
      {dialog === 'settings' && <FieldSettings onClose={() => setDialog(null)} />}
    </>
  )
}
