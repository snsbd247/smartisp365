import { WifiOutlined } from '@ant-design/icons'
import { useCompany } from '@/hooks/useCompany'

// সাইডবারের মাথা: লোগো থাকলে শুধু লোগো; না থাকলে WiFi চিহ্ন ও কোম্পানির নাম (প্রথম শব্দ সাদা, বাকিটা সবুজ)
export default function PanelBrand({ collapsed }) {
  const { name, logo } = useCompany()
  const [first, ...rest] = (name ?? '').split(' ')
  return (
    <div className={`st-brand${collapsed ? ' st-brand-small' : ''}`} title={name}>
      {logo ? (
        <img src={logo} alt={name} />
      ) : (
        <>
          <WifiOutlined />
          {!collapsed && (
            <span>
              {first} <em>{rest.join(' ')}</em>
            </span>
          )}
        </>
      )}
    </div>
  )
}
