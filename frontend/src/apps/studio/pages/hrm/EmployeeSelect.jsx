import { Form, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import { employeeOptions, useHrmOptions } from './useHrmOptions'

export default function EmployeeSelect({ name = 'employee_id', ...item }) {
  const { t } = useTranslation()
  const { data } = useHrmOptions()
  return (
    <Form.Item name={name} label={t('hr.employee')} rules={[{ required: true, message: t('login.required') }]} {...item}>
      <Select showSearch={{ optionFilterProp: 'label' }} options={employeeOptions(data?.employees)} />
    </Form.Item>
  )
}
