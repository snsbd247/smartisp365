import { Button, Checkbox, Col, Divider, Form, Input, InputNumber, Row, Select, Switch } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { AccDrawer } from '../accounts/shared'

// বিভাগ, পদ, ছুটির ধরন, অফিসের সময় ও বেতন কাটার নিয়ম
export default function SetupDrawer({ options, onClose }) {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  const s = (name) => ['settings', name]
  return (
    <AccDrawer
      title={t('hr.setup')}
      size={600}
      initialValues={{ departments: options.departments.map((d) => d.name), designations: options.designations.map((d) => d.name), leave_types: options.leave_types, settings: options.settings }}
      onClose={onClose}
      onSubmit={(v) => api.put('/studio/hrm/setup', { ...v, leave_types: v.leave_types.map((x) => ({ id: x.id, name: x.name, days_per_year: x.days_per_year ?? 0, is_paid: !!x.is_paid, is_active: !!x.is_active })) })}
    >
      <Form.Item name="departments" label={t('hr.departments')} extra={t('hr.tagsHelp')}><Select mode="tags" open={false} suffix={null} /></Form.Item>
      <Form.Item name="designations" label={t('hr.designations')}><Select mode="tags" open={false} suffix={null} /></Form.Item>
      <Divider titlePlacement="start">{t('hr.officeTime')}</Divider>
      <Row gutter={12}>
        <Col span={8}><Form.Item name={s('office_start')} label={t('hr.start')} rules={required}><Input type="time" /></Form.Item></Col>
        <Col span={8}><Form.Item name={s('office_end')} label={t('hr.end')} rules={required}><Input type="time" /></Form.Item></Col>
        <Col span={8}><Form.Item name={s('late_after')} label={t('hr.lateAfter')} rules={required}><InputNumber min={0} max={240} suffix={t('hr.min')} style={{ width: '100%' }} /></Form.Item></Col>
      </Row>
      <Form.Item name={s('weekly_off')} label={t('hr.weeklyOff')}>
        <Checkbox.Group options={[6, 0, 1, 2, 3, 4, 5].map((d) => ({ value: d, label: t(`hr.week.${d}`) }))} />
      </Form.Item>
      <Form.Item name={s('gps_required')} label={t('hr.gpsRequired')} valuePropName="checked"><Switch /></Form.Item>
      <Form.Item name={s('gps_radius')} label={t('hr.gpsRadius')} extra={t('hr.gpsRadiusHelp')} rules={required}><InputNumber min={0} max={100000} suffix={t('hr.meter')} style={{ width: 180 }} /></Form.Item>
      <Divider titlePlacement="start">{t('hr.cutRules')}</Divider>
      <Form.Item name={s('deduct_absent')} label={t('hr.deductAbsent')} extra={t('hr.deductAbsentHelp')} valuePropName="checked"><Switch /></Form.Item>
      <Form.Item name={s('late_days')} label={t('hr.lateDays')} extra={t('hr.lateDaysHelp')} rules={required}><InputNumber min={0} max={31} style={{ width: 180 }} /></Form.Item>
      <Divider titlePlacement="start">{t('hr.leaveTypes')}</Divider>
      <Form.List name="leave_types">
        {(fields, { add }) => (
          <>
            {fields.map(({ key, name }) => (
              <Row key={key} gutter={8} align="middle">
                <Form.Item name={[name, 'id']} hidden><Input /></Form.Item>
                <Col span={9}><Form.Item name={[name, 'name']} rules={required}><Input maxLength={60} aria-label={t('common.name')} /></Form.Item></Col>
                <Col span={6}><Form.Item name={[name, 'days_per_year']}><InputNumber min={0} max={366} suffix={t('hr.dayUnit')} aria-label={t('hr.perYear')} style={{ width: '100%' }} /></Form.Item></Col>
                <Col span={5}><Form.Item name={[name, 'is_paid']} valuePropName="checked"><Checkbox>{t('hr.paid')}</Checkbox></Form.Item></Col>
                <Col span={4}><Form.Item name={[name, 'is_active']} valuePropName="checked"><Checkbox>{t('hr.on')}</Checkbox></Form.Item></Col>
              </Row>
            ))}
            <Button size="small" icon={<PlusOutlined />} onClick={() => add({ days_per_year: 0, is_paid: true, is_active: true })}>{t('common.add')}</Button>
          </>
        )}
      </Form.List>
    </AccDrawer>
  )
}
