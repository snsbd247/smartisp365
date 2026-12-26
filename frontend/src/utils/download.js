import api from '@/api/client'

// লগিন করা সেশন দিয়ে ফাইল নামায়; নাম না দিলে সার্ভারের দেওয়া নাম
export async function download(url, params) {
  save(await api.get(url, { params, responseType: 'blob' }))
}

// একই কাজ, তবে তথ্য পাঠিয়ে; এরর এলে blob থেকে বার্তা পড়ে নেয়
export async function downloadPost(url, body) {
  try {
    save(await api.post(url, body, { responseType: 'blob' }))
  } catch (e) {
    if (e.response?.data instanceof Blob) e.response.data = JSON.parse(await e.response.data.text().catch(() => '{}'))
    throw e
  }
}

function save(res) {
  const name = /filename="?([^";]+)"?/.exec(res.headers['content-disposition'] || '')?.[1] || 'download'
  const href = URL.createObjectURL(res.data)
  Object.assign(document.createElement('a'), { href, download: name }).click()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}
