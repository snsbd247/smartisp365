// SMS কয় ভাগে যাবে — backend SmsService::parts এর মতো:
// শুধু ইংরেজি (GSM) হলে ১৬০ অক্ষর এক ভাগ (বড় হলে ১৫৩ করে), বাংলা থাকলে ৭০ (বড় হলে ৬৭ করে)
const NOT_GSM = /[^\n\r\x20-\x7E£¥èéùìòÇØøÅå_ÆæßÉ¡ÄÖÑÜ§¿äöñüà€]/u

export function smsInfo(text = '') {
  const length = [...text].length
  const unicode = NOT_GSM.test(text)
  const [single, multi] = unicode ? [70, 67] : [160, 153]
  const parts = length === 0 ? 1 : Math.min(255, length <= single ? 1 : Math.ceil(length / multi))
  return { length, unicode, parts }
}

// টেমপ্লেটে যে {চলক} বসে (backend SmsTemplate::KEYS / BULK_VARS)
export const SMS_VARS = ['name', 'code', 'due', 'expiry', 'package', 'amount', 'invoice', 'receipt', 'due_date', 'days', 'ticket', 'otp', 'company', 'hotline']
