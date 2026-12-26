import { fileURLToPath, URL } from 'node:url'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// অফিসের পিসিতে অ্যাপ চলে http://<host>/smartisp এ (Apache Alias → backend/public)।
// build আউটপুট যায় backend/public/app এ, Laravel সেখান থেকে index.html দেয়।
// ডোমেইনের গোড়ায় (https://smartispapp.com) বসাতে deploy/cpanel/deploy.sh এ দুটো env দেয়: APP_BASE_PATH=/ ও APP_OUT_DIR।
const APP_PATH = (process.env.APP_BASE_PATH ?? '/smartisp').replace(/\/+$/, '')

// https://vite.dev/config/
export default defineConfig(({ command }) => {
  const isBuild = command === 'build'
  return {
    plugins: [react()],
    base: isBuild ? `${APP_PATH}/app/` : '/',
    define: {
      // React Router basename ও API এর পাথ (src/config.js)
      'import.meta.env.VITE_APP_PATH': JSON.stringify(isBuild ? APP_PATH : ''),
    },
    resolve: {
      alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
    },
    build: {
      outDir: process.env.APP_OUT_DIR || '../backend/public/app',
      emptyOutDir: true,
    },
    server: {
      port: 5173,
      proxy: {
        // ডেভেলপমেন্টে Laravel API (php artisan serve → :8000)
        '/api': 'http://127.0.0.1:8000',
        '/sanctum': 'http://127.0.0.1:8000',
      },
    },
  }
})
