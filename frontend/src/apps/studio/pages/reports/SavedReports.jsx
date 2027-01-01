import { useState } from 'react'
import { App, Button, Form, Input, Popconfirm, Select, Space, Switch, Tag } from 'antd'
import { DeleteOutlined, SaveOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import FormDrawer from '@/components/FormDrawer'

// সেভ করা রিপোর্ট: এখনকার রিপোর্ট, ফিল্টার, সময়কাল ও কলাম নাম দিয়ে রেখে দেওয়া, পরে এক ক্লিকে ফিরিয়ে আনা
export default function SavedReports({ report, filters, picked, period, onLoad }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [saving, setSaving] = useState(false)
  const [loaded, setLoaded] = useState(null) // এখন যে সেভ করা রিপোর্ট খোলা
  const { data: list } = useQuery({
    queryKey: ['studio', 'report-templates'],
    queryFn: async () => (await api.get('/studio/reports/templates')).data.data,
  })

  const mine = list?.find((r) => r.id === loaded)?.mine
  const pick = (id) => {
    const found = list?.find((r) => r.id === id)
    setLoaded(id ?? null)
    if (found) onLoad(found)
  }

  async function remove() {
    try {
      const res = await api.delete(`/studio/reports/templates/${loaded}`)
      message.success(res.data.message)
      setLoaded(null)
      queryClient.invalidateQueries({ queryKey: ['studio', 'report-templates'] })
    } catch (e) {
      message.error(apiErrorMessage(e))
    }
  }

  return (
    <Space wrap>
      <Select
        allowClear
        showSearch={{ optionFilterProp: 'label' }}
        style={{ width: 220 }}
        placeholder={t('report.saved')}
        value={loaded}
        onChange={pick}
        options={(list ?? []).map((r) => ({
          value: r.id,
          label: r.name,
          title: `${t(`report.titles.${r.report}`)}${r.by ? ` · ${r.by}` : ''}`,
        }))}
      />
      {loaded && !mine && <Tag>{list?.find((r) => r.id === loaded)?.by}</Tag>}
      <Button icon={<SaveOutlined />} onClick={() => setSaving(true)}>
        {t('report.saveView')}
      </Button>
      {loaded && mine && (
        <Popconfirm title={t('common.delete')} description={t('common.cannotUndo')} okText={t('common.yes')} cancelText={t('common.no')} onConfirm={remove}>
          <Button danger icon={<DeleteOutlined />} aria-label={t('common.delete')} />
        </Popconfirm>
      )}
      {saving && (
        <SaveForm
          report={report}
          body={{ report, params: filters, columns: picked?.length ? picked : null, period }}
          onClose={() => setSaving(false)}
          onSaved={(id) => setLoaded(id)}
        />
      )}
    </Space>
  )
}

function SaveForm({ report, body, onClose, onSaved }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('report.saveView')}
      initialValues={{ name: t(`report.titles.${report}`), is_shared: false }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post('/studio/reports/templates', { ...body, ...values })
        queryClient.invalidateQueries({ queryKey: ['studio', 'report-templates'] })
        onSaved(res.data.data.id)
        return res
      }}
    >
      <Form.Item name="name" label={t('report.savedName')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={120} />
      </Form.Item>
      <Form.Item name="note" label={t('report.savedNote')}>
        <Input.TextArea rows={2} maxLength={255} />
      </Form.Item>
      <Form.Item name="is_shared" label={t('report.shareAll')} extra={t('report.shareHelp')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}
