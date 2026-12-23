import { useState } from 'react'
import { theme } from 'antd'

const W = 600
const PAD = { left: 64, right: 8, top: 10, bottom: 22 }

// ছোট লাইন গ্রাফ (লাইভ গতি, ডাটা ব্যবহার, ONU সিগন্যাল)।
// points = [{ label, <key>: সংখ্যা | null }], series = [{ key, name, color }], format(value) = অক্ষ ও tooltip এর লেখা
// zero = শূন্য থেকে শুরু (গতি/ব্যবহার); না হলে মানের সীমা অনুযায়ী (সিগন্যাল dBm)
export default function LineChart({ points, series, format = String, height = 200, zero = true, ariaLabel }) {
  const { token } = theme.useToken()
  const [hover, setHover] = useState(null)
  const values = points.flatMap((p) => series.map((s) => p[s.key])).filter((v) => v !== null && v !== undefined)
  if (!values.length) return null
  let min = zero ? 0 : Math.min(...values)
  let max = Math.max(...values)
  if (max === min) max = min + 1
  if (!zero) {
    const room = (max - min) * 0.1
    min -= room
    max += room
  }
  const x = (i) => PAD.left + (points.length < 2 ? 0.5 : i / (points.length - 1)) * (W - PAD.left - PAD.right)
  const y = (v) => PAD.top + (1 - (v - min) / (max - min)) * (height - PAD.top - PAD.bottom)

  // মান না থাকলে লাইন সেখানে ভাঙে
  const path = (key) => {
    let d = ''
    let pen = false
    points.forEach((p, i) => {
      const v = p[key]
      if (v === null || v === undefined) {
        pen = false
        return
      }
      d += `${pen ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`
      pen = true
    })
    return d
  }
  const move = (e) => {
    const box = e.currentTarget.getBoundingClientRect()
    const at = ((e.clientX - box.left) / box.width) * W
    const i = Math.round(((at - PAD.left) / (W - PAD.left - PAD.right)) * (points.length - 1))
    setHover(Math.max(0, Math.min(points.length - 1, i)))
  }
  const shown = hover !== null && points[hover] ? points[hover] : null

  return (
    <div>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: '4px 16px', fontSize: 13, minHeight: 22 }}>
        {series.map((s) => (
          <span key={s.key} style={{ whiteSpace: 'nowrap' }}>
            <span style={{ display: 'inline-block', width: 10, height: 10, borderRadius: 2, background: s.color, marginRight: 6 }} />
            {s.name}
            {shown && <b> {shown[s.key] === null || shown[s.key] === undefined ? '—' : format(shown[s.key])}</b>}
          </span>
        ))}
        {shown && <span style={{ color: token.colorTextSecondary }}>{shown.label}</span>}
      </div>
      <svg viewBox={`0 0 ${W} ${height}`} style={{ width: '100%', height: 'auto', display: 'block' }} role="img" aria-label={ariaLabel || series.map((s) => s.name).join(', ')} onMouseMove={move} onMouseLeave={() => setHover(null)}>
        {[0, 0.5, 1].map((f) => {
          const v = min + (max - min) * f
          return (
            <g key={f}>
              <line x1={PAD.left} x2={W - PAD.right} y1={y(v)} y2={y(v)} stroke={token.colorSplit} />
              <text x={PAD.left - 6} y={y(v) + 4} textAnchor="end" fontSize="11" fill={token.colorTextSecondary}>
                {format(v)}
              </text>
            </g>
          )
        })}
        {series.map((s) => (
          <path key={s.key} d={path(s.key)} fill="none" stroke={s.color} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
        ))}
        {points.length === 1 && series.map((s) => points[0][s.key] !== null && <circle key={s.key} cx={x(0)} cy={y(points[0][s.key])} r="3" fill={s.color} />)}
        {shown && <line x1={x(hover)} x2={x(hover)} y1={PAD.top} y2={height - PAD.bottom} stroke={token.colorTextQuaternary} strokeDasharray="3 3" />}
        <text x={PAD.left} y={height - 6} fontSize="11" fill={token.colorTextSecondary}>
          {points[0].label}
        </text>
        <text x={W - PAD.right} y={height - 6} textAnchor="end" fontSize="11" fill={token.colorTextSecondary}>
          {points.at(-1).label}
        </text>
      </svg>
    </div>
  )
}
