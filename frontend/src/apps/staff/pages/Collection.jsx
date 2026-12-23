import { useState } from 'react'
import { Card, DatePicker, Empty, Space, Statistic, Tag, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import ReceiptModal from '@/apps/studio/pages/billing/ReceiptModal'
import RowList from '../components/RowList'
import WalletCard from '../components/WalletCard'

// স্টাফ → কালেকশন: নিজের নেওয়া পেমেন্ট, দিন অনুযায়ী (ডিফল্ট আজ), আর হাতের নগদ ও অফিসে জমা
export default function Collection() {
  const { t } = useTranslation()
  const [date, setDate] = useState(() => dayjs())
  const [receipt, setReceipt] = useState(null)
  const day = date.format('YYYY-MM-DD')
  const { data, isFetching } = useQuery({
    queryKey: ['staff', 'payments', day],
    queryFn: async () => (await api.get('/staff/payments', { params: { date: day } })).data.data,
  })

  return (
    <>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
        <Typography.Title level={4} style={{ margin: 0 }}>
          {t('staff.collection')}
        </Typography.Title>
        <DatePicker value={date} format="DD-MM-YYYY" allowClear={false} inputReadOnly disabledDate={(d) => d.isAfter(dayjs(), 'day')} onChange={(d) => d && setDate(d)} />
      </div>
      <Card style={{ marginTop: 16 }}>
        <Statistic title={t('staff.todayTotal')} value={money(data?.total)} loading={!data} />
        {data && (
          <Space wrap style={{ marginTop: 8 }}>
            <Tag>{t('staff.paymentCount', { n: data.count })}</Tag>
            {Object.entries(data.by_method).map(([method, amount]) => (
              <Tag key={method} color="blue">
                {t(`bill.methods.${method}`, method)}: {money(amount)}
              </Tag>
            ))}
          </Space>
        )}
      </Card>
      <WalletCard />
      <Card style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
        <RowList
          loading={isFetching && !data}
          items={data?.payments || []}
          empty={<Empty style={{ padding: 24 }} description={t('common.notFound')} />}
          onClick={(p) => setReceipt(p.id)}
          render={(p) => (
            <>
              <div style={{ minWidth: 0 }}>
                <Typography.Text strong>{p.customer?.name}</Typography.Text>
                <div style={{ fontSize: 12, color: '#607D8B' }}>
                  {p.customer?.code} · <DateText value={p.paid_at} /> · {t(`bill.methods.${p.method}`, p.method)}
                </div>
              </div>
              <div style={{ textAlign: 'right' }}>
                <strong>{money(p.amount)}</strong>
                {p.status !== 'verified' && (
                  <div>
                    <StatusTag status={p.status} />
                  </div>
                )}
              </div>
            </>
          )}
        />
      </Card>
      {receipt && <ReceiptModal id={receipt} url={`/staff/payments/${receipt}`} onClose={() => setReceipt(null)} />}
    </>
  )
}
