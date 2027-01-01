import { useEffect, useRef, useState } from 'react'
import { App, Button, Modal, Typography } from 'antd'
import { ScanOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { canScanNid, nidFromText } from '@/utils/nid'

// স্মার্ট এনআইডি কার্ডের QR/বারকোড থেকে নম্বর তুলে আনা — ব্রাউজারের নিজের BarcodeDetector দিয়ে,
// কোনো বাইরের সার্ভিস বা লাইব্রেরি ছাড়া। ছবি কোথাও যায় না, ফোনেই থাকে।
// যে ব্রাউজারে BarcodeDetector নেই (iOS Safari, ফায়ারফক্স) সেখানে বাটন দেখায় না — হাতে টাইপ করা চলবে।
const FORMATS = ['qr_code', 'pdf417', 'code_128', 'data_matrix']

export default function NidScanButton({ onFound, size, type = 'default' }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [open, setOpen] = useState(false)
  const videoRef = useRef(null)
  const streamRef = useRef(null)

  useEffect(() => {
    if (!open) return
    let stopped = false
    let timer
    const stop = () => {
      stopped = true
      clearTimeout(timer)
      streamRef.current?.getTracks().forEach((track) => track.stop())
      streamRef.current = null
    }
    ;(async () => {
      try {
        const detector = new window.BarcodeDetector({ formats: FORMATS })
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
        if (stopped) return stream.getTracks().forEach((track) => track.stop())
        streamRef.current = stream
        if (videoRef.current) {
          videoRef.current.srcObject = stream
          await videoRef.current.play().catch(() => {})
        }
        const tick = async () => {
          if (stopped || !videoRef.current) return
          try {
            const codes = await detector.detect(videoRef.current)
            const nid = codes.map((c) => nidFromText(c.rawValue)).find(Boolean)
            if (nid) {
              stop()
              setOpen(false)
              onFound(nid)
              return
            }
          } catch {
            // ফ্রেম পড়া যায়নি — পরের ফ্রেমে আবার
          }
          timer = setTimeout(tick, 400)
        }
        tick()
      } catch {
        stop()
        setOpen(false)
        message.error(t('nidScan.noCamera'))
      }
    })()
    return stop
  }, [open, onFound, message, t])

  if (!canScanNid()) return null

  return (
    <>
      <Button size={size} type={type} icon={<ScanOutlined />} onClick={() => setOpen(true)} title={t('nidScan.title')}>
        {t('nidScan.button')}
      </Button>
      {open && (
        <Modal open title={t('nidScan.title')} footer={null} onCancel={() => setOpen(false)} destroyOnHidden>
          <video ref={videoRef} playsInline muted style={{ width: '100%', borderRadius: 8, background: '#000' }} />
          <Typography.Paragraph type="secondary" style={{ marginTop: 12, marginBottom: 0 }}>
            {t('nidScan.help')}
          </Typography.Paragraph>
        </Modal>
      )}
    </>
  )
}
