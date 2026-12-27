import L from 'leaflet'
import { NODE_COLORS, nodeLetter } from './constants'
import i18n from '@/i18n'
import { term } from '@/utils/bangla'

// পাতা বদলালে Leaflet 1.9 মুছে ফেলা ক্যানভাসেও একবার আঁকতে যায় (এরর দেয়); তখন কিছু না করা
export const SafeCanvas = L.Canvas.extend({
  _redraw() {
    if (this._ctx) L.Canvas.prototype._redraw.call(this)
  },
})

// নামে HTML থাকলেও যেন লেখা হিসেবেই দেখায়
export function textTip(...lines) {
  const box = document.createElement('div')
  lines.filter(Boolean).forEach((line, i) => {
    const row = document.createElement(i ? 'div' : 'strong')
    row.textContent = line
    box.appendChild(row)
  })
  return box
}

export function nodeIcon(node, faded, picked) {
  const alarm = node.offline > 0 && node.online === 0 ? '#D32F2F' : node.offline > 0 ? '#EF6C00' : '#FFFFFF'
  return L.divIcon({
    className: '',
    iconSize: [26, 26],
    iconAnchor: [13, 13],
    html: `<div style="width:26px;height:26px;box-sizing:border-box;border-radius:${node.type === 'pole' ? '50%' : '6px'};background:${NODE_COLORS[node.type]};border:3px solid ${alarm};color:#fff;font:700 13px/20px sans-serif;text-align:center;box-shadow:0 1px 4px rgba(0,0,0,.5)${picked ? ',0 0 0 4px #FFD600' : ''};opacity:${faded ? 0.35 : 1}">${nodeLetter(node.type)}</div>`,
  })
}

/** ছোট-বড় করার বাটন, বেছে নেওয়া ভাষায় */
export const zoomControl = (options) => L.control.zoom({ zoomInTitle: i18n.t('gis.zoomIn'), zoomOutTitle: i18n.t('gis.zoomOut'), ...options })

/** ম্যাপের মালিকের নাম (লাইসেন্সের শর্ত); লেখা হিসেবে বসে, HTML হিসেবে না */
export function mapCredit(text) {
  const span = document.createElement('span')
  span.textContent = term(text ?? '')
  return span.innerHTML
}
