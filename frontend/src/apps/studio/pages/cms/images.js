import api from '@/api/client'
import { compressImage } from '@/utils/compressImage'

export { imageUrl } from '@/components/site/content'

export async function uploadImage(file) {
  const body = new FormData()
  body.append('image', await compressImage(file, 1920))
  return (await api.post('/studio/cms/images', body)).data.data.image
}
