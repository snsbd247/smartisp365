import { Alert, Button, Input, Select, Tag } from 'antd'
import { UndoOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'

// সেটিংস → রিসাইকেল বিন: মোছা জিনিস ৯০ দিন পর্যন্ত ফেরত আনা যায়। যে যা মুছতে পারে সে শুধু তাই দেখে।
export default function Trash() {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [filters, setFilters, view] = useFilters('trash')
  const { data: types } = useQuery({ queryKey: ['studio', 'trash', 'types'], queryFn: async () => (await api.get('/studio/trash', { params: { per_page: 1 } })).data.meta.types })
  const typeName = (type) => t(`trash.types.${type}`, type)

  const ask = (r) =>
    confirm({ title: t('trash.restoreAsk', { name: r.label }), danger: false, okText: t('trash.restore'), request: () => api.post(`/studio/trash/${r.id}/restore`) })

  return (
    <>
      <PageHeader title={t('menu.trash')} />
      <Alert type="info" showIcon title={t('trash.help')} style={{ marginBottom: 16 }} />
      <DataTable
        url="/studio/trash"
        queryKey={['studio', 'trash']}
        filters={filters}
        view={view}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('common.name')} style={{ width: 260 }} defaultValue={filters.search} onSearch={(v) => setFilters((f) => ({ ...f, search: v.trim() }))} />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              style={{ width: 200 }}
              placeholder={t('common.type')}
              value={filters.type}
              onChange={(type) => setFilters((f) => ({ ...f, type }))}
              options={types?.map((value) => ({ value, label: typeName(value) }))}
            />
          </>
        }
        bulk={[{ key: 'restore', label: t('trash.restore'), icon: <UndoOutlined />, each: (r) => api.post(`/studio/trash/${r.id}/restore`) }]}
        columns={[
          { title: t('common.name'), dataIndex: 'label', render: (v) => <strong>{v}</strong> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{typeName(v)}</Tag> },
          { title: t('trash.by'), dataIndex: 'by', render: (v) => v || '—' },
          { title: t('trash.at'), dataIndex: 'deleted_at', render: (v) => <DateText value={v} /> },
          { title: t('trash.until'), dataIndex: 'until', render: (v) => <DateText value={v} withTime={false} /> },
          actionsColumn(t, (r) => (
            <RowActions remove={{ title: t('trash.foreverAsk', { name: r.label }), forever: true, request: () => api.delete(`/studio/trash/${r.id}`) }}>
              <Button size="small" icon={<UndoOutlined />} onClick={() => ask(r)}>
                {t('trash.restore')}
              </Button>
            </RowActions>
          )),
        ]}
      />
    </>
  )
}
