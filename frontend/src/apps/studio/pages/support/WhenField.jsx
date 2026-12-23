import { DatePicker, Form } from 'antd'
import dayjs from 'dayjs'

// তারিখ ও সময়; মান 'YYYY-MM-DD HH:mm:ss' (সার্ভারের সময়)
export default function WhenField(props) {
  return (
    <Form.Item {...props} getValueProps={(v) => ({ value: v ? dayjs(v) : null })} normalize={(v) => v?.format('YYYY-MM-DD HH:mm:ss') ?? null}>
      <DatePicker showTime={{ format: 'hh:mm A', minuteStep: 15 }} format="DD-MM-YYYY hh:mm A" style={{ width: '100%' }} />
    </Form.Item>
  )
}
