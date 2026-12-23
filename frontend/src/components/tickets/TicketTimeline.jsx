import { Empty, Tag, Typography, theme } from 'antd'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import TicketFiles from './TicketFiles'

const DOT = { open: 'colorWarning', in_progress: 'colorInfo', resolved: 'colorSuccess', closed: 'colorTextQuaternary' }

function eventText(e, t) {
  switch (e.type) {
    case 'created':
      return t('ticket.ev.created', { source: t(`ticket.sources.${e.new}`, e.new ?? '') })
    case 'assigned':
      return e.new ? t('ticket.ev.assigned', { name: e.new }) : t('ticket.ev.unassigned')
    case 'status':
      return t('ticket.ev.status', { from: t(`status.${e.old}`, e.old ?? ''), to: t(`status.${e.new}`, e.new ?? '') })
    case 'priority':
      return t('ticket.ev.priority', { from: t(`ticket.priorities.${e.old}`, e.old ?? ''), to: t(`ticket.priorities.${e.new}`, e.new ?? '') })
    case 'category':
      return t('ticket.ev.category', { from: e.old || '—', to: e.new || '—' })
    case 'sla_breached':
      return t('ticket.ev.sla_breached')
    case 'rated':
      return t('ticket.ev.rated', { n: e.new })
    default:
      return e.type
  }
}

// কে করেছে: ইউজার, কাস্টমার, না হলে সিস্টেম (নিজে বন্ধ, সময় পার)
function By({ by }) {
  const { t } = useTranslation()
  return by?.name ?? t('ticket.system')
}

// টিকেটের ইতিহাস: ঘটনা (খোলা, দায়িত্ব, অবস্থা …) ছোট লাইনে, মন্তব্য বাক্সে — পুরোনো আগে
export default function TicketTimeline({ items, fileBase }) {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  if (!items?.length) return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      {items.map((item) =>
        item.kind === 'comment' ? (
          <div
            key={item.key}
            style={{
              padding: '10px 12px',
              borderRadius: 8,
              background: item.internal ? token.colorWarningBg : token.colorFillQuaternary,
              border: `1px solid ${item.internal ? token.colorWarningBorder : token.colorBorderSecondary}`,
            }}
          >
            <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 6, fontSize: 12 }}>
              <Typography.Text strong>
                <By by={item.by} />
              </Typography.Text>
              {item.by?.type === 'customer' && <Tag style={{ marginInlineEnd: 0 }}>{t('ticket.customerTag')}</Tag>}
              {item.internal && (
                <Tag color="warning" style={{ marginInlineEnd: 0 }}>
                  {t('ticket.internalTag')}
                </Tag>
              )}
              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                <DateText value={item.at} />
              </Typography.Text>
            </div>
            {item.body && <div style={{ whiteSpace: 'pre-wrap', marginTop: 4, overflowWrap: 'anywhere' }}>{item.body}</div>}
            <TicketFiles files={item.files} base={fileBase} />
          </div>
        ) : (
          <div key={item.key} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', paddingInline: 4 }}>
            <span
              style={{
                width: 8,
                height: 8,
                borderRadius: '50%',
                marginTop: 7,
                flex: 'none',
                background: token[item.type === 'status' ? DOT[item.new] : item.type === 'sla_breached' ? 'colorError' : 'colorPrimary'] ?? token.colorPrimary,
              }}
            />
            <div style={{ minWidth: 0 }}>
              <div>
                {eventText(item, t)}
                <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                  {' — '}
                  <By by={item.by} /> · <DateText value={item.at} />
                </Typography.Text>
              </div>
              {item.note && (
                <Typography.Text type="secondary" style={{ whiteSpace: 'pre-wrap', display: 'block' }}>
                  {item.note}
                </Typography.Text>
              )}
            </div>
          </div>
        ),
      )}
    </div>
  )
}
