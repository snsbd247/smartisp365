import { useState } from 'react'
import { Alert, App, Button, Drawer, Space, Table, Typography, Upload } from 'antd'
import { DownloadOutlined, InboxOutlined } from '@ant-design/icons'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { download } from '@/utils/download'

// Excel থেকে কাস্টমার: আগে যাচাই (কিছু সংরক্ষণ হয় না), তারপর ঢোকানো
export default function ImportDrawer({ onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [file, setFile] = useState(null)
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(null) // { …, committed }

  async function send(selected, commit) {
    setBusy(true)
    try {
      const body = new FormData()
      body.append('file', selected)
      body.append('commit', commit ? 1 : 0)
      const res = await api.post('/studio/customers/import', body)
      setResult({ ...res.data.data, committed: commit })
      if (commit) {
        message.success(res.data.message)
        queryClient.invalidateQueries({ queryKey: ['studio'] })
      }
    } catch (e) {
      setResult(null)
      setFile(null)
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  function choose(selected) {
    setFile(selected)
    send(selected, false)
    return false // antd নিজে আপলোড করবে না
  }

  return (
    <Drawer
      open
      size={620}
      title={t('cust.import')}
      onClose={onClose}
      mask={{ closable: false }}
      closable={!busy}
      footer={
        <Space style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <Button disabled={busy} onClick={onClose}>
            {t(result?.committed ? 'common.close' : 'common.cancel')}
          </Button>
          {result && !result.committed && (
            <Button type="primary" loading={busy} disabled={!result.imported} onClick={() => send(file, true)}>
              {t('cust.importCommit', { n: result.imported })}
            </Button>
          )}
        </Space>
      }
    >
      <Space orientation="vertical" size={16} style={{ width: '100%' }}>
        <Typography.Text>{t('cust.importHelp')}</Typography.Text>
        <Button icon={<DownloadOutlined />} onClick={() => download('/studio/customers/import/template').catch((e) => message.error(apiErrorMessage(e)))}>
          {t('cust.importSample')}
        </Button>
        <Upload.Dragger accept=".xlsx,.csv" maxCount={1} showUploadList={false} disabled={busy} beforeUpload={choose}>
          <p>
            <InboxOutlined style={{ fontSize: 32 }} />
          </p>
          <p>{busy ? t('cust.importBusy') : file?.name || t('cust.importDrop')}</p>
        </Upload.Dragger>
        {result && (
          <>
            <Alert
              showIcon
              type={result.failed ? 'warning' : 'success'}
              title={t(result.committed ? 'cust.importDone' : 'cust.importChecked', { ok: result.imported, bad: result.failed })}
            />
            {result.errors.length > 0 && (
              <Table
                rowKey="row"
                size="small"
                pagination={{ pageSize: 20, showSizeChanger: false }}
                dataSource={result.errors}
                columns={[
                  { title: t('cust.importRow'), dataIndex: 'row', width: 60 },
                  { title: t('common.name'), dataIndex: 'name' },
                  { title: t('cust.importProblem'), dataIndex: 'message' },
                ]}
              />
            )}
          </>
        )}
      </Space>
    </Drawer>
  )
}
