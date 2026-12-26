import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

const get = async (url, params) => (await api.get(`/public/site${url}`, { params, skipAuthEvent: true })).data

// হেডারের মেনু, ব্যানার, FAQ, সাম্প্রতিক পোস্ট ও সেটিংস
export const useSite = () => useQuery({ queryKey: ['public', 'site'], queryFn: async () => (await get('')).data, staleTime: 300_000 })
export const useSitePage = (type, slug) => useQuery({ queryKey: ['public', 'site', type, slug], queryFn: async () => (await get(`/${type}/${encodeURIComponent(slug)}`)).data, retry: false })
export const useSitePosts = (page) => useQuery({ queryKey: ['public', 'site', 'posts', page], queryFn: () => get('/posts', { page, per_page: 12 }) })
export const useCoverage = () => useQuery({ queryKey: ['public', 'site', 'coverage'], queryFn: async () => (await get('/coverage')).data, staleTime: 300_000 })
