import { Link } from 'react-router-dom'

export default function CustomerCell({ customer }) {
  if (!customer) return '—'
  return (
    <>
      <Link to={`/studio/customers/${customer.id}`}>{customer.name}</Link>
      <div style={{ fontSize: 12 }}>
        {customer.code} · {customer.mobile}
      </div>
    </>
  )
}
