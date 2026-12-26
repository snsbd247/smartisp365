import { Card, Result, Typography } from 'antd'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import ListTable from '@/components/table/ListTable'
import { money } from '@/utils/money'

// রিসেলার → কমিশন রিপোর্ট: মাস অনুযায়ী
export default function Commission() {
  const { t } = useTranslation()
  const { data, error, isLoading } = useQuery({ queryKey: ['reseller', 'commission'], queryFn: async () => (await api.get('/reseller/commission')).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return (
    <>
      <PageHeader title={t('reseller.commission')} />
      <Card styles={{ body: { padding: 16 } }}>
        {data && (
          <Typography.Paragraph>
            {t('reseller.commissionRate')}: <strong>{data.type === 'percent' ? `${data.value}%` : t('reseller.perBill', { amount: money(data.value) })}</strong>
          </Typography.Paragraph>
        )}
        <ListTable
          name="commission"
          rowKey="month"
          size="middle"
          loading={isLoading}
          dataSource={data?.months}
          pagination={false}
          scroll={{ x: 'max-content' }}
          locale={{ emptyText: t('common.notFound') }}
          columns={[
            { title: t('reseller.month'), dataIndex: 'month', render: (m) => dayjs(`${m}-01`).format('MM-YYYY') },
            { title: t('reseller.rechargeCount'), dataIndex: 'count', align: 'right' },
            { title: t('reseller.types.recharge'), dataIndex: 'recharge', align: 'right', render: money },
            { title: t('reseller.types.commission'), dataIndex: 'commission', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          ]}
        />
      </Card>
    </>
  )
}
