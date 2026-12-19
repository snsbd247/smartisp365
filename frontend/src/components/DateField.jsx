import { DatePicker, Form } from 'antd'
import dayjs from 'dayjs'

// ফর্মে তারিখ; মান সবসময় 'YYYY-MM-DD' লেখা হিসেবে থাকে (API যা চায়)
export default function DateField({ disabledDate, allowClear = true, ...item }) {
  return (
    <Form.Item
      {...item}
      getValueProps={(value) => ({ value: value ? dayjs(value) : null })}
      normalize={(value) => value?.format('YYYY-MM-DD') ?? null}
    >
      <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} disabledDate={disabledDate} allowClear={allowClear} />
    </Form.Item>
  )
}
