import { useState } from 'react'
import { Button } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import TicketDrawer from './TicketDrawer'
import TicketFormDrawer from './TicketFormDrawer'
import TicketTable from './TicketTable'

// কাস্টমারের প্রোফাইলের "টিকেট" ট্যাব: তার সব টিকেট, নতুন টিকেট
export default function CustomerTickets({ customer }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [openId, setOpenId] = useState(null)
  const [creating, setCreating] = useState(false)

  return (
    <>
      <TicketTable
        url="/studio/tickets"
        queryKey={['studio', 'tickets']}
        filters={{ customer_id: customer.id, status: 'all' }}
        hide={['customer']}
        onOpen={(r) => setOpenId(r.id)}
        toolbar={
          can('tickets.manage') && (
            <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
              {t('ticket.new')}
            </Button>
          )
        }
      />
      {openId && <TicketDrawer id={openId} onClose={() => setOpenId(null)} />}
      {creating && <TicketFormDrawer customer={customer} onClose={() => setCreating(false)} onCreated={(ticket) => setOpenId(ticket.id)} />}
    </>
  )
}
