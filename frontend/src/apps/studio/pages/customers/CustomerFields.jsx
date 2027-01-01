import { Col, Form, Input, InputNumber, Row, Select } from 'antd'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import DateField from '@/components/DateField'
import NidScanButton from '@/components/NidScanButton'
import { term } from '@/utils/bangla'

const MOBILE = /^(\+?88)?01[3-9][\d\s-]{8,10}$/

// নতুন কাস্টমার ও এডিটের একই ঘর। office = false হলে (রিসেলার প্যানেল) কোড, রিসেলার, নোট ইত্যাদি বাদ। span = প্রশস্ত পর্দায় এক ঘরের প্রস্থ (২৪ এর মধ্যে)
export default function CustomerFields({ options, customer, span = 24, office = true }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const branch = Form.useWatch('branch_id', form)
  const zone = Form.useWatch('zone_id', form)
  const required = [{ required: true, message: t('login.required') }]
  const mobile = { pattern: MOBILE, message: t('cust.mobileInvalid') }

  // নিষ্ক্রিয়গুলো বাদ, তবে আগে থেকে বাছা থাকলে দেখায়
  const named = (list, current) => list.filter((x) => x.status === 'active' || x.id === current).map((x) => ({ value: x.id, label: x.name }))
  const areas = options.areas.filter((a) => a.zone_id === zone)
  const areaOptions = areas
    .filter((a) => !a.parent_id)
    .flatMap((a) => [a, ...areas.filter((c) => c.parent_id === a.id).map((c) => ({ ...c, name: `${a.name} → ${c.name}` }))])

  const field = (node) => (
    <Col xs={24} md={span}>
      {node}
    </Col>
  )
  const search = { showSearch: { optionFilterProp: 'label' } }

  return (
    <Row gutter={16}>
      {field(
        <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
          <Input maxLength={150} />
        </Form.Item>,
      )}
      {field(
        <Form.Item name="mobile" label={t('login.mobile')} rules={[...required, mobile]}>
          <Input inputMode="tel" placeholder={term('01XXXXXXXXX')} />
        </Form.Item>,
      )}
      {field(
        <Form.Item name="alt_mobile" label={t('cust.altMobile')} rules={[mobile]}>
          <Input inputMode="tel" placeholder={term('01XXXXXXXXX')} />
        </Form.Item>,
      )}
      {field(
        <Form.Item name="father_name" label={t('cust.fatherName')}>
          <Input maxLength={150} />
        </Form.Item>,
      )}
      {field(
        <Form.Item
          name="nid_number"
          label={t('cust.nid')}
          extra={customer?.nid_masked && t('cust.nidKeep', { nid: customer.nid_masked })}
          rules={[{ pattern: /^(\d{10}|\d{13}|\d{17})$/, message: t('cust.nidInvalid') }]}
        >
          <Input
            inputMode="numeric"
            maxLength={17}
            addonAfter={<NidScanButton type="link" size="small" onFound={(nid) => form.setFieldsValue({ nid_number: nid })} />}
          />
        </Form.Item>,
      )}
      {field(<DateField name="dob" label={t('cust.dob')} disabledDate={(d) => d.isAfter(dayjs())} />)}
      {options.all_branches &&
        field(
          <Form.Item name="branch_id" label={t('locations.branch')} rules={required}>
            <Select {...search} options={named(options.branches, customer?.branch_id)} onChange={() => form.setFieldsValue({ zone_id: undefined, area_id: undefined })} />
          </Form.Item>,
        )}
      {field(
        <Form.Item name="zone_id" label={t('locations.zone')}>
          <Select
            {...search}
            allowClear
            options={named(options.zones.filter((z) => z.branch_id === (branch ?? options.branches[0]?.id)), customer?.zone_id)}
            onChange={() => form.setFieldsValue({ area_id: undefined })}
          />
        </Form.Item>,
      )}
      {field(
        <Form.Item name="area_id" label={t('locations.area')}>
          <Select {...search} allowClear disabled={!zone} options={named(areaOptions, customer?.area_id)} />
        </Form.Item>,
      )}
      <Col span={24}>
        <Form.Item name="address" label={t('portal.address')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
          <Input.TextArea rows={2} maxLength={500} />
        </Form.Item>
      </Col>
      {field(
        <Form.Item name="email" label={t('profile.email')}>
          <Input inputMode="email" />
        </Form.Item>,
      )}
      {office && field(
        <Form.Item name="reseller_id" label={t('menu.resellers')}>
          <Select {...search} allowClear options={named(options.resellers, customer?.reseller_id)} />
        </Form.Item>,
      )}
      {office && field(<DateField name="connection_date" label={t('cust.connectionDate')} />)}
      {office && field(
        <Form.Item name="code" label={t('cust.code')} extra={!customer && t('cust.codeHelp')}>
          <Input maxLength={20} />
        </Form.Item>,
      )}
      {office && field(
        <Form.Item name="referrer" label={t('cust.referrer')}>
          <Input maxLength={150} />
        </Form.Item>,
      )}
      {field(
        <Form.Item label={t('cust.gps')} extra={t('cust.gpsHelp')}>
          <div style={{ display: 'flex', gap: 8 }}>
            <Form.Item name="lat" noStyle>
              <InputNumber min={-90} max={90} placeholder="23.8103" style={{ width: '50%' }} />
            </Form.Item>
            <Form.Item name="lng" noStyle>
              <InputNumber min={-180} max={180} placeholder="90.4125" style={{ width: '50%' }} />
            </Form.Item>
          </div>
        </Form.Item>,
      )}
      {office && (
        <Col span={24}>
          <Form.Item name="notes" label={t('cust.notes')}>
            <Input.TextArea rows={2} maxLength={2000} />
          </Form.Item>
        </Col>
      )}
    </Row>
  )
}
