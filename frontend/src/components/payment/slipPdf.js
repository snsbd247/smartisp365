import dayjs from 'dayjs'
import { money } from '@/utils/money'
import { isBangla, term } from '@/utils/bangla'

// পেমেন্ট স্লিপের PDF। বাংলা যুক্তাক্ষর ঠিক রাখতে ব্রাউজারের canvas এ আঁকা হয়, তারপর সেই ছবি এক পাতার PDF এ।

const W = 1240 // A5 (148 × 210 মিমি), ২১০ dpi এর মতো
const H = 1754
const M = 90
const LATIN = "'Hind Siliguri', 'Inter', system-ui, sans-serif"
const font = () => (isBangla() ? `'SISP Bangla Digits', ${LATIN}` : LATIN) // index.css এর --font

function loadImage(url) {
  return new Promise((resolve) => {
    if (!url) return resolve(null)
    const img = new Image()
    img.crossOrigin = 'anonymous'
    img.onload = () => resolve(img)
    img.onerror = () => resolve(null) // লোগো না এলে শুধু নাম
    img.src = url
  })
}

/** শব্দ ধরে লাইন ভাঙা */
function wrap(ctx, text, width) {
  const lines = []
  let line = ''
  for (const word of String(text).split(/\s+/)) {
    const next = line ? `${line} ${word}` : word
    if (line && ctx.measureText(next).width > width) {
      lines.push(line)
      line = word
    } else line = next
  }
  return line ? [...lines, line] : lines
}

async function draw({ company, data, t }) {
  await Promise.all([400, 600, 700].map((w) => document.fonts.load(`${w} 32px ${font()}`, 'বাংলা 123 abc'))).catch(() => {})
  const logo = await loadImage(company.logo)
  const canvas = document.createElement('canvas')
  canvas.width = W
  canvas.height = H
  const ctx = canvas.getContext('2d')
  const text = (value, x, y, { size = 32, weight = 400, color = '#1f2937', align = 'left', family = font() } = {}) => {
    ctx.font = `${weight} ${size}px ${family}`
    ctx.fillStyle = color
    ctx.textAlign = align
    ctx.fillText(value, x, y)
  }
  const center = (value, y, options) => {
    ctx.font = `${options?.weight ?? 400} ${options?.size ?? 32}px ${font()}`
    for (const line of wrap(ctx, value, W - 2 * M)) {
      text(line, W / 2, y, { ...options, align: 'center' })
      y += (options?.size ?? 32) * 1.45
    }
    return y
  }

  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, W, H)
  ctx.fillStyle = '#1565C0'
  ctx.fillRect(0, 0, W, 16)

  let y = 80
  if (logo?.width) {
    const scale = Math.min(520 / logo.width, 150 / logo.height)
    ctx.drawImage(logo, (W - logo.width * scale) / 2, y, logo.width * scale, logo.height * scale)
    y += logo.height * scale + 20
  }
  y = center(company.name, y + 48, { size: 50, weight: 700 })
  if (company.address) y = center(company.address, y, { size: 28, color: '#4b5563' })
  const phone = [company.hotline, company.phone].filter(Boolean).join(' · ')
  if (phone) y = center(phone, y, { size: 28, color: '#4b5563' })

  y += 10
  ctx.fillStyle = '#e8f5e9'
  ctx.fillRect(M, y, W - 2 * M, 250)
  text(t('pay.slipTitle'), W / 2, y + 60, { size: 36, weight: 600, align: 'center' })
  text(money(data.amount), W / 2, y + 150, { size: 78, weight: 700, color: '#2E7D32', align: 'center' })
  text(t('pay.slipPaid'), W / 2, y + 210, { size: 32, weight: 600, color: '#2E7D32', align: 'center' })
  y += 320

  const rows = [
    [t('pay.receipt'), data.receipt_no],
    [t('portal.customerId'), data.customer?.code],
    [t('common.name'), data.customer?.name],
    [t('bill.method'), t(`pay.gateways.${data.gateway}`, data.gateway_label) + (data.sandbox ? ` (${t('pay.sandbox')})` : '')],
    [term('TrxID'), data.trx_id, LATIN], // গেটওয়ের নম্বর, মেলাতে হয়
    [t('pay.time'), dayjs(data.paid_at || data.created_at).format('DD-MM-YYYY hh:mm A')],
    [t('pay.ref'), data.ref],
    data.due !== null && [t('pay.dueNow'), money(data.due)],
  ].filter((row) => row && row[1])
  for (const [label, value, family = font()] of rows) {
    text(label, M, y, { color: '#4b5563' })
    ctx.font = `600 34px ${family}`
    for (const line of wrap(ctx, value, W - 2 * M - 380)) {
      text(line, W - M, y, { size: 34, weight: 600, align: 'right', family })
      y += 48
    }
    ctx.fillStyle = '#e5e7eb'
    ctx.fillRect(M, y - 22, W - 2 * M, 2)
    y += 38
  }
  center(t('pay.slipNote'), H - 80, { size: 26, color: '#6b7280' })
  return canvas
}

/** একটা JPEG ছবি পুরো পাতায় বসানো সবচেয়ে ছোট PDF */
function pdfFromJpeg(jpeg) {
  const encode = (s) => new TextEncoder().encode(s)
  const parts = []
  const offsets = []
  let size = 0
  const push = (bytes) => {
    parts.push(bytes)
    size += bytes.length
  }
  const object = (n, head, stream) => {
    offsets[n] = size
    push(encode(`${n} 0 obj\n${head}\n`))
    if (stream) {
      push(encode('stream\n'))
      push(stream)
      push(encode('\nendstream\n'))
    }
    push(encode('endobj\n'))
  }
  const page = [419.53, 595.28] // A5, পয়েন্টে
  const content = encode(`q ${page[0]} 0 0 ${page[1]} 0 0 cm /I Do Q`)

  push(encode('%PDF-1.4\n'))
  object(1, '<< /Type /Catalog /Pages 2 0 R >>')
  object(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>')
  object(3, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${page.join(' ')}] /Contents 4 0 R /Resources << /XObject << /I 5 0 R >> >> >>`)
  object(4, `<< /Length ${content.length} >>`, content)
  object(5, `<< /Type /XObject /Subtype /Image /Width ${W} /Height ${H} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>`, jpeg)
  const xref = size
  const table = offsets.slice(1).map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')
  push(encode(`xref\n0 6\n0000000000 65535 f \n${table}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`))
  return new Blob(parts, { type: 'application/pdf' })
}

export async function downloadSlip(options) {
  const canvas = await draw(options)
  const blob = await new Promise((resolve, reject) => {
    canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('canvas'))), 'image/jpeg', 0.92)
  })
  const pdf = pdfFromJpeg(new Uint8Array(await blob.arrayBuffer()))
  const link = document.createElement('a')
  link.href = URL.createObjectURL(pdf)
  link.download = `payment-${options.data.receipt_no || options.data.ref}.pdf`
  document.body.append(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(link.href), 60_000)
}
