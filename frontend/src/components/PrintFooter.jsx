import { useCompany } from '@/hooks/useCompany'

// কাগজের নিচের লেখা (Studio → সেটিংস → কোম্পানি → "প্রিন্টের নিচের লেখা")। না দিলে কিছু দেখায় না।
export default function PrintFooter() {
  const { print_footer: footer } = useCompany()
  if (!footer?.trim()) return null
  return (
    <div className="print-foot">
      {footer
        .split('\n')
        .filter((line) => line.trim())
        .map((line, i) => (
          <div key={i}>{line}</div>
        ))}
    </div>
  )
}
