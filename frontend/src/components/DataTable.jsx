import { useState } from 'react'
import { App, Button, Pagination, Result, Table } from 'antd'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { fetchAll } from '@/utils/rows'
import BulkBar from './table/BulkBar'
import { activeFilters, tableId } from './table/columns'
import FilterCard from './table/FilterCard'
import { splitToolbar } from './table/parts'
import { useTableTools } from './table/useTableTools'

const MAX_PICK = 500

// সার্ভার-সাইড পেজিনেশন টেবিল (UI.md §৯)।
// url      = তালিকার API; রেসপন্স { data: [], meta: { page, per_page, total } }
// queryKey = invalidate করার জন্য; filters = { name: value } → ?filter[name]=value (খালি মান বাদ)
// toolbar  = ফিল্টারের ঘরগুলো (view থাকলে আলাদা কার্ডে); filterHint = কার্ডের শিরোনামের পাশের লেখা; actions = টেবিলের উপরে বামের বাটন; sort = ?sort= এর মান; summaryFor(meta) = টেবিলের উপরে সারাংশ
// refetchInterval = চলমান কাজের অগ্রগতি (যেমন বাল্ক SMS) নিজে থেকে নতুন করে আনা
// view     = useFilters এর তৃতীয় মান: রিসেট ও সেভ করা ফিল্টার
// title    = প্রিন্ট ও Excel এর শিরোনাম (না দিলে পেজের নাম); canExport={false} = Excel নেই
// bulk     = একসাথে অনেক সারির কাজ (BulkBar এর actions); তালিকা ফাঁকা হলে সারি বাছার ঘর আসে না
export default function DataTable({ url, queryKey, filters = {}, toolbar, filterHint, actions, sort, summaryFor, columns: all, refetchInterval, view, title, canExport, bulk, ...tableProps }) {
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
  const { columns, tools, sheet } = useTableTools({ id: tableId(url), title, columns: all.filter(Boolean), load: () => loadAll(), canExport })
  const bulkActions = bulk?.filter(Boolean) ?? []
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

  const parts = splitToolbar(view && toolbar)
  const turn = (page, perPage) => setPaging({ page: perPage !== paging.perPage ? 1 : page, perPage })

  return (
    <>
      {view && (
        <FilterCard id={tableId(url)} view={view} hint={filterHint} fields={parts.fields} />
      )}
      <div className="list-bar">
        {view ? parts.buttons : toolbar}
        {actions ?? (data && <span className="list-count">{t('common.total', { total })}</span>)}
        {tools}
      </div>
      {data && !error && summaryFor && <div style={{ marginBottom: 12 }}>{summaryFor(data.meta)}</div>}
      <div className="panel-card list-card">
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
        ) : (
          <Table
            rowKey="id"
            size="middle"
            scroll={{ x: 'max-content' }}
            columns={columns}
            dataSource={data?.data}
            loading={isFetching}
            rowSelection={
              bulkActions.length > 0 && total > 0
                ? {
                    selectedRowKeys: picked.map((r) => r.id),
                    preserveSelectedRowKeys: true,
                    onChange: (keys, rows) => setPicked((old) => keys.map((k) => rows.find((r) => r?.id === k) ?? old.find((r) => r.id === k)).filter(Boolean)),
                  }
                : undefined
            }
            pagination={false}
            {...tableProps}
          />
        )}
      </div>
      {total > 0 && !error && (
        <div className="list-foot">
          {picked.length > 0 && <BulkBar rows={picked} total={total} onAll={pickAll} loadingAll={pickingAll} onClear={() => setPicked([])} actions={bulkActions} />}
          <Pagination
            current={paging.page}
            pageSize={paging.perPage}
            total={total}
            showSizeChanger
            pageSizeOptions={[25, 50, 100]}
            showTotal={(n, [from, to]) => t('list.range', { total: n, from, to })}
            onChange={turn}
          />
        </div>
      )}
      {sheet}
    </>
  )
}
