import { Upload } from 'antd'
import { CameraOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { FILE_ACCEPT, MAX_FILES } from './constants'

// ছবি/PDF বাছাই (সর্বোচ্চ ৫টি) — এখনই আপলোড হয় না, ফর্ম জমার সময় ছোট করে পাঠানো হয়।
// Form.Item এর ভেতরে value/onChange দিয়ে চলে (value = antd এর fileList)।
export default function TicketUpload({ value = [], onChange }) {
  const { t } = useTranslation()
  return (
    <Upload
      listType="picture-card"
      multiple
      accept={FILE_ACCEPT}
      fileList={value}
      beforeUpload={() => false}
      onChange={({ fileList }) => onChange?.(fileList.slice(0, MAX_FILES))}
      showUploadList={{ showPreviewIcon: false }}
    >
      {value.length < MAX_FILES && (
        <div>
          <CameraOutlined style={{ fontSize: 20 }} />
          <div style={{ marginTop: 4, fontSize: 12 }}>{t('ticket.addFiles')}</div>
        </div>
      )}
    </Upload>
  )
}
