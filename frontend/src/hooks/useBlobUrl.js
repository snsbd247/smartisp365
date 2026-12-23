import { useEffect, useState } from 'react'
import api from '@/api/client'

// লগিন লাগে বলে ছবি/PDF axios দিয়ে blob হিসেবে আনা হয়; ফাইল বদলায় না, তাই একবারই আনা।
// null = আসছে, false = আনা যায়নি
export function useBlobUrl(url) {
  const [src, setSrc] = useState(null)
  useEffect(() => {
    let alive = true
    let made = null
    api
      .get(url, { responseType: 'blob' })
      .then((res) => {
        made = URL.createObjectURL(res.data)
        if (alive) setSrc(made)
        else URL.revokeObjectURL(made)
      })
      .catch(() => alive && setSrc(false))
    return () => {
      alive = false
      if (made) URL.revokeObjectURL(made)
    }
  }, [url])
  return src
}
