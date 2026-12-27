import { AutoComplete, Form, Input, InputNumber, Radio } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { CABLE_STATUSES, CORE_COUNTS } from '@/components/gis/constants'
import { withNulls } from '@/utils/form'
import { term } from '@/utils/bangla'

// ক্যাবলের তথ্য। নতুন হলে দুই মাথা ও রাস্তা ম্যাপে আঁকা থেকে আসে।
export default function CableForm({ cable, onClose, onSaved }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t(cable.id ? 'gis.editCable' : 'gis.addCable')}
      initialValues={{ status: 'active', ...cable, core_count: cable.core_count ? String(cable.core_count) : '12' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = { ...withNulls(values), core_count: Number(values.core_count), from_node_id: cable.from_node_id, to_node_id: cable.to_node_id, path: cable.path ?? [] }
        const res = cable.id ? await api.put(`/studio/gis/cables/${cable.id}`, body) : await api.post('/studio/gis/cables', body)
        queryClient.invalidateQueries({ queryKey: ['gis'] })
        onSaved?.(res.data.data.id)
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} placeholder={t('gis.cableNameHint')} />
      </Form.Item>
      <Form.Item name="core_count" label={t('gis.coreCount')} rules={[{ required: true, pattern: /^\d+$/, message: t('gis.coreCountHelp') }]}>
        <AutoComplete options={CORE_COUNTS.map((n) => ({ value: String(n) }))} inputMode="numeric" />
      </Form.Item>
      <Form.Item name="status" label={t('common.status')}>
        <Radio.Group optionType="button" options={CABLE_STATUSES.map((value) => ({ value, label: t(`gis.cableStatus.${value}`) }))} />
      </Form.Item>
      <Form.Item name="length_m" label={t('gis.realLength')} extra={t('gis.realLengthHelp')}>
        <InputNumber min={1} max={500000} style={{ width: '100%' }} suffix={term('m')} />
      </Form.Item>
      <Form.Item name="notes" label={t('cust.notes')}>
        <Input.TextArea rows={2} maxLength={1000} />
      </Form.Item>
    </FormDrawer>
  )
}
