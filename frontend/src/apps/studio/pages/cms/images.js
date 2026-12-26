import api from '@/api/client'
import { API_ORIGIN } from '@/config'
import { compressImage } from '@/utils/compressImage'

export const imageUrl = (name) => `${API_ORIGIN}/api/v1/public/site/images/${name}`

export async function uploadImage(file) {
  const body = new FormData()
  body.append('image', await compressImage(file, 1920))
  return (await api.post('/studio/cms/images', body)).data.data.image
}
