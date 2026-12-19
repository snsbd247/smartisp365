import axios from 'axios'
import { API_ORIGIN, APP_PATH } from '@/config'

// architecture.md §৫ — API কনভেনশন: /api/v1, Sanctum cookie auth
const api = axios.create({
  baseURL: `${API_ORIGIN}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

api.interceptors.response.use(
  (res) => res,
  (error) => {
    const loginPath = `${APP_PATH}/login`
    if (error.response?.status === 401 && !window.location.pathname.startsWith(loginPath)) {
      window.location.href = loginPath
    }
    return Promise.reject(error)
  },
)

export async function csrf() {
  await axios.get(`${API_ORIGIN}/sanctum/csrf-cookie`, { withCredentials: true })
}

export default api
