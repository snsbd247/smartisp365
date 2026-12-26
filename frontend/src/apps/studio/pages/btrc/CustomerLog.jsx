import dayjs from 'dayjs'
import { Checkbox, Col, DatePicker, Form } from 'antd'
import { useTranslation } from 'react-i18next'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import SearchPage from './SearchPage'
import { FORMAT } from './shared'

// Studio → BTRC লগ → কাস্টমার লগ: কে কখন কোন IP তে ছিল, চাইলে কোথায় কোথায় গেছে
export default function CustomerLog() {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <SearchPage
      title={t('menu.customerLog')}
      url="/studio/btrc/lookup/customer"
      initialValues={{ period: [dayjs().subtract(1, 'day').startOf('day'), dayjs().endOf('day')] }}
      toBody={({ period, ...v }) => ({ ...v, nat: !!v.nat, from: period[0].format(FORMAT), to: period[1].format(FORMAT) })}
    >
      <Col xs={24} md={10}>
        <Form.Item name="customer_id" label={t('dashboard.customer')} rules={required}>
          <CustomerSearchSelect />
        </Form.Item>
      </Col>
      <Col xs={24} md={10}>
        <Form.Item name="period" label={t('btrc.period')} rules={required}>
          <DatePicker.RangePicker showTime format="DD-MM-YYYY HH:mm" style={{ width: '100%' }} />
        </Form.Item>
      </Col>
      <Col xs={24} md={4}>
        <Form.Item name="nat" valuePropName="checked" label={t('btrc.withNat')} tooltip={t('btrc.withNatHelp')}>
          <Checkbox>{t('common.yes')}</Checkbox>
        </Form.Item>
      </Col>
    </SearchPage>
  )
}
