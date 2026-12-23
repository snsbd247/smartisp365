// টাকা কথায়: ১,২৫,৩৫০.৫০ → "এক লাখ পঁচিশ হাজার তিন শত পঞ্চাশ টাকা পঞ্চাশ পয়সা মাত্র" (বিল ও ভাউচার ছাপায়)
const BN =
  'শূন্য এক দুই তিন চার পাঁচ ছয় সাত আট নয় দশ এগারো বারো তেরো চৌদ্দ পনেরো ষোলো সতেরো আঠারো উনিশ বিশ একুশ বাইশ তেইশ চব্বিশ পঁচিশ ছাব্বিশ সাতাশ আটাশ ঊনত্রিশ ত্রিশ একত্রিশ বত্রিশ তেত্রিশ চৌত্রিশ পঁয়ত্রিশ ছত্রিশ সাঁইত্রিশ আটত্রিশ ঊনচল্লিশ চল্লিশ একচল্লিশ বিয়াল্লিশ তেতাল্লিশ চুয়াল্লিশ পঁয়তাল্লিশ ছেচল্লিশ সাতচল্লিশ আটচল্লিশ ঊনপঞ্চাশ পঞ্চাশ একান্ন বায়ান্ন তিপ্পান্ন চুয়ান্ন পঞ্চান্ন ছাপ্পান্ন সাতান্ন আটান্ন ঊনষাট ষাট একষট্টি বাষট্টি তেষট্টি চৌষট্টি পঁয়ষট্টি ছেষট্টি সাতষট্টি আটষট্টি ঊনসত্তর সত্তর একাত্তর বাহাত্তর তিয়াত্তর চুয়াত্তর পঁচাত্তর ছিয়াত্তর সাতাত্তর আটাত্তর ঊনআশি আশি একাশি বিরাশি তিরাশি চুরাশি পঁচাশি ছিয়াশি সাতাশি আটাশি ঊননব্বই নব্বই একানব্বই বিরানব্বই তিরানব্বই চুরানব্বই পঁচানব্বই ছিয়ানব্বই সাতানব্বই আটানব্বই নিরানব্বই'.split(
    ' ',
  )
const EN = 'Zero One Two Three Four Five Six Seven Eight Nine Ten Eleven Twelve Thirteen Fourteen Fifteen Sixteen Seventeen Eighteen Nineteen'.split(' ')
const TENS = 'Twenty Thirty Forty Fifty Sixty Seventy Eighty Ninety'.split(' ')

const LANG = {
  bn: { small: (n) => BN[n], hundred: 'শত', units: ['কোটি', 'লাখ', 'হাজার'], taka: 'টাকা', paisa: 'পয়সা', only: 'মাত্র', and: '' },
  en: {
    small: (n) => (n < 20 ? EN[n] : `${TENS[Math.floor(n / 10) - 2]}${n % 10 ? `-${EN[n % 10]}` : ''}`),
    hundred: 'Hundred',
    units: ['Crore', 'Lakh', 'Thousand'],
    taka: 'Taka',
    paisa: 'Paisa',
    only: 'Only',
    and: 'and ',
  },
}

function whole(n, lang) {
  if (n < 100) return lang.small(n)
  const parts = []
  if (n >= 1e7) parts.push(`${whole(Math.floor(n / 1e7), lang)} ${lang.units[0]}`) // একশ কোটির বেশিও চলে
  if (Math.floor(n / 1e5) % 100) parts.push(`${lang.small(Math.floor(n / 1e5) % 100)} ${lang.units[1]}`)
  if (Math.floor(n / 1000) % 100) parts.push(`${lang.small(Math.floor(n / 1000) % 100)} ${lang.units[2]}`)
  if (Math.floor(n / 100) % 10) parts.push(`${lang.small(Math.floor(n / 100) % 10)} ${lang.hundred}`)
  if (n % 100) parts.push(lang.small(n % 100))
  return parts.join(' ')
}

export function inWords(value, language = 'bn') {
  const lang = LANG[language] ?? LANG.bn
  const paisa = Math.round(Math.abs(Number(value || 0)) * 100)
  const [taka, rest] = [Math.floor(paisa / 100), paisa % 100]
  return `${whole(taka, lang)} ${lang.taka}${rest ? ` ${lang.and}${lang.small(rest)} ${lang.paisa}` : ''} ${lang.only}`
}
