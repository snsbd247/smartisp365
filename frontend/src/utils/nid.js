// স্মার্ট এনআইডি কার্ড স্ক্যানের ছোট সহায়ক (components/NidScanButton)
export const canScanNid = () => typeof window !== 'undefined' && 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia

// লেখার ভেতর থেকে এনআইডি নম্বর (১০, ১৩ বা ১৭ অঙ্ক)
export function nidFromText(text) {
  const clean = String(text || '').replace(/[^\d]+/g, ' ')
  const match = clean.match(/\b(\d{17}|\d{13}|\d{10})\b/)
  return match ? match[1] : null
}
