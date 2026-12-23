import { useState } from 'react'
import { Button, Card, Result, Table } from 'antd'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'

// সার্ভার-সাইড পেজিনেশন টেবিল (UI.md §৯)।
// url      = তালিকার API; রেসপন্স { data: [], meta: { page, per_page, total } }
// queryKey = invalidate করার জন্য; filters = { name: value } → ?filter[name]=value (খালি মান বাদ)
// toolbar  = টেবিলের উপরের ফিল্টার বার; sort = ?sort= এর মান; summaryFor(meta) = টেবিলের উপরে সারাংশ
// refetchInterval = চলমান কাজের অগ্রগতি (যেমন বাল্ক SMS) নিজে থেকে নতুন করে আনা
export default function DataTable({ url, queryKey, filters = {}, toolbar, sort, summaryFor, columns, refetchInterval, ...tableProps }) {
  const { t } = useTranslation()
  const [paging, setPaging] = useState({ page: 1, perPage: 25 })

  const active = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== undefined && v !== null && v !== ''))
  const filterKey = JSON.stringify(active)

  // ফিল্টার বদলালে প্রথম পেজে
  const [lastFilterKey, setLastFilterKey] = useState(filterKey)
  if (filterKey !== lastFilterKey) {
    setLastFilterKey(filterKey)
    setPaging((p) => ({ ...p, page: 1 }))
  }

  const { data, error, isFetching, refetch } = useQuery({
    queryKey: [...queryKey, filterKey, sort, paging],
    queryFn: async () => (await api.get(url, { params: { page: paging.page, per_page: paging.perPage, filter: active, sort } })).data,
    placeholderData: keepPreviousData,
    refetchInterval,
  })

  return (
    <Card styles={{ body: { padding: 16 } }}>
      {toolbar && <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>{toolbar}</div>}
      {data && !error && summaryFor && <div style={{ marginBottom: 12 }}>{summaryFor(data.meta)}</div>}
      {error ? (
        <Result
          status="warning"
          title={apiErrorMessage(error)}
          extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>}
        />
      ) : (
        <Table
          rowKey="id"
          size="middle"
          scroll={{ x: 'max-content' }}
          columns={columns}
          dataSource={data?.data}
          loading={isFetching}
          pagination={{
            current: paging.page,
            pageSize: paging.perPage,
            total: data?.meta?.total ?? 0,
            showSizeChanger: true,
            pageSizeOptions: [25, 50, 100],
            showTotal: (total) => t('common.total', { total }),
            onChange: (page, perPage) => setPaging({ page: perPage !== paging.perPage ? 1 : page, perPage }),
          }}
          {...tableProps}
        />
      )}
    </Card>
  )
}
