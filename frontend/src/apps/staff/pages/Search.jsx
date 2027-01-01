import { useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Card, Empty, Input, Space, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import Balance from '@/components/Balance'
import NidScanButton from '@/components/NidScanButton'
import StatusTag from '@/components/StatusTag'
import RowList from '../components/RowList'

// স্টাফ → কাস্টমার সার্চ (নিজের ব্রাঞ্চে): আইডি, নাম, মোবাইল, ইউজারনেম, IP
export default function Search() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [text, setText] = useState(params.get('q') || '')
  const q = (params.get('q') || '').trim()
  const { data, isFetching } = useQuery({
    queryKey: ['staff', 'search', q],
    enabled: q.length >= 2,
    queryFn: async () => (await api.get('/staff/customers', { params: { filter: { search: q } } })).data.data,
  })

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('staff.search')}
      </Typography.Title>
      <Input.Search
        size="large"
        allowClear
        autoFocus
        value={text}
        placeholder={t('staff.searchHint')}
        loading={isFetching}
        onChange={(e) => setText(e.target.value)}
        onSearch={(value) => setParams(value.trim() ? { q: value.trim() } : {}, { replace: true })}
      />
      <NidScanButton
        size="large"
        onFound={(nid) => {
          setText(nid)
          setParams({ q: nid }, { replace: true })
        }}
      />
      <Card style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
        {q.length < 2 ? (
          <Empty style={{ padding: 24 }} description={t('staff.searchHint')} />
        ) : (
          <RowList
            loading={isFetching && !data}
            items={data || []}
            empty={<Empty style={{ padding: 24 }} description={t('common.notFound')} />}
            onClick={(c) => navigate(`/staff/customers/${c.id}`)}
            render={(c) => (
              <>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <Space wrap size={6}>
                    <Typography.Text strong>{c.name}</Typography.Text>
                    <StatusTag status={c.status} />
                  </Space>
                  <div style={{ fontSize: 13, color: '#607D8B' }}>
                    {[c.code, c.mobile, c.area].filter(Boolean).join(' · ')}
                  </div>
                  {c.package && <div style={{ fontSize: 13 }}>{c.package}</div>}
                </div>
                <Balance value={c.balance} strong />
              </>
            )}
          />
        )}
      </Card>
    </>
  )
}
