import { Form, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'

// ব্রাঞ্চ → জোন → এলাকা (আবেদন, কাস্টমার ছাড়া কাজ)
export default function PlaceFields({ branchRequired = false }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: places } = useCustomerOptions()
  const branchId = Form.useWatch('branch_id', form)
  const zoneId = Form.useWatch('zone_id', form)
  const zones = (places?.zones ?? []).filter((z) => !branchId || z.branch_id === branchId)
  const areas = (places?.areas ?? []).filter((a) => !zoneId || a.zone_id === zoneId)
  const named = (list) => list.map((x) => ({ value: x.id, label: x.name }))
  return (
    <>
      {places?.all_branches && places.branches.length > 1 && (
        <Form.Item name="branch_id" label={t('profile.branch')} rules={branchRequired ? [{ required: true, message: t('login.required') }] : []}>
          <Select allowClear options={named(places.branches)} onChange={() => form.setFieldsValue({ zone_id: undefined, area_id: undefined })} />
        </Form.Item>
      )}
      <Form.Item name="zone_id" label={t('report.zone')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named(zones)} onChange={() => form.setFieldValue('area_id', undefined)} />
      </Form.Item>
      <Form.Item name="area_id" label={t('cust.area')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named(areas)} />
      </Form.Item>
    </>
  )
}
