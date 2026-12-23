import { useState } from 'react'
import { App, Button, Card, Form, Input, InputNumber, Modal, Space, Statistic, Typography } from 'antd'
import { BankOutlined, BookOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, formErrors } from '@/api/client'
import WalletStatement from '@/apps/studio/pages/accounts/WalletStatement'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { money } from '@/utils/money'

// অফিসে টাকা জমা দেওয়ার খবর পাঠানো; অফিস গুনে গ্রহণ করলে হাতের টাকা কমে
function DepositModal({ free, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)

  async function submit(values) {
    setSaving(true)
    try {
      const res = await api.post('/staff/wallet/settlements', values)
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['staff'] })
      onClose()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal open title={t('acc.depositToOffice')} okText={t('acc.sendDeposit')} cancelText={t('common.cancel')} confirmLoading={saving} onOk={() => form.submit()} onCancel={onClose}>
      <Form form={form} layout="vertical" initialValues={{ amount: free || undefined }} onFinish={submit}>
        <Typography.Paragraph type="secondary">{t('acc.depositHelp')}</Typography.Paragraph>
        <Form.Item name="amount" label={t('bill.amount')} rules={[{ required: true, message: t('login.required') }]}>
          <InputNumber min={1} precision={2} prefix="৳" size="large" inputMode="decimal" style={{ width: '100%' }} />
        </Form.Item>
        <Form.Item name="note" label={t('inv.note')}>
          <Input maxLength={500} placeholder={t('acc.depositNoteHint')} />
        </Form.Item>
      </Form>
    </Modal>
  )
}

// স্টাফ → কালেকশন: আমার হাতে কত নগদ, অফিসে জমা, আগের জমাগুলো
export default function WalletCard() {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [action, setAction] = useState(null) // deposit / statement
  const { data } = useQuery({ queryKey: ['staff', 'wallet'], queryFn: async () => (await api.get('/staff/wallet')).data.data })

  return (
    <Card style={{ marginTop: 16 }}>
      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: 12 }}>
        <Statistic title={t('acc.myCash')} value={money(data?.balance)} loading={!data} />
        <Space wrap>
          <Button type="primary" icon={<BankOutlined />} disabled={!data || data.free <= 0} onClick={() => setAction('deposit')}>
            {t('acc.depositToOffice')}
          </Button>
          <Button icon={<BookOutlined />} aria-label={t('acc.statement')} onClick={() => setAction('statement')} />
        </Space>
      </div>
      {data?.settlements.length > 0 && (
        <div style={{ marginTop: 12 }}>
          {data.settlements.slice(0, 5).map((s) => (
            <div key={s.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, padding: '8px 0', borderTop: '1px solid rgba(128,128,128,0.2)' }}>
              <div style={{ minWidth: 0 }}>
                <strong>{money(s.amount)}</strong>
                <div style={{ fontSize: 12, color: '#607D8B' }}>
                  <DateText value={s.created_at} />
                </div>
                {s.decision_note && <div style={{ fontSize: 12 }}>{s.decision_note}</div>}
              </div>
              <Space size={4}>
                <StatusTag status={s.status} label={t(`acc.settlementStatus.${s.status}`)} />
                {s.status === 'pending' && (
                  <Button
                    size="small"
                    onClick={() => confirm({ title: t('acc.withdrawDeposit', { amount: money(s.amount) }), okText: t('approval.withdraw'), request: () => api.post(`/staff/wallet/settlements/${s.id}/cancel`) })}
                  >
                    {t('approval.withdraw')}
                  </Button>
                )}
              </Space>
            </div>
          ))}
        </div>
      )}
      {action === 'deposit' && <DepositModal free={data.free} onClose={() => setAction(null)} />}
      {action === 'statement' && <WalletStatement url="/staff/wallet/statement" onClose={() => setAction(null)} />}
    </Card>
  )
}
