import { DatePicker, Form } from 'antd'
import dayjs from 'dayjs'
import { pickerTime } from '@/utils/bangla'

// তারিখ ও সময়; মান 'YYYY-MM-DD HH:mm:ss' (সার্ভারের সময়)
export default function WhenField(props) {
  return (
    <Form.Item {...props} getValueProps={(v) => ({ value: v ? dayjs(v) : null })} normalize={(v) => v?.format('YYYY-MM-DD HH:mm:ss') ?? null}>
      <DatePicker showTime={{ format: pickerTime().slice(11), minuteStep: 15 }} format={pickerTime()} style={{ width: '100%' }} />
    </Form.Item>
  )
}
