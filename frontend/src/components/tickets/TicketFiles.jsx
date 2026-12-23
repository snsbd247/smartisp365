import { useEffect, useState } from 'react'
import { Button, Image, Modal, Result, Skeleton, theme } from 'antd'
import { DownloadOutlined, FilePdfOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'

const isImage = (file) => file.mime?.startsWith('image/')

// লগিন লাগে বলে ফাইল axios দিয়ে blob হিসেবে আনা হয়; ফাইল বদলায় না, তাই একবারই আনা
function useBlobUrl(url) {
  const [src, setSrc] = useState(null)
  useEffect(() => {
    let alive = true
    let made = null
    api
      .get(url, { responseType: 'blob' })
      .then((res) => {
        made = URL.createObjectURL(res.data)
        if (alive) setSrc(made)
        else URL.revokeObjectURL(made)
      })
      .catch(() => alive && setSrc(false))
    return () => {
      alive = false
      if (made) URL.revokeObjectURL(made)
    }
  }, [url])
  return src
}

function Thumb({ file, base }) {
  const { token } = theme.useToken()
  const src = useBlobUrl(`${base}/${file.id}`)
  const box = { width: 72, height: 72, borderRadius: 6, border: `1px solid ${token.colorBorderSecondary}` }
  if (!src) return <div style={{ ...box, background: token.colorFillTertiary }} title={file.name} />
  return <Image src={src} alt={file.name} width={72} height={72} style={{ objectFit: 'cover', borderRadius: 6 }} />
}

function PdfModal({ file, base, onClose }) {
  const { t } = useTranslation()
  const src = useBlobUrl(`${base}/${file.id}`)
  return (
    <Modal
      open
      title={file.name}
      width={820}
      onCancel={onClose}
      footer={
        src && (
          <Button icon={<DownloadOutlined />} href={src} download={file.name}>
            {t('ticket.download')}
          </Button>
        )
      }
    >
      {src === false ? (
        <Result status="warning" title={t('ticket.fileError')} />
      ) : !src ? (
        <Skeleton active />
      ) : (
        <iframe title={file.name} src={src} style={{ width: '100%', height: '70vh', border: 0 }} />
      )}
    </Modal>
  )
}

// টিকেট/মন্তব্যের ছবি (ক্লিকে বড় করে দেখা) ও PDF। base = '/studio/ticket-files' | '/staff/…' | '/reseller/…'
export default function TicketFiles({ files, base }) {
  const [pdf, setPdf] = useState(null)
  if (!files?.length) return null
  return (
    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginTop: 8 }}>
      <Image.PreviewGroup>
        {files.filter(isImage).map((f) => (
          <Thumb key={f.id} file={f} base={base} />
        ))}
      </Image.PreviewGroup>
      {files
        .filter((f) => !isImage(f))
        .map((f) => (
          <Button key={f.id} icon={<FilePdfOutlined />} onClick={() => setPdf(f)}>
            {f.name}
          </Button>
        ))}
      {pdf && <PdfModal file={pdf} base={base} onClose={() => setPdf(null)} />}
    </div>
  )
}
