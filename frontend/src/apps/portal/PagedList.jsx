import { useState } from 'react'
import { Card, Empty, Pagination, Result, Skeleton, theme } from 'antd'
import { useQuery } from '@tanstack/react-query'
import api, { apiErrorMessage } from '@/api/client'

// মোবাইলের তালিকা: পাতায় পাতায় (১০টা করে), প্রতিটা লাইন ছোঁয়া যায়
export default function PagedList({ url, params, renderItem, onItemClick, empty }) {
  const { token } = theme.useToken()
  const [page, setPage] = useState(1)
  const { data, error } = useQuery({
    queryKey: ['customer', url, params, page],
    queryFn: async () => (await api.get(url, { params: { ...params, page, per_page: 10 } })).data,
    placeholderData: (previous) => previous,
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />
  if (!data.data.length) return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={empty} />

  return (
    <>
      <Card styles={{ body: { padding: 0 } }}>
        {data.data.map((item, i) => (
          <div
            key={item.id}
            role={onItemClick ? 'button' : undefined}
            tabIndex={onItemClick ? 0 : undefined}
            onClick={onItemClick ? () => onItemClick(item) : undefined}
            onKeyDown={onItemClick ? (e) => e.key === 'Enter' && onItemClick(item) : undefined}
            style={{
              padding: '12px 16px',
              borderTop: i ? `1px solid ${token.colorBorderSecondary}` : undefined,
              cursor: onItemClick ? 'pointer' : undefined,
            }}
          >
            {renderItem(item)}
          </div>
        ))}
      </Card>
      {data.meta.total > data.meta.per_page && (
        <Pagination simple current={page} pageSize={data.meta.per_page} total={data.meta.total} onChange={setPage} style={{ marginTop: 12, textAlign: 'center' }} />
      )}
    </>
  )
}
