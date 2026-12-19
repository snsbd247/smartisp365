// রসিদ ও বিলের দুই কলামের সারি: [[লেবেল, মান, মোটা?], …]
export default function PrintRows({ rows }) {
  return (
    <div style={{ margin: '12px 0' }}>
      {rows
        .filter(([, value]) => value !== null && value !== undefined && value !== '' && value !== false)
        .map(([label, value, strong], i) => (
          <div key={i} style={{ display: 'flex', justifyContent: 'space-between', gap: 16, padding: '4px 0', fontWeight: strong ? 700 : 400 }}>
            <span>{label}</span>
            <span style={{ textAlign: 'right' }}>{value}</span>
          </div>
        ))}
    </div>
  )
}
