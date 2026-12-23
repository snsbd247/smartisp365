// ছবি ব্রাউজারেই ছোট করা হয় (বড় দিক সর্বোচ্চ 1600px, JPEG 80%) — মোবাইল ডাটায় দ্রুত আপলোড হয়।
// ছবি না হলে, পড়া না গেলে বা ছোট করে লাভ না হলে আসল ফাইলই ফেরত যায়।
export async function compressImage(file, maxSide = 1600, quality = 0.8) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || typeof createImageBitmap !== 'function') return file
  try {
    const bitmap = await createImageBitmap(file)
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * scale)
    canvas.height = Math.round(bitmap.height * scale)
    const ctx = canvas.getContext('2d')
    ctx.fillStyle = '#fff' // স্বচ্ছ PNG এর পেছন সাদা
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    bitmap.close?.()
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
    if (!blob || blob.size >= file.size) return file
    return new File([blob], `${file.name.replace(/\.[^.]+$/, '')}.jpg`, { type: 'image/jpeg', lastModified: Date.now() })
  } catch {
    return file
  }
}
