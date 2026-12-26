import { App, Button, Space, Upload } from 'antd'
import { DeleteOutlined, UploadOutlined } from '@ant-design/icons'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import { imageUrl, uploadImage } from './images'

// ফর্মের ছবির ঘর; মান = ফাইলের নাম
export default function ImageField({ value, onChange }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [busy, setBusy] = useState(false)

  async function pick(file) {
    setBusy(true)
    try {
      onChange(await uploadImage(file))
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      {value && <img src={imageUrl(value)} alt="" style={{ display: 'block', maxWidth: '100%', maxHeight: 180, borderRadius: 6, marginBottom: 8 }} />}
      <Space>
        <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} beforeUpload={(file) => pick(file) && false}>
          <Button icon={<UploadOutlined />} loading={busy}>
            {t(value ? 'cms.changeImage' : 'cms.addImage')}
          </Button>
        </Upload>
        {value && <Button icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => onChange(null)} />}
      </Space>
    </>
  )
}
