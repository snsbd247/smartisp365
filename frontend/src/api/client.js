import axios from 'axios'
import { API_ORIGIN } from '@/config'
import i18n from '@/i18n'

// architecture.md §৫ — API কনভেনশন: /api/v1, Sanctum session cookie auth
const api = axios.create({
  baseURL: `${API_ORIGIN}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

// সার্ভারের বার্তা, নাম ও Excel বেছে নেওয়া ভাষায় আসে (backend Middleware/Localize)
api.interceptors.request.use((config) => {
  config.headers.set('X-Lang', i18n.language)
  return config
})

export async function csrf() {
  await axios.get(`${API_ORIGIN}/sanctum/csrf-cookie`, { withCredentials: true })
}

// সেশন শেষ হলে (401) AuthContext কে জানানো হয়; সে ঠিক প্যানেলের লগিন পেজে পাঠায়।
// `me` চেকের মতো রিকোয়েস্টে config.skipAuthEvent = true দিলে ইভেন্ট যায় না।
export const AUTH_EXPIRED_EVENT = 'smartisp:auth-expired'
// 2FA বাধ্যতামূলক অথচ চালু নেই (403) → `me` আবার এনে সেটআপ পেজ দেখানো হয়
export const AUTH_REFRESH_EVENT = 'smartisp:auth-refresh'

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
    if (response?.status === 403 && response.data?.code === 'two_factor_setup_required') {
      window.dispatchEvent(new CustomEvent(AUTH_REFRESH_EVENT))
    }
    return Promise.reject(error)
  },
)

// API এর `{success:false, message}` থেকে ব্যবহারকারীকে দেখানোর বার্তা
export function apiErrorMessage(error, fallback) {
  if (!error?.response) return i18n.t('common.offline')
  return error.response.data?.message || fallback || i18n.t('common.failed')
}

// 422 এর `errors` কে Ant Design Form এর setFields ফরম্যাটে (`reseller.name` → ['reseller', 'name'])
export function formErrors(error) {
  const errors = error?.response?.data?.errors
  if (!errors) return []
  return Object.entries(errors).map(([name, messages]) => ({ name: name.split('.'), errors: messages }))
}

// আগের বার সার্ভার থেকে আসা এরর মুছে দেয় (rules ছাড়া ঘরে antd নিজে মোছে না)
export function clearFormErrors(form) {
  form.setFields(form.getFieldsError().filter((f) => f.errors.length).map(({ name }) => ({ name, errors: [] })))
}

export default api
