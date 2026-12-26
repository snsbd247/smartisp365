import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Badge, Button, Empty, Popover, Spin, Typography, theme } from 'antd'
import { AuditOutlined, BellOutlined, CalendarOutlined, CustomerServiceOutlined, MessageOutlined, SwapOutlined, ToolOutlined, UserAddOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from './DateText'

const PAGE = 15

function KindIcon({ kind }) {
  if (kind?.startsWith('ticket')) return <CustomerServiceOutlined />
  if (kind === 'work_order') return <ToolOutlined />
  if (kind === 'connection_request') return <UserAddOutlined />
  if (kind === 'service_request') return <SwapOutlined />
  if (kind?.startsWith('approval')) return <AuditOutlined />
  if (kind?.startsWith('leave')) return <CalendarOutlined />
  if (kind?.startsWith('sms') || kind === 'contact_message') return <MessageOutlined />
  return <BellOutlined />
}

// নিজের নোটিফিকেশন (টিকেট দেওয়া হলো, উত্তর এলো, অনুমোদন, বাল্ক SMS শেষ) — Studio, স্টাফ, রিসেলার।
// light = রঙিন হেডারে (স্টাফ অ্যাপ) সাদা আইকন
export default function NotificationBell({ light = false }) {
  const { t } = useTranslation()
  const { base } = useAuth()
  const { token } = theme.useToken()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(false)
  const [size, setSize] = useState(PAGE)
  const key = [base, 'notifications']
  const { data, isFetching } = useQuery({
    queryKey: [...key, size],
    queryFn: async () => (await api.get(`${base}/notifications`, { params: { per_page: size } })).data,
    refetchInterval: 60_000,
    placeholderData: (previous) => previous,
  })
  const items = data?.data ?? []
  const unread = data?.meta?.unread ?? 0
  const more = (data?.meta?.total ?? 0) > items.length && size < 50

  async function markRead(id) {
    await api.post(`${base}/notifications/read`, id ? { id } : {}).catch(() => {})
    queryClient.invalidateQueries({ queryKey: key })
  }

  function onClick(n) {
    if (!n.read_at) markRead(n.id)
    if (n.link) {
      setOpen(false)
      navigate(n.link)
    }
  }

  return (
    <Popover
      trigger="click"
      placement="bottomRight"
      // মোবাইলে বেল ডান কিনারায় না থাকলে পপওভার বাঁ দিকে কেটে যায় — তাই স্ক্রিনের ভেতরে সরিয়ে আনা
      autoAdjustOverflow={{ shiftX: true }}
      open={open}
      onOpenChange={setOpen}
      title={
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
          {t('notif.title')}
          {unread > 0 && (
            <Button type="link" size="small" onClick={() => markRead(null)} style={{ paddingInline: 0 }}>
              {t('notif.readAll')}
            </Button>
          )}
        </div>
      }
      content={
        <div style={{ width: 'min(360px, calc(100vw - 48px))', maxHeight: 420, overflowY: 'auto' }}>
          {!items.length ? (
            isFetching ? <Spin style={{ display: 'block', margin: 16 }} /> : <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('notif.empty')} />
          ) : (
            items.map((n) => (
              <div
                key={n.id}
                role="button"
                tabIndex={0}
                onClick={() => onClick(n)}
                onKeyDown={(e) => e.key === 'Enter' && onClick(n)}
                style={{
                  display: 'flex',
                  gap: 10,
                  padding: '8px 6px',
                  borderRadius: 6,
                  cursor: n.link || !n.read_at ? 'pointer' : 'default',
                  background: n.read_at ? undefined : token.colorPrimaryBg,
                  marginBottom: 2,
                }}
              >
                <span style={{ color: token.colorPrimary, marginTop: 2 }}>
                  <KindIcon kind={n.kind} />
                </span>
                <div style={{ minWidth: 0, flex: 1 }}>
                  <Typography.Text strong={!n.read_at} style={{ display: 'block' }}>
                    {n.title}
                  </Typography.Text>
                  {n.body && (
                    <Typography.Paragraph type="secondary" ellipsis={{ rows: 2 }} style={{ margin: 0, fontSize: 13 }}>
                      {n.body}
                    </Typography.Paragraph>
                  )}
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                    <DateText value={n.created_at} />
                  </Typography.Text>
                </div>
              </div>
            ))
          )}
          {more && (
            <Button type="link" block loading={isFetching} onClick={() => setSize((s) => Math.min(50, s + PAGE))}>
              {t('notif.more')}
            </Button>
          )}
        </div>
      }
    >
      <Badge count={unread} size="small" offset={[-6, 6]}>
        <Button
          type="text"
          icon={<BellOutlined style={{ fontSize: 18 }} />}
          aria-label={t('notif.title')}
          style={light ? { color: '#fff' } : undefined}
        />
      </Badge>
    </Popover>
  )
}
