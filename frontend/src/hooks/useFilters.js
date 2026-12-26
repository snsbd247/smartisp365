import { useStored } from './useStored'

/**
 * তালিকার ফিল্টার: অন্য পেজ থেকে ফিরলে আগের মতোই থাকে (ব্রাউজার ট্যাব বন্ধ করা পর্যন্ত)।
 * name ফাঁকা দিলে (যেমন কাস্টমার প্রোফাইলের ভেতরে) মনে রাখে না।
 * [filters, setFilters, view]; view কে DataTable এ দিলে "ফিল্টার মুছুন" ও "পছন্দের ফিল্টার" আসে।
 */
export function useFilters(name, initial = {}) {
  const [filters, setFilters] = useStored(name && `filters:${name}`, initial, window.sessionStorage)
  return [filters, setFilters, { filters, initial, apply: setFilters }]
}
