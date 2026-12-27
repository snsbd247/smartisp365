import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { STATE_COLORS, cableColor } from './constants'
import { SafeCanvas, mapCredit, nodeIcon, textTip, zoomControl } from './leafletParts'

// Leaflet এর উপর পাতলা আবরণ। ডাটা বদলালে শুধু সেই স্তর নতুন করে আঁকে।
// highlight = { nodes: Set, cables: Set } দিলে বাকি সব ঝাপসা; draft = আঁকা চলছে এমন রাস্তা [[lat,lng]…]
// focus = { lat, lng, zoom?, key } বা { bounds: [[lat,lng]…], key }; key বদলালে ম্যাপ সেখানে যায়
export default function LeafletMap({ settings, nodes = [], cables = [], customers = [], highlight, draft, marker, focus, drawing, onMap, onNode, onCable, onCustomer, labels, viewRef, height = '100%' }) {
  const box = useRef(null)
  const map = useRef(null)
  const layers = useRef({})
  const handlers = useRef({})

  useEffect(() => {
    handlers.current = { onMap, onNode, onCable, onCustomer }
  })

  useEffect(() => {
    // tolerance: সরু লাইনে আঙুল দিয়ে চাপা সহজ করতে
    const renderer = new SafeCanvas({ tolerance: 8 })
    const m = L.map(box.current, { renderer, zoomControl: false }).setView([settings.lat, settings.lng], settings.zoom)
    zoomControl({ position: 'bottomright' }).addTo(m)
    m.on('click', (e) => handlers.current.onMap?.({ lat: +e.latlng.lat.toFixed(7), lng: +e.latlng.lng.toFixed(7) }))
    layers.current = { cables: L.layerGroup().addTo(m), customers: L.layerGroup().addTo(m), nodes: L.layerGroup().addTo(m), draft: L.layerGroup().addTo(m) }
    map.current = m
    // এখন যেখানে আছে (সেটিংসে শুরুর জায়গা হিসেবে নেওয়ার জন্য)
    if (viewRef) viewRef.current = () => ({ lat: +m.getCenter().lat.toFixed(6), lng: +m.getCenter().lng.toFixed(6), zoom: m.getZoom() })
    const watch = new ResizeObserver(() => m.invalidateSize())
    watch.observe(box.current)
    return () => {
      watch.disconnect()
      m.remove()
      map.current = null
    }
    // ম্যাপ একবারই তৈরি হয়; শুরুর জায়গা পরে বদলালে focus দিয়ে যায়
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    map.current.attributionControl.setPrefix(false)
    const tiles = L.tileLayer(settings.tile_url, { attribution: mapCredit(settings.tile_attribution), maxZoom: 19 }).addTo(map.current)
    return () => {
      tiles.remove()
    }
  }, [settings.tile_url, settings.tile_attribution])

  useEffect(() => {
    const group = layers.current.cables.clearLayers()
    cables.forEach((c) => {
      const on = !highlight || highlight.cables.has(c.id)
      L.polyline(c.line, {
        color: cableColor(c),
        weight: highlight && on ? 7 : Math.min(6, 3 + Math.log2(c.core_count) / 3),
        opacity: on ? 0.9 : 0.2,
        dashArray: c.status === 'active' ? null : '8 8',
        bubblingMouseEvents: false,
      })
        .bindTooltip(textTip(c.name, labels?.cable(c)), { sticky: true })
        .on('click', (e) => (handlers.current.onCable ? handlers.current.onCable(c, { lat: +e.latlng.lat.toFixed(7), lng: +e.latlng.lng.toFixed(7) }) : null))
        .addTo(group)
    })
  }, [cables, highlight, labels])

  useEffect(() => {
    const group = layers.current.customers.clearLayers()
    // হাজার হাজার বিন্দু পাশাপাশি থাকলে সাদা কিনারা মিলে সব সাদা দেখায়, তখন কিনারা সরু
    customers.forEach((c) => {
      L.circleMarker([c.lat, c.lng], { ...(customers.length > 500 ? { radius: 5, weight: 0.4 } : { radius: 6, weight: 1.5 }), color: '#fff', fillColor: STATE_COLORS[c.state], fillOpacity: highlight && highlight.customer !== c.id ? 0.25 : 1, bubblingMouseEvents: false })
        .bindTooltip(textTip(`${c.code} ${c.name}`, labels?.customer(c)))
        .on('click', () => handlers.current.onCustomer?.(c))
        .addTo(group)
    })
  }, [customers, highlight, labels])

  useEffect(() => {
    const group = layers.current.nodes.clearLayers()
    nodes.forEach((n) => {
      L.marker([n.lat, n.lng], { icon: nodeIcon(n, highlight && !highlight.nodes.has(n.id), highlight?.picked === n.id), title: n.name, alt: n.name, riseOnHover: true })
        .bindTooltip(textTip(n.name, labels?.node(n)))
        .on('click', () => handlers.current.onNode?.(n))
        .addTo(group)
    })
  }, [nodes, highlight, labels])

  useEffect(() => {
    const group = layers.current.draft.clearLayers()
    if (draft?.length) {
      L.polyline(draft, { color: '#D500F9', weight: 4, dashArray: '6 6', interactive: false }).addTo(group)
      draft.forEach((p) => L.circleMarker(p, { radius: 4, color: '#D500F9', fillColor: '#fff', fillOpacity: 1, interactive: false }).addTo(group))
    }
    if (marker) L.circleMarker([marker.lat, marker.lng], { radius: 11, color: '#D500F9', weight: 4, fillOpacity: 0.2, interactive: false }).addTo(group)
  }, [draft, marker])

  useEffect(() => {
    if (!focus) return
    if (focus.bounds) {
      if (focus.bounds.length) map.current.fitBounds(L.latLngBounds(focus.bounds).pad(0.15), { maxZoom: 17 })
    } else map.current.setView([focus.lat, focus.lng], focus.zoom ?? Math.max(17, map.current.getZoom()))
  }, [focus])

  useEffect(() => {
    box.current.style.cursor = drawing ? 'crosshair' : ''
  }, [drawing])

  return <div ref={box} style={{ height, width: '100%', zIndex: 0 }} role="application" aria-label="map" />
}
