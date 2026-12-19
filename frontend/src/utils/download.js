import api from '@/api/client'

// লগিন করা সেশন দিয়ে ফাইল নামায়; নাম না দিলে সার্ভারের দেওয়া নাম
export async function download(url, params) {
  const res = await api.get(url, { params, responseType: 'blob' })
  const name = /filename="?([^";]+)"?/.exec(res.headers['content-disposition'] || '')?.[1] || 'download'
  const href = URL.createObjectURL(res.data)
  Object.assign(document.createElement('a'), { href, download: name }).click()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}
