import { useState } from 'react'
import { App, Avatar, Button, Space, Upload } from 'antd'
import { CameraOutlined, DeleteOutlined, UserOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAction } from '@/hooks/useAction'
import { useBlobUrl } from '@/hooks/useBlobUrl'
import { compressImage } from '@/utils/compressImage'
import { photoUrl } from './photoUrl'

function Loaded({ employee, size }) {
  const src = useBlobUrl(photoUrl(employee))
  return <Avatar shape="square" size={size} src={src || undefined} icon={<UserOutlined />} />
}

export function EmployeeAvatar({ employee, size = 36 }) {
  return employee.photo ? <Loaded key={employee.photo} employee={employee} size={size} /> : <Avatar shape="square" size={size} icon={<UserOutlined />} />
}

// কর্মচারীর পাতায় ছবি দেওয়া, বদলানো ও মোছা
export default function EmployeePhoto({ employee, manage }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { run, confirm } = useAction()
  const [busy, setBusy] = useState(false)
  const url = `/studio/hrm/employees/${employee.id}/photo`

  async function upload(file) {
    setBusy(true)
    const body = new FormData()
    body.append('photo', await compressImage(file, 800, 0.85))
    await run(() => api.post(url, body))
    setBusy(false)
  }

  return (
    <Space size={16} style={{ marginBottom: 16 }}>
      <EmployeeAvatar employee={employee} size={88} />
      {manage && (
        <Space wrap>
          <Upload
            accept="image/jpeg,image/png,image/webp"
            showUploadList={false}
            beforeUpload={(file) => {
              if (/^image\/(jpeg|png|webp)$/.test(file.type)) void upload(file)
              else message.error(t('hr.photoType'))
              return false
            }}
          >
            <Button icon={<CameraOutlined />} loading={busy}>{t(employee.photo ? 'hr.changePhoto' : 'hr.addPhoto')}</Button>
          </Upload>
          {employee.photo && (
            <Button danger type="text" icon={<DeleteOutlined />} aria-label={t('hr.removePhoto')} onClick={() => confirm({ title: t('hr.removePhoto'), okText: t('common.delete'), request: () => api.delete(url) })} />
          )}
        </Space>
      )}
    </Space>
  )
}
