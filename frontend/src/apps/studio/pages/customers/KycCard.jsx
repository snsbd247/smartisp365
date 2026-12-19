import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Card, Empty, Modal, Result, Select, Skeleton, Space, Typography, Upload } from 'antd'
import { CheckOutlined, CloseOutlined, DeleteOutlined, EyeOutlined, UploadOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { formatBytes } from '@/utils/formatBytes'
import { DOCUMENT_TYPES } from './constants'

// প্রোফাইলের KYC অংশ: NID, কাগজপত্র, যাচাই
export default function KycCard({ customer }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run, confirm } = useAction()
  const [nid, setNid] = useState(null)
  const [type, setType] = useState('nid_front')
  const [busy, setBusy] = useState(false)
  const [viewing, setViewing] = useState(null)
  const manage = can('kyc.manage')

  async function upload(file) {
    setBusy(true)
    const body = new FormData()
    body.append('type', type)
    body.append('file', file)
    await run(() => api.post(`/studio/customers/${customer.id}/documents`, body))
    setBusy(false)
  }

  async function showNid() {
    const res = await run(() => api.get(`/studio/customers/${customer.id}/nid`))
    if (res) setNid(res.data.data.nid_number)
  }

  const setStatus = (kyc_status) => run(() => api.put(`/studio/customers/${customer.id}/kyc`, { kyc_status }))

  return (
    <Card
      title={
        <Space>
          {t('cust.kyc')}
          <StatusTag status={customer.kyc_status} label={t(`cust.kycStatus.${customer.kyc_status}`)} />
        </Space>
      }
    >
      <Space orientation="vertical" size={16} style={{ width: '100%' }}>
        <Space>
          {t('cust.nid')}: <strong>{nid || customer.nid_masked || '—'}</strong>
          {customer.nid_masked && !nid && (
            <Button size="small" type="text" icon={<EyeOutlined />} onClick={showNid}>
              {t('cust.show')}
            </Button>
          )}
        </Space>
        {customer.nid_used_by.length > 0 && (
          <Alert
            type="warning"
            showIcon
            title={t('cust.nidAlsoUsed')}
            description={customer.nid_used_by.map((c) => (
              <div key={c.id}>
                <Link to={`/studio/customers/${c.id}`}>
                  {c.code} — {c.name}
                </Link>
              </div>
            ))}
          />
        )}
        {customer.documents.length === 0 && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('cust.noDocuments')} />}
        {customer.documents.map((doc) => (
          <div key={doc.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
            <div style={{ flex: 1, minWidth: 0 }}>
              <Button type="link" style={{ padding: 0 }} onClick={() => setViewing(doc)}>
                {t(`cust.documentTypes.${doc.type}`)}
              </Button>
              <Typography.Text type="secondary" ellipsis style={{ display: 'block', fontSize: 12 }}>
                {doc.name} · {formatBytes(doc.size)}
              </Typography.Text>
            </div>
            {manage && (
              <Button
                type="text"
                danger
                icon={<DeleteOutlined />}
                aria-label={t('common.delete')}
                onClick={() => confirm({ title: t('cust.deleteDocument'), content: doc.name, okText: t('common.delete'), request: () => api.delete(`/studio/documents/${doc.id}`) })}
              />
            )}
          </div>
        ))}
        {manage && (
          <>
            <Space wrap>
              <Select value={type} onChange={setType} style={{ width: 170 }} options={DOCUMENT_TYPES.map((value) => ({ value, label: t(`cust.documentTypes.${value}`) }))} />
              <Upload
                accept="image/jpeg,image/png,image/webp,application/pdf"
                showUploadList={false}
                beforeUpload={(file) => {
                  upload(file)
                  return false
                }}
              >
                <Button icon={<UploadOutlined />} loading={busy}>
                  {t('cust.uploadDocument')}
                </Button>
              </Upload>
            </Space>
            <Typography.Text type="secondary">{t('cust.documentHelp')}</Typography.Text>
            <Space wrap>
              {customer.kyc_status !== 'verified' && (
                <Button type="primary" icon={<CheckOutlined />} onClick={() => setStatus('verified')}>
                  {t('cust.kycVerify')}
                </Button>
              )}
              {customer.kyc_status === 'pending' && (
                <Button danger icon={<CloseOutlined />} onClick={() => setStatus('rejected')}>
                  {t('cust.kycReject')}
                </Button>
              )}
              {customer.kyc_status === 'verified' && <Button onClick={() => setStatus('pending')}>{t('cust.kycReset')}</Button>}
            </Space>
          </>
        )}
      </Space>
      {viewing && <DocumentModal doc={viewing} onClose={() => setViewing(null)} />}
    </Card>
  )
}

function DocumentModal({ doc, onClose }) {
  const { t } = useTranslation()
  // gcTime 0: NID এর ছবি মেমোরিতে জমিয়ে রাখা হয় না
  const { data, error } = useQuery({
    queryKey: ['studio-document', doc.id],
    gcTime: 0,
    queryFn: async () => URL.createObjectURL((await api.get(`/studio/documents/${doc.id}`, { responseType: 'blob' })).data),
  })

  function close() {
    if (data) URL.revokeObjectURL(data)
    onClose()
  }

  return (
    <Modal open title={t(`cust.documentTypes.${doc.type}`)} footer={null} width={820} onCancel={close}>
      {error ? (
        <Result status="warning" title={apiErrorMessage(error)} />
      ) : !data ? (
        <Skeleton active />
      ) : doc.mime === 'application/pdf' ? (
        <iframe title={doc.name} src={data} style={{ width: '100%', height: '70vh', border: 0 }} />
      ) : (
        <img src={data} alt={doc.name} style={{ display: 'block', maxWidth: '100%', maxHeight: '75vh', margin: '0 auto' }} />
      )}
    </Modal>
  )
}
