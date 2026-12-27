// রসিদ ও বিলের দুই কলামের সারি: [[লেবেল, মান, মোটা?], …]
export default function PrintRows({ rows }) {
  return (
    <div className="print-rows">
      {rows
        .filter(([, value]) => value !== null && value !== undefined && value !== '' && value !== false)
        .map(([label, value, strong], i) => (
          <div key={i} style={{ display: 'flex', justifyContent: 'space-between', gap: 16, fontWeight: strong ? 700 : 400 }}>
            <span>{label}</span>
            <span style={{ textAlign: 'right', whiteSpace: typeof value === 'string' && value.length < 24 ? 'nowrap' : undefined }}>{value}</span>
          </div>
        ))}
    </div>
  )
}
