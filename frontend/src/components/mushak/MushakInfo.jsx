// মূসক ছকের "নাম: মান" সারি — ছকগুলোতে একই চেহারা রাখার জন্য
export default function MushakInfo({ rows }) {
  return (
    <table style={{ fontSize: 13 }}>
      <tbody>
        {rows
          .filter(([, value]) => value)
          .map(([label, value]) => (
            <tr key={label}>
              <td style={{ paddingRight: 8, whiteSpace: 'nowrap', verticalAlign: 'top' }}>{label}:</td>
              <td>{value}</td>
            </tr>
          ))}
      </tbody>
    </table>
  )
}
