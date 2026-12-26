import dayjs from 'dayjs'

// UI.md §২: DD-MM-YYYY hh:mm A
export default function DateText({ value, withTime = true, seconds }) {
  if (!value) return '—'
  return <span style={{ whiteSpace: 'nowrap' }}>{dayjs(value).format(withTime ? (seconds ? 'DD-MM-YYYY hh:mm:ss A' : 'DD-MM-YYYY hh:mm A') : 'DD-MM-YYYY')}</span>
}
