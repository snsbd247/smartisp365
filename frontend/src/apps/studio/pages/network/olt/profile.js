// OLT এর SNMP ঘর: API র গঠন ↔ ফর্মের গঠন (map কে "1=online, 2=offline" লেখা হিসেবে দেখানো হয়)
export const FIELDS = ['serial', 'mac', 'name', 'model', 'status', 'cause', 'rx', 'olt_rx', 'tx', 'temperature', 'distance']
export const NUMERIC = ['rx', 'olt_rx', 'tx', 'temperature', 'distance']
export const MAPPED = ['status', 'cause']
export const INDEXES = ['if_onu', 'if', 'pon_onu', 'packed']

const mapText = (map) => Object.entries(map ?? {}).map(([k, v]) => `${k}=${v}`).join(', ')
const textMap = (text) => Object.fromEntries((text ?? '').split(',').map((pair) => pair.split('=').map((x) => x.trim())).filter(([k, v]) => k && v))

export function fromCustom(custom) {
  if (!custom) return undefined
  return { index: custom.index, reboot: custom.reboot ?? undefined, fields: Object.fromEntries(Object.entries(custom.fields).map(([k, f]) => [k, { ...f, map: f.map && mapText(f.map) }])) }
}

export function toCustom(custom) {
  const fields = {}
  for (const key of FIELDS) {
    const f = custom?.fields?.[key]
    if (!f?.oid?.trim()) continue
    fields[key] = { oid: f.oid.trim() }
    if (NUMERIC.includes(key)) {
      fields[key].mul = f.mul ?? null
      fields[key].add = f.add ?? null
    }
    if (MAPPED.includes(key)) fields[key].map = textMap(f.map)
  }
  return { index: custom?.index, fields, reboot: custom?.reboot?.oid ? { oid: custom.reboot.oid.trim(), value: custom.reboot.value ?? 1 } : null }
}
