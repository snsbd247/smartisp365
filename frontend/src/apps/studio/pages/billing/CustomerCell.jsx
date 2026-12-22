import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'

export default function CustomerCell({ customer }) {
  const { base } = useAuth()
  if (!customer) return '—'
  return (
    <>
      <Link to={`${base}/customers/${customer.id}`}>{customer.name}</Link>
      <div style={{ fontSize: 12 }}>
        {[customer.code, customer.mobile].filter(Boolean).join(' · ')}
      </div>
    </>
  )
}
