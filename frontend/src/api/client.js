import axios from 'axios'
import { API_ORIGIN } from '@/config'

// architecture.md §৫ — API কনভেনশন: /api/v1, Sanctum session cookie auth
const api = axios.create({
  baseURL: `${API_ORIGIN}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

export async function csrf() {
  await axios.get(`${API_ORIGIN}/sanctum/csrf-cookie`, { withCredentials: true })
}

// সেশন শেষ হলে (401) AuthContext কে জানানো হয়; সে ঠিক প্যানেলের লগিন পেজে পাঠায়।
// `me` চেকের মতো রিকোয়েস্টে config.skipAuthEvent = true দিলে ইভেন্ট যায় না।
export const AUTH_EXPIRED_EVENT = 'smartisp:auth-expired'

api.interceptors.response.use(
  (res) => res,
  async (error) => {
    const { response, config } = error
    // CSRF টোকেন মেয়াদোত্তীর্ণ (419) → নতুন টোকেন নিয়ে একবার আবার চেষ্টা
    if (response?.status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true
      await csrf()
      return api(config)
    }
    if (response?.status === 401 && !config?.skipAuthEvent) {
      window.dispatchEvent(new CustomEvent(AUTH_EXPIRED_EVENT))
    }
    return Promise.reject(error)
  },
)

// API এর `{success:false, message}` থেকে ব্যবহারকারীকে দেখানোর বার্তা
export function apiErrorMessage(error, fallback) {
  if (!error?.response) return 'সার্ভারের সাথে সংযোগ হচ্ছে না, ইন্টারনেট চেক করুন'
  return error.response.data?.message || fallback || 'অনুরোধটি সম্পন্ন করা যায়নি'
}

// 422 এর `errors` কে Ant Design Form এর setFields ফরম্যাটে
export function formErrors(error) {
  const errors = error?.response?.data?.errors
  if (!errors) return []
  return Object.entries(errors).map(([name, messages]) => ({ name, errors: messages }))
}

export default api
