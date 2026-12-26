import { useCompany } from '@/hooks/useCompany'

// গাঢ় সাইডবারের মাথায় কোম্পানি: লোগো থাকলে শুধু লোগো, না থাকলে শুধু নাম (মালিকের নিয়ম)
export default function Brand({ collapsed }) {
  const { name, logo } = useCompany()
  return (
    <div style={{ height: 64, padding: collapsed ? '0 8px' : '0 16px', display: 'grid', placeItems: 'center', color: '#fff', fontWeight: 700, fontSize: collapsed ? 14 : 18 }}>
      {logo ? (
        // সাদা জমিন: গাঢ় রঙের লোগোও যেন দেখা যায়
        <img src={logo} alt={name} style={{ height: collapsed ? 'auto' : 46, maxHeight: 46, maxWidth: '100%', objectFit: 'contain', background: '#fff', borderRadius: 8, padding: collapsed ? 3 : '4px 10px' }} />
      ) : (
        <span title={name} style={{ maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
          {collapsed ? initials(name) : name}
        </span>
      )}
    </div>
  )
}

const letters = new Intl.Segmenter('bn')

function initials(name) {
  return name
    .split(/\s+/)
    .slice(0, 3)
    .map((w) => letters.segment(w)[Symbol.iterator]().next().value?.segment ?? '')
    .join('')
}
