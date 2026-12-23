import { useState } from 'react'
import { Button } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import WorkOrderDrawer from './WorkOrderDrawer'
import WorkOrderForm from './WorkOrderForm'
import WorkOrderTable from './WorkOrderTable'

// কাস্টমারের প্রোফাইলের "কাজ" ট্যাব
export default function CustomerWork({ customer }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [openId, setOpenId] = useState(null)
  const [creating, setCreating] = useState(false)
  return (
    <>
      <WorkOrderTable
        filters={{ customer_id: customer.id, status: 'all' }}
        hide={['contact']}
        onOpen={(r) => setOpenId(r.id)}
        toolbar={
          can('field.manage') && (
            <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
              {t('field.newOrder')}
            </Button>
          )
        }
      />
      {openId && <WorkOrderDrawer id={openId} onClose={() => setOpenId(null)} />}
      {creating && <WorkOrderForm customer={customer} onClose={() => setCreating(false)} onCreated={(o) => setOpenId(o.id)} />}
    </>
  )
}
