// অ্যাপের পাথ: ডেভে '' (http://localhost:5173), প্রোডাকশনে '/smartisp' (vite.config.js)
export const APP_PATH = import.meta.env.VITE_APP_PATH || ''

// API এর অরিজিন: VITE_API_URL দিলে সেটা, না দিলে একই হোস্টের APP_PATH
export const API_ORIGIN = import.meta.env.VITE_API_URL || APP_PATH

// React Router এর basename
export const ROUTER_BASENAME = APP_PATH || '/'
