import { Form, Input, Select } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { NODE_TYPES } from '@/components/gis/constants'
import { useGisMap } from '@/components/gis/useGisMap'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'

// জায়গা যোগ/পরিবর্তন; splitCable দিলে সেই ক্যাবলের মাঝে বসে (ক্যাবল দুই ভাগ)
export default function NodeForm({ node, splitCable, onClose, onSaved }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: map } = useGisMap()
  const { data: options } = useCustomerOptions()
  const olts = (map?.olts ?? []).filter((o) => !o.node_id || o.id === node.network_device_id)

  return (
    <FormDrawer
      title={t(splitCable ? 'gis.insertHere' : node.id ? 'gis.editPoint' : 'gis.addPoint')}
      initialValues={{ type: 'joint_box', ...node }}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = { ...withNulls(values), lat: node.lat, lng: node.lng }
        const res = splitCable
          ? await api.post(`/studio/gis/cables/${splitCable.id}/split`, body)
          : node.id
            ? await api.put(`/studio/gis/nodes/${node.id}`, body)
            : await api.post('/studio/gis/nodes', body)
        queryClient.invalidateQueries({ queryKey: ['gis'] })
        onSaved?.(res.data.data.node_id ?? res.data.data.id)
        return res
      }}
    >
      <Form.Item name="type" label={t('common.type')} rules={[{ required: true }]}>
        <Select options={NODE_TYPES.map((value) => ({ value, label: t(`gis.types.${value}`) }))} />
      </Form.Item>
      <Form.Item noStyle shouldUpdate={(a, b) => a.type !== b.type}>
        {({ getFieldValue }) =>
          getFieldValue('type') === 'olt' && (
            <Form.Item name="network_device_id" label={t('gis.oltDevice')} extra={t('gis.oltDeviceHelp')}>
              <Select allowClear options={olts.map((o) => ({ value: o.id, label: o.name }))} />
            </Form.Item>
          )
        }
      </Form.Item>
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} placeholder={t('gis.nameHint')} />
      </Form.Item>
      {options?.all_branches && options.branches.length > 1 && (
        <Form.Item name="branch_id" label={t('profile.branch')} extra={t('gis.branchHelp')}>
          <Select allowClear options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
        </Form.Item>
      )}
      <Form.Item name="address" label={t('gis.address')}>
        <Input maxLength={300} />
      </Form.Item>
      <Form.Item name="notes" label={t('cust.notes')}>
        <Input.TextArea rows={2} maxLength={1000} />
      </Form.Item>
    </FormDrawer>
  )
}
