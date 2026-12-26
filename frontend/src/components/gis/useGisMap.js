import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// পুরো ম্যাপের ডাটা; অনলাইন/অফলাইন রঙের জন্য প্রতি মিনিটে নতুন হয়
export function useGisMap() {
  return useQuery({ queryKey: ['gis', 'map'], queryFn: async () => (await api.get('/studio/gis/map')).data.data, refetchInterval: 60_000 })
}

// এক কানেকশনের লাইনের রাস্তা; url = Studio বা স্টাফ অ্যাপের ঠিকানা
export function useTrace(url, enabled = true) {
  return useQuery({ queryKey: ['gis', 'trace', url], queryFn: async () => (await api.get(url)).data.data, enabled })
}
