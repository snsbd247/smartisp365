const letters = new Intl.Segmenter('bn')

// নামের প্রতি শব্দের প্রথম অক্ষর (যুক্তাক্ষর ভাঙে না)
export const initials = (name, max = 2) =>
  (name ?? '')
    .split(/\s+/)
    .slice(0, max)
    .map((w) => letters.segment(w)[Symbol.iterator]().next().value?.segment ?? '')
    .join('')
