import { useRef, useState } from 'react'
import { App, Button, Input, Segmented, Skeleton, Space, Upload } from 'antd'
import { BoldOutlined, LinkOutlined, OrderedListOutlined, PictureOutlined, UnorderedListOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import SiteContent from '@/components/site/SiteContent'
import { uploadImage } from './images'

function Preview({ body }) {
  const { data } = useQuery({ queryKey: ['cms', 'preview', body], queryFn: async () => (await api.post('/studio/cms/preview', { body })).data.data.html, staleTime: Infinity, gcTime: 0 })
  return <div style={{ minHeight: 280, border: '1px solid rgba(128,128,128,.3)', borderRadius: 6, padding: 12 }}>{data === undefined ? <Skeleton active /> : <SiteContent html={data} />}</div>
}

// লেখার ঘর: বোতাম চাপলে বাছা অংশে শিরোনাম, মোটা, তালিকা, লিংক বা ছবি বসে; "দেখুন" এ সাইটে যেমন দেখাবে
export default function MarkdownField({ value = '', onChange }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const box = useRef(null)
  const [view, setView] = useState('write')
  const [busy, setBusy] = useState(false)
  const text = value ?? ''

  function insert(make) {
    const el = box.current.resizableTextArea.textArea
    const [from, to] = [el.selectionStart, el.selectionEnd]
    const next = make(text.slice(from, to))
    onChange(text.slice(0, from) + next + text.slice(to))
    requestAnimationFrame(() => {
      el.focus()
      el.setSelectionRange(from + next.length, from + next.length)
    })
  }
  // তালিকা ও শিরোনাম নতুন লাইনে শুরু হতে হয়
  const lines = (prefix) => insert((s) => `\n\n${(s || t('cms.sample')).split('\n').map((l, i) => prefix(i) + l).join('\n')}\n`)

  async function addImage(file) {
    setBusy(true)
    try {
      const name = await uploadImage(file)
      insert((s) => `\n\n![${s}](cms:${name})\n`)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Space wrap style={{ marginBottom: 8 }}>
        <Segmented value={view} onChange={setView} options={['write', 'preview'].map((v) => ({ value: v, label: t(`cms.${v}`) }))} />
        {view === 'write' && (
          <>
            <Button onClick={() => lines(() => '## ')}>{t('cms.heading')}</Button>
            <Button icon={<BoldOutlined />} aria-label={t('cms.bold')} title={t('cms.bold')} onClick={() => insert((s) => `**${s || t('cms.sample')}**`)} />
            <Button icon={<UnorderedListOutlined />} aria-label={t('cms.list')} title={t('cms.list')} onClick={() => lines(() => '- ')} />
            <Button icon={<OrderedListOutlined />} aria-label={t('cms.numbers')} title={t('cms.numbers')} onClick={() => lines((i) => `${i + 1}. `)} />
            <Button icon={<LinkOutlined />} aria-label={t('cms.link')} title={t('cms.link')} onClick={() => insert((s) => `[${s || t('cms.sample')}](https://)`)} />
            <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} beforeUpload={(file) => addImage(file) && false}>
              <Button icon={<PictureOutlined />} loading={busy} aria-label={t('cms.addImage')} title={t('cms.addImage')} />
            </Upload>
          </>
        )}
      </Space>
      {view === 'write' ? <Input.TextArea ref={box} value={text} onChange={(e) => onChange(e.target.value)} rows={16} maxLength={100000} /> : <Preview body={text} />}
    </>
  )
}
