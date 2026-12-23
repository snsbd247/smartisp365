import { Descriptions, Modal, Result, Skeleton, Table, Tag } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import { Sub } from './shared'
import { amount } from './utils'

// এন্ট্রির ডেবিট-ক্রেডিট লাইন (জার্নালের তালিকা ও রিপোর্ট থেকে খোলা)
export function EntryLines({ lines }) {
  const { t } = useTranslation()
  return (
    <Table
      rowKey="_i"
      size="small"
      pagination={false}
      dataSource={lines.map((l, i) => ({ ...l, _i: i }))}
      scroll={{ x: 'max-content' }}
      columns={[
        { title: t('acc.code'), dataIndex: 'code', width: 70 },
        { title: t('acc.category'), dataIndex: 'account', render: (v, l) => <>{v}<Sub>{l.party}</Sub></> },
        { title: t('acc.debit'), dataIndex: 'debit', align: 'right', render: amount },
        { title: t('acc.credit'), dataIndex: 'credit', align: 'right', render: amount },
      ]}
    />
  )
}

export function EntryModal({ id, onClose }) {
  const { t } = useTranslation()
  const { data: e, error } = useQuery({ queryKey: ['studio', 'journal-entry', id], queryFn: async () => (await api.get(`/studio/accounts/journal/${id}`)).data.data })
  return (
    <Modal open width={680} title={e?.entry_no ?? t('acc.entry')} footer={null} onCancel={onClose}>
      {error && <Result status="warning" title={apiErrorMessage(error)} />}
      {!e && !error && <Skeleton active />}
      {e && (
        <>
          <Descriptions
            size="small"
            column={{ xs: 1, sm: 2 }}
            style={{ marginBottom: 12 }}
            items={[
              { key: 'd', label: t('inv.date'), children: <DateText value={e.date} withTime={false} /> },
              { key: 't', label: t('common.type'), children: <Tag>{t(`acc.entryTypes.${e.type}`, e.type)}</Tag> },
              { key: 'n', label: t('bill.description'), children: e.narration, span: 'filled' },
              { key: 'b', label: t('acc.preparedBy'), children: <div>{e.by || t('acc.auto')}<Sub><DateText value={e.created_at} /></Sub></div>, span: 'filled' },
            ]}
          />
          <EntryLines lines={e.lines} />
        </>
      )}
    </Modal>
  )
}
