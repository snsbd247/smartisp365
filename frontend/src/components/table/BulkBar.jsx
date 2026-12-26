import { useState } from 'react'
import { Alert, App, Button, Modal, Progress, Space } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'

const rowName = (r) => r.name ?? r.number ?? r.receipt_no ?? r.code ?? r.subject ?? `#${r.id}`

/**
 * বাছা সারির বার। actions = [{ key, label, icon, danger, … }] আর নিচের যেকোনো একটা:
 *   each(row)       : প্রতি সারির API কল; জিজ্ঞেস করে, অগ্রগতি দেখায়, যেগুলো হয়নি তার কারণ দেখায়
 *   open(rows, done): নিজের জানালা খোলে; কাজ শেষে done() দিলে বাছাই মুছে যায়
 * when(row) = এই কাজ কোন সারির জন্য চলে (যেমন চালু থাকলেই বন্ধ করা যায়); help = জিজ্ঞেস করার সময়ের লেখা
 */
export default function BulkBar({ rows, total, onAll, loadingAll, onClear, actions }) {
  const { t } = useTranslation()
  const { modal } = App.useApp()
  const queryClient = useQueryClient()
  const [job, setJob] = useState(null) // { label, total, done, failed: [], ended }

  async function start(action, list) {
    const failed = []
    let done = 0
    let next = 0
    setJob({ label: action.label, total: list.length, done, failed, ended: false })
    // একসাথে ৩টা করে, যাতে সার্ভারে চাপ না পড়ে
    const worker = async () => {
      while (next < list.length) {
        const row = list[next++]
        try {
          await action.each(row)
        } catch (e) {
          failed.push({ id: row.id, name: rowName(row), why: apiErrorMessage(e) })
        }
        done += 1
        setJob((j) => ({ ...j, done, failed: [...failed] }))
      }
    }
    await Promise.all([worker(), worker(), worker()])
    queryClient.invalidateQueries()
    setJob((j) => ({ ...j, ended: true }))
  }

  function press(action, list) {
    if (action.open) return action.open(list, onClear)
    modal.confirm({
      title: t('list.bulkAsk', { action: action.label, n: list.length }),
      content: action.help,
      okText: action.label,
      okButtonProps: { danger: action.danger },
      cancelText: t('common.cancel'),
      onOk: () => void start(action, list),
    })
  }

  const close = () => {
    setJob(null)
    onClear()
  }

  return (
    <>
      <Alert
        type="info"
        style={{ marginBottom: 12 }}
        title={
          <Space wrap size={[8, 8]}>
            <strong>{t('list.picked', { n: rows.length })}</strong>
            {total > rows.length && (
              <Button size="small" type="link" loading={loadingAll} onClick={onAll}>
                {t('list.pickAll', { n: total })}
              </Button>
            )}
            {actions.map((a) => {
              const list = a.when ? rows.filter(a.when) : rows
              return (
                <Button key={a.key} size="small" icon={a.icon} danger={a.danger} disabled={!list.length} onClick={() => press(a, list)}>
                  {a.label}
                  {list.length < rows.length && list.length > 0 ? ` (${list.length})` : ''}
                </Button>
              )
            })}
            <Button size="small" type="text" onClick={onClear}>
              {t('list.unpick')}
            </Button>
          </Space>
        }
      />
      {job && (
        <Modal open title={job.label} closable={job.ended} mask={{ closable: false }} onCancel={close} footer={<Button type="primary" disabled={!job.ended} onClick={close}>{t('common.close')}</Button>}>
          <Progress percent={Math.round((job.done / job.total) * 100)} status={job.ended ? (job.failed.length ? 'exception' : 'success') : 'active'} />
          <p>{t('list.bulkDone', { done: job.done - job.failed.length, total: job.total })}</p>
          {job.failed.length > 0 && (
            <div style={{ maxHeight: 260, overflow: 'auto' }}>
              <strong>{t('list.bulkFailed', { n: job.failed.length })}</strong>
              <ul style={{ paddingInlineStart: 20, margin: '4px 0 0' }}>
                {job.failed.map((f) => (
                  <li key={f.id}>
                    {f.name}: {f.why}
                  </li>
                ))}
              </ul>
            </div>
          )}
        </Modal>
      )}
    </>
  )
}
