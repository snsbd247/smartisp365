import { Card, Typography, theme } from 'antd'
import { NotificationOutlined, SoundOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import DateText from './DateText'

// অফিসের স্ক্রল নোটিশ (উপরে এক লাইনে চলতে থাকে)
export function Marquee({ items }) {
  const { token } = theme.useToken()
  if (!items?.length) return null
  return (
    <div
      style={{
        display: 'flex',
        alignItems: 'center',
        gap: 8,
        padding: '6px 10px',
        marginBottom: 12,
        borderRadius: 8,
        background: token.colorWarningBg,
        border: `1px solid ${token.colorWarningBorder}`,
      }}
    >
      <SoundOutlined style={{ color: token.colorWarning, flex: 'none' }} />
      <div className="notice-marquee" style={{ flex: 1 }}>
        <span>{items.join('   •   ')}</span>
      </div>
    </div>
  )
}

// অফিসের নোটিশ (শিরোনাম, বিস্তারিত, তারিখ) — কাস্টমার পোর্টাল ও রিসেলার প্যানেল
export default function NoticeBoard({ notices, style }) {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  if (!notices?.length) return null
  return (
    <Card
      title={
        <span>
          <NotificationOutlined style={{ color: token.colorPrimary, marginInlineEnd: 8 }} />
          {t('notice.title')}
        </span>
      }
      style={style}
      styles={{ body: { padding: '4px 16px' } }}
    >
      {notices.map((n, i) => (
        <div key={n.id} style={{ padding: '10px 0', borderTop: i ? `1px solid ${token.colorBorderSecondary}` : undefined }}>
          <Typography.Text strong>{n.title}</Typography.Text>
          {n.body && <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', marginTop: 2 }}>{n.body}</div>}
          <Typography.Text type="secondary" style={{ display: 'block', fontSize: 12, marginTop: 2 }}>
            <DateText value={n.at} withTime={false} />
          </Typography.Text>
        </div>
      ))}
    </Card>
  )
}
