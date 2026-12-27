import { initials } from '@/utils/initials'

const COLORS = ['blue', 'green', 'purple', 'orange', 'pink']

// ছবির জায়গায় নামের প্রথম অক্ষর; একই নামে সবসময় একই রঙ
export default function Face({ name, size }) {
  const sum = [...(name ?? '')].reduce((n, c) => n + c.codePointAt(0), 0)
  return <span aria-hidden="true" className={`face c-${COLORS[sum % COLORS.length]}`} data-text={initials(name, size > 60 ? 2 : 1)} style={size && { width: size, height: size, fontSize: size * 0.32 }} />
}
