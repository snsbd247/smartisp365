import { useRef, useState } from 'react'
import { Button } from 'antd'
import { CameraOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { appendFiles } from '@/components/tickets/constants'
import { useAction } from '@/hooks/useAction'

// এক চাপে ছবি তোলা/বাছা, সাথে সাথে আপলোড
export default function PhotoAdd({ url, size = 'middle', block = false }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const input = useRef(null)
  const [busy, setBusy] = useState(false)

  async function upload(e) {
    const files = [...e.target.files]
    e.target.value = ''
    if (!files.length) return
    setBusy(true)
    const body = new FormData()
    await appendFiles(body, files)
    await run(() => api.post(url, body))
    setBusy(false)
  }

  return (
    <div style={{ marginTop: 8 }}>
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={upload} aria-label={t('field.addPhoto')} />
      <Button icon={<CameraOutlined />} loading={busy} size={size} block={block} onClick={() => input.current.click()}>
        {t('field.addPhoto')}
      </Button>
    </div>
  )
}
