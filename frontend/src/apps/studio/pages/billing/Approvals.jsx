import { useState } from 'react'
import { Button, Checkbox, Form, Input, Select, Space, Typography } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import CustomerCell from './CustomerCell'

// Studio → বিলিং → অনুমোদন: বড় মওকুফ ইত্যাদি। যার অনুমতি আছে সে সব দেখে ও সিদ্ধান্ত দেয়, বাকিরা নিজের অনুরোধ দেখে।
export default function Approvals() {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [filters, setFilters, view] = useFilters('approvals', { status: 'pending' })
  const [rejecting, setRejecting] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const typeLabel = (type) => t(`approval.types.${type}`, type)

  const approve = (row) =>
    confirm({
      title: t('approval.approveTitle', { type: typeLabel(row.type), amount: money(row.amount) }),
      content: t('approval.approveHelp'),
      danger: false,
      okText: t('approval.approve'),
      request: () => api.post(`/studio/approvals/${row.id}/approve`),
    })
  const withdraw = (row) =>
    confirm({ title: t('approval.withdrawConfirm'), okText: t('approval.withdraw'), request: () => api.post(`/studio/approvals/${row.id}/cancel`) })

  return (
    <>
      <PageHeader title={t('menu.approvals')} />
      <Typography.Paragraph type="secondary">{t('approval.help')}</Typography.Paragraph>
      <DataTable
        url="/studio/approvals"
        queryKey={['studio', 'approvals']}
        filters={filters}
        view={view}
        toolbar={
          <>
            <Select
              allowClear
              style={{ width: 180 }}
              placeholder={t('common.status')}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={['pending', 'approved', 'rejected', 'cancelled'].map((value) => ({ value, label: t(`status.${value}`) }))}
            />
            <Checkbox checked={!!filters.mine} onChange={(e) => set({ mine: e.target.checked ? 1 : undefined })}>
              {t('approval.mine')}
            </Checkbox>
          </>
        }
        columns={[
          { title: t('audit.time'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
          {
            title: t('common.type'),
            dataIndex: 'type',
            render: (type, r) => (
              <>
                {typeLabel(type)}
                {(r.payload?.invoice_number || r.payload?.voucher_no) && <div style={{ fontSize: 12 }}>{r.payload.invoice_number || r.payload.voucher_no}</div>}
                {r.payload?.title && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.payload.title}</div>}
              </>
            ),
          },
          { title: t('menu.customers'), key: 'customer', render: (_, r) => <CustomerCell customer={r.customer} /> },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('bill.reason'), dataIndex: 'reason', render: (v) => <span style={{ whiteSpace: 'pre-wrap' }}>{v}</span> },
          { title: t('approval.requestedBy'), dataIndex: 'requested_by' },
          {
            title: t('approval.decidedBy'),
            key: 'decision',
            render: (_, r) => (
              <>
                <StatusTag status={r.status} />
                {r.decided_by && (
                  <div style={{ fontSize: 12 }}>
                    {r.decided_by} · <DateText value={r.decided_at} />
                  </div>
                )}
                {r.decision_note && <div style={{ fontSize: 12 }}>{r.decision_note}</div>}
              </>
            ),
          },
          {
            title: t('common.actions'),
            key: 'actions',
            render: (_, r) => (
              <Space wrap>
                {r.can_decide && (
                  <Button type="primary" size="small" onClick={() => approve(r)}>
                    {t('approval.approve')}
                  </Button>
                )}
                {r.can_decide && (
                  <Button danger size="small" onClick={() => setRejecting(r)}>
                    {t('approval.reject')}
                  </Button>
                )}
                {r.can_cancel && (
                  <Button size="small" onClick={() => withdraw(r)}>
                    {t('approval.withdraw')}
                  </Button>
                )}
              </Space>
            ),
          },
        ]}
      />
      {rejecting && <RejectDrawer approval={rejecting} onClose={() => setRejecting(null)} />}
    </>
  )
}

function RejectDrawer({ approval, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={`${t('approval.reject')} — ${t(`approval.types.${approval.type}`, approval.type)} ${money(approval.amount)}`}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/approvals/${approval.id}/reject`, values)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="note" label={t('approval.rejectReason')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={3} maxLength={500} />
      </Form.Item>
    </FormDrawer>
  )
}
