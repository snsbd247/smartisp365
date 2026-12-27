import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { mapCredit, zoomControl } from '../gis/leafletParts'

// কভারেজ ম্যাপ: spots = [{ name, lat, lng, radius }] নীল বৃত্তে। onPick(lat, lng) দিলে ম্যাপে চাপ দিয়ে জায়গা বাছা যায় (Studio)
export default function CoverageMap({ map: settings, spots, onPick, height = 420 }) {
  const box = useRef(null)
  const map = useRef(null)
  const layer = useRef(null)
  const pick = useRef(onPick)

  useEffect(() => {
    pick.current = onPick
  })

  useEffect(() => {
    const m = L.map(box.current, { scrollWheelZoom: false, zoomControl: false }).setView([settings.lat, settings.lng], settings.zoom)
    zoomControl().addTo(m)
    m.attributionControl.setPrefix(false)
    L.tileLayer(settings.tile_url, { attribution: mapCredit(settings.tile_attribution), maxZoom: 19 }).addTo(m)
    layer.current = L.featureGroup().addTo(m)
    m.on('click', (e) => pick.current?.(+e.latlng.lat.toFixed(6), +e.latlng.lng.toFixed(6)))
    map.current = m
    return () => m.remove()
  }, [settings.lat, settings.lng, settings.zoom, settings.tile_url, settings.tile_attribution])

  const count = useRef(-1)
  useEffect(() => {
    layer.current.clearLayers()
    spots.forEach((s) => {
      const label = document.createElement('span')
      label.textContent = s.name || '—'
      L.circle([s.lat, s.lng], { radius: s.radius, color: '#1565C0', fillOpacity: 0.2 }).bindTooltip(label).addTo(layer.current)
    })
    // প্রথমবার সব বৃত্ত একসাথে দেখায়; সম্পাদনার সময় ম্যাপ নড়ে না
    if (count.current < 0 && spots.length) map.current.fitBounds(layer.current.getBounds(), { padding: [20, 20], maxZoom: 15 })
    count.current = spots.length
  }, [spots, settings])

  return <div ref={box} style={{ height, borderRadius: 8, zIndex: 0, cursor: onPick ? 'crosshair' : undefined }} />
}
