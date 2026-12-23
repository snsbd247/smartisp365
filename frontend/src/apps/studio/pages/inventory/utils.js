import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

export const UNITS = ['pcs', 'meter', 'box', 'roll']
export const DEVICE_TYPES = ['onu', 'router', 'other']
export const PAY_METHODS = ['cash', 'bank', 'bkash', 'nagad']
export const MOVEMENT_TYPES = ['opening', 'purchase', 'sale', 'sale_cancel', 'issue', 'return', 'transfer', 'install', 'customer_return', 'damage', 'adjustment']
export const SERIAL_STATUSES = ['in_stock', 'installed', 'sold', 'damaged', 'lost']
export const SERIAL_COLORS = { in_stock: 'success', installed: 'processing', sold: 'purple', damaged: 'error', lost: 'default' }
export const DEVICE_COLORS = { installed: 'processing', returned: 'default', lost: 'error' }
export const OWNERSHIP_COLORS = { free: 'blue', rent: 'orange', sold: 'purple' }

// ফর্মের তালিকা: ক্যাটাগরি, গুদাম, প্রোডাক্ট, সাপ্লায়ার, টেকনিশিয়ান
export function useInventoryOptions() {
  return useQuery({
    queryKey: ['studio', 'inventory-options'],
    queryFn: async () => (await api.get('/studio/inventory/options')).data.data,
    staleTime: 30_000,
  })
}

export function warehouseOptions(warehouses = [], { type } = {}) {
  return warehouses
    .filter((w) => !type || w.type === type)
    .map((w) => ({ value: w.id, label: w.type === 'technician' ? `${w.name} (${w.user?.name ?? ''})` : w.name }))
}

/** "SERIAL, MAC" প্রতি লাইনে একটা → [{serial, mac}] */
export function parseSerials(text) {
  return String(text || '')
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => {
      const [serial, mac] = line.split(/[,\t;]+/).map((s) => s.trim())
      return mac ? { serial, mac } : { serial }
    })
}

/**
 * ফর্মের লাইনগুলো API তে পাঠানোর মতো করে: সিরিয়ালের মালে পরিমাণ = সিরিয়ালের সংখ্যা
 * serialMode: 'enter' = নতুন সিরিয়াল লেখা (কেনা, শুরুর স্টক), 'pick' = গুদামের সিরিয়াল বাছাই
 */
export function linesPayload(items = [], products = [], serialMode) {
  return items
    .filter((row) => row?.product_id)
    .map(({ serials_text, serial_ids, ...row }) => {
      const product = products.find((p) => p.id === row.product_id)
      if (!product?.track_serial || !serialMode) return row
      if (serialMode === 'enter') {
        const serials = parseSerials(serials_text)
        return { ...row, quantity: serials.length || row.quantity, serials }
      }
      return { ...row, quantity: serial_ids?.length || 0, serial_ids: serial_ids ?? [] }
    })
}
