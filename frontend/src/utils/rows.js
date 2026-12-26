import api from '@/api/client'

export const MAX_ROWS = 5000

/** তালিকার সব পেজের সারি (সর্বোচ্চ max); { rows, total } */
export async function fetchAll(url, params, max = MAX_ROWS) {
  const page = async (n) => (await api.get(url, { params: { ...params, page: n, per_page: 100 } })).data
  const first = await page(1)
  const total = first.meta?.total ?? first.data.length
  const last = Math.ceil(Math.min(total, max) / 100)
  const pages = [first.data]
  for (let n = 2; n <= last; n += 4) {
    const group = await Promise.all([n, n + 1, n + 2, n + 3].filter((i) => i <= last).map(page))
    pages.push(...group.map((p) => p.data))
  }
  // আনার মাঝখানে নতুন সারি এলে একই সারি দুই পেজে পড়তে পারে
  const seen = new Set()
  const rows = pages.flat().filter((r) => r.id === undefined || (!seen.has(r.id) && seen.add(r.id)))
  return { rows: rows.slice(0, max), total }
}
