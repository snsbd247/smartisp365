import { useRef } from 'react'
import { Input, Select, Space, Tag, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { smsInfo } from '@/utils/sms'

// SMS লেখার বাক্স: {চলক} বসানোর বাটন, নিজের টেমপ্লেট থেকে বাছাই, কয় অক্ষর/কয় ভাগ।
// Form.Item এর ভেতরে value/onChange দিয়ে চলে। vars = যে চলক বসানো যাবে; templates = true হলে নিজের টেমপ্লেট বাছাই
export default function SmsComposer({ value = '', onChange, vars = [], templates = false, rows = 5 }) {
  const { t } = useTranslation()
  const ref = useRef(null)
  const info = smsInfo(value)
  const { data: list } = useQuery({
    queryKey: ['studio', 'sms-templates'],
    queryFn: async () => (await api.get('/studio/sms/templates')).data.data,
    enabled: templates,
    staleTime: 60_000,
  })
  const custom = (list ?? []).filter((tpl) => !tpl.key && tpl.is_active)

  // কার্সর যেখানে সেখানে {চলক} বসে
  function insert(text) {
    const el = ref.current?.resizableTextArea?.textArea
    const start = el?.selectionStart ?? value.length
    const end = el?.selectionEnd ?? value.length
    onChange?.(value.slice(0, start) + text + value.slice(end))
    if (el) {
      requestAnimationFrame(() => {
        el.focus()
        el.setSelectionRange(start + text.length, start + text.length)
      })
    }
  }

  return (
    <div>
      {templates && custom.length > 0 && (
        <Select
          placeholder={t('sms.pickTemplate')}
          style={{ width: '100%', marginBottom: 8 }}
          value={null}
          onChange={(id) => onChange?.(custom.find((tpl) => tpl.id === id)?.body ?? value)}
          options={custom.map((tpl) => ({ value: tpl.id, label: tpl.name }))}
        />
      )}
      <Input.TextArea ref={ref} rows={rows} maxLength={1000} value={value} onChange={(e) => onChange?.(e.target.value)} placeholder={t('sms.bodyHint')} />
      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', gap: 8, marginTop: 6 }}>
        <Space size={[4, 4]} wrap>
          {vars.map((v) => (
            <Tag key={v} style={{ cursor: 'pointer', marginInlineEnd: 0 }} onClick={() => insert(`{${v}}`)} title={`{${v}}`}>
              + {t(`sms.vars.${v}`, v)}
            </Tag>
          ))}
        </Space>
        <Typography.Text type={info.parts > 1 ? 'warning' : 'secondary'} style={{ fontSize: 12, whiteSpace: 'nowrap' }}>
          {t('sms.counter', { n: info.length, parts: info.parts })} · {t(info.unicode ? 'sms.unicode' : 'sms.gsm')}
        </Typography.Text>
      </div>
    </div>
  )
}
