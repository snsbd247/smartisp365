import axios from 'axios'

// architecture.md §৫ — API কনভেনশন: /api/v1, Sanctum cookie auth
const api = axios.create({
  baseURL: `${import.meta.env.VITE_API_URL || ''}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

api.interceptors.response.use(
  (res) => res,
  (error) => {
    if (error.response?.status === 401 && !window.location.pathname.startsWith('/login')) {
      window.location.href = '/login'
    }
    return Promise.reject(error)
  },
)

export async function csrf() {
  await axios.get(`${import.meta.env.VITE_API_URL || ''}/sanctum/csrf-cookie`, {
    withCredentials: true,
  })
}

export default api
