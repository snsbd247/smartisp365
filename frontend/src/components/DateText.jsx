import dayjs from 'dayjs'

// UI.md §২: DD-MM-YYYY hh:mm A
export default function DateText({ value, withTime = true }) {
  if (!value) return '—'
  return <span style={{ whiteSpace: 'nowrap' }}>{dayjs(value).format(withTime ? 'DD-MM-YYYY hh:mm A' : 'DD-MM-YYYY')}</span>
}
