import { Fragment, useState } from 'react'
import { App, Button, Card, Result, Table } from 'antd'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { fetchAll } from '@/utils/rows'
import BulkBar from './table/BulkBar'
import { activeFilters, tableId } from './table/columns'
import { useTableTools } from './table/useTableTools'

const MAX_PICK = 500

// সার্ভার-সাইড পেজিনেশন টেবিল (UI.md §৯)।
// url      = তালিকার API; রেসপন্স { data: [], meta: { page, per_page, total } }
// queryKey = invalidate করার জন্য; filters = { name: value } → ?filter[name]=value (খালি মান বাদ)
// toolbar  = টেবিলের উপরের ফিল্টার বার; sort = ?sort= এর মান; summaryFor(meta) = টেবিলের উপরে সারাংশ
// refetchInterval = চলমান কাজের অগ্রগতি (যেমন বাল্ক SMS) নিজে থেকে নতুন করে আনা
// view     = useFilters এর তৃতীয় মান: ফিল্টার মুছুন ও পছন্দের ফিল্টার
// title    = প্রিন্ট ও Excel এর শিরোনাম (না দিলে পেজের নাম); canExport={false} = Excel নেই
// bulk     = একসাথে অনেক সারির কাজ (BulkBar এর actions); তালিকা ফাঁকা হলে সারি বাছার ঘর আসে না
export default function DataTable({ url, queryKey, filters = {}, toolbar, sort, summaryFor, columns: all, refetchInterval, view, title, canExport, bulk, ...tableProps }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [paging, setPaging] = useState({ page: 1, perPage: 25 })
  const [picked, setPicked] = useState([]) // বাছা সারি, অন্য পেজে গেলেও থাকে
  const [pickingAll, setPickingAll] = useState(false)

  const active = activeFilters(filters)
  const filterKey = JSON.stringify(active)

  // ফিল্টার বদলালে প্রথম পেজে, আর আগের বাছাই বাদ
  const [lastFilterKey, setLastFilterKey] = useState(filterKey)
  if (filterKey !== lastFilterKey) {
    setLastFilterKey(filterKey)
    setPaging((p) => ({ ...p, page: 1 }))
    setPicked([])
  }

  const { data, error, isFetching, refetch } = useQuery({
    queryKey: [...queryKey, filterKey, sort, paging],
    queryFn: async () => (await api.get(url, { params: { page: paging.page, per_page: paging.perPage, filter: active, sort } })).data,
    placeholderData: keepPreviousData,
    refetchInterval,
  })

  const loadAll = (max) => fetchAll(url, { filter: active, sort }, max)
  const { columns, tools, sheet, version } = useTableTools({ id: tableId(url), title, columns: all.filter(Boolean), view, load: () => loadAll(), canExport })
  const actions = bulk?.filter(Boolean) ?? []
  const total = data?.meta?.total ?? 0

  async function pickAll() {
    setPickingAll(true)
    try {
      setPicked((await loadAll(MAX_PICK)).rows)
      if (total > MAX_PICK) message.warning(t('list.pickLimit', { n: MAX_PICK }))
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setPickingAll(false)
    }
  }

  return (
    <Card styles={{ body: { padding: 16 } }}>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>
        <Fragment key={version}>{toolbar}</Fragment>
        {tools}
      </div>
      {picked.length > 0 && <BulkBar rows={picked} total={total} onAll={pickAll} loadingAll={pickingAll} onClear={() => setPicked([])} actions={actions} />}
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
          rowSelection={
            actions.length > 0 && total > 0
              ? {
                  selectedRowKeys: picked.map((r) => r.id),
                  preserveSelectedRowKeys: true,
                  onChange: (keys, rows) => setPicked((old) => keys.map((k) => rows.find((r) => r?.id === k) ?? old.find((r) => r.id === k)).filter(Boolean)),
                }
              : undefined
          }
          pagination={{
            current: paging.page,
            pageSize: paging.perPage,
            total,
            showSizeChanger: true,
            pageSizeOptions: [25, 50, 100],
            showTotal: (n) => t('common.total', { total: n }),
            onChange: (page, perPage) => setPaging({ page: perPage !== paging.perPage ? 1 : page, perPage }),
          }}
          {...tableProps}
        />
      )}
      {sheet}
    </Card>
  )
}
