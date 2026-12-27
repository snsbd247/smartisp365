import { Button, Col, Divider, Form, Input, InputNumber, Row, Select, Space, Typography } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateField from '@/components/DateField'
import { withNulls } from '@/utils/form'
import { AccDrawer } from '../accounts/shared'
import { useHrmOptions } from './useHrmOptions'
import { term } from '@/utils/bangla'

export default function EmployeeForm({ employee, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: o } = useHrmOptions()
  const required = [{ required: true, message: t('login.required') }]
  const names = (list) => (list ?? []).map((x) => ({ value: x.id, label: x.name }))
  const text = (name, label, props = {}, item = {}) => <Form.Item name={name} label={label} {...item}><Input maxLength={100} {...props} /></Form.Item>
  return (
    <AccDrawer
      title={employee ? t('hr.editEmployee') : t('hr.addEmployee')}
      size={620}
      initialValues={employee ?? { salary_items: [], branch_id: o?.branches.length === 1 ? o.branches[0].id : undefined }}
      onClose={onClose}
      onSubmit={(v) => (employee ? api.put(`/studio/hrm/employees/${employee.id}`, withNulls(v)) : api.post('/studio/hrm/employees', withNulls(v)))}
    >
      <Row gutter={12}>
        <Col xs={24} sm={12}>{text('name', t('common.name'), {}, { rules: required })}</Col>
        <Col xs={24} sm={12}>{text('mobile', t('login.mobile'), { maxLength: 11, inputMode: 'numeric' })}</Col>
        <Col xs={24} sm={12}><Form.Item name="branch_id" label={t('profile.branch')}><Select allowClear options={names(o?.branches)} /></Form.Item></Col>
        <Col xs={24} sm={12}>{text('code', t('hr.code'), { maxLength: 20, placeholder: t('hr.autoCode') })}</Col>
        <Col xs={24} sm={12}><Form.Item name="department_id" label={t('hr.department')}><Select allowClear placeholder={t('hr.fromSetup')} options={names(o?.departments)} /></Form.Item></Col>
        <Col xs={24} sm={12}><Form.Item name="designation_id" label={t('hr.designation')}><Select allowClear placeholder={t('hr.fromSetup')} options={names(o?.designations)} /></Form.Item></Col>
        <Col xs={24} sm={12}><DateField name="join_date" label={t('hr.joinDate')} rules={required} /></Col>
        <Col xs={24} sm={12}><DateField name="left_date" label={t('hr.leftDate')} /></Col>
      </Row>
      <Form.Item name="user_id" label={t('hr.login')} extra={t('hr.loginHelp')}>
        <Select
          allowClear
          showSearch={{ optionFilterProp: 'label' }}
          options={(o?.users ?? []).map((u) => ({ value: u.id, label: `${u.name} (${u.mobile || '—'})`, disabled: u.taken && u.id !== employee?.user_id }))}
        />
      </Form.Item>
      <Row gutter={12}>
        <Col xs={24} sm={12}>{text('device_user_id', t('hr.deviceId'), { maxLength: 20, inputMode: 'numeric' })}</Col>
        <Col xs={24} sm={12}>{text('nid_number', term('NID'), { maxLength: 17, inputMode: 'numeric' })}</Col>
        <Col xs={24} sm={12}>{text('address', t('hr.address'), { maxLength: 255 })}</Col>
        <Col xs={24} sm={12}>{text('emergency_contact', t('hr.emergency'))}</Col>
      </Row>
      {can('payroll.manage') && (
        <>
          <Divider titlePlacement="start">{t('hr.salary')}</Divider>
          <Row gutter={12}>
            <Col xs={24} sm={12}><Form.Item name="basic_salary" label={t('hr.basic')} rules={required}><InputNumber min={0} prefix="৳" style={{ width: '100%' }} /></Form.Item></Col>
            <Col xs={24} sm={12}>{text('bank_account', t('hr.bankAccount'), { maxLength: 200, placeholder: t('hr.bankHint') })}</Col>
            <Col xs={24} sm={12}><Form.Item name="collection_percent" label={t('hr.collectionPercent')}><InputNumber min={0} max={100} step={0.5} suffix="%" style={{ width: '100%' }} /></Form.Item></Col>
            <Col xs={24} sm={12}><Form.Item name="connection_bonus" label={t('hr.connectionBonus')}><InputNumber min={0} prefix="৳" style={{ width: '100%' }} /></Form.Item></Col>
          </Row>
          <Typography.Paragraph type="secondary">{t('hr.commissionHelp')}</Typography.Paragraph>
          <Typography.Text strong>{t('hr.items')}</Typography.Text>
          <Form.List name="salary_items">
            {(fields, { add, remove }) => (
              <div style={{ marginTop: 8 }}>
                {fields.map(({ key, name }) => (
                  <Row key={key} gutter={8}>
                    <Col xs={24} sm={8}><Form.Item name={[name, 'name']} rules={required}><Input maxLength={60} placeholder={t('hr.itemName')} aria-label={t('hr.itemName')} /></Form.Item></Col>
                    <Col xs={7} sm={5}><Form.Item name={[name, 'type']}><Select aria-label={t('common.type')} options={['earning', 'deduction'].map((v) => ({ value: v, label: t(`hr.${v}`) }))} /></Form.Item></Col>
                    <Col xs={7} sm={5}><Form.Item name={[name, 'calc']}><Select aria-label={t('hr.calc')} options={['fixed', 'percent'].map((v) => ({ value: v, label: t(`hr.${v}`) }))} /></Form.Item></Col>
                    <Col xs={7} sm={4}><Form.Item name={[name, 'amount']} rules={required}><InputNumber min={0} aria-label={t('bill.amount')} style={{ width: '100%' }} /></Form.Item></Col>
                    <Col xs={3} sm={2}><Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(name)} /></Col>
                  </Row>
                ))}
                <Space><Button size="small" icon={<PlusOutlined />} onClick={() => add({ type: 'earning', calc: 'fixed' })}>{t('hr.addItem')}</Button></Space>
              </div>
            )}
          </Form.List>
        </>
      )}
      <Form.Item name="note" label={t('inv.note')} style={{ marginTop: 16 }}><Input.TextArea rows={2} maxLength={500} /></Form.Item>
    </AccDrawer>
  )
}
