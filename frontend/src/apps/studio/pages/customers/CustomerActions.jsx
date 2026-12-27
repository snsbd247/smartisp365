import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { App } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import RowActions from '@/components/RowActions'
import { useAction } from '@/hooks/useAction'
import StatementModal from '../billing/StatementModal'
import CustomerFormModal from './CustomerFormModal'
import EditCustomerDrawer from './EditCustomerDrawer'

// কাস্টমারের যেকোনো তালিকার (সব কাস্টমার, KYC) সারির বাটন
export default function CustomerActions({ customer: c }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message } = App.useApp()
  const { confirm } = useAction()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(null) // { type: edit / form / statement, customer }
  const manage = can('customers.manage')
  const close = () => setOpen(null)

  // তালিকায় সব তথ্য থাকে না, তাই এডিট ও ফর্মের আগে পুরো কাস্টমার আনা
  async function load(type) {
    try {
      const res = await queryClient.fetchQuery({ queryKey: ['studio', 'customer', String(c.id)], queryFn: async () => (await api.get(`/studio/customers/${c.id}`)).data.data })
      setOpen({ type, customer: res })
    } catch (e) {
      message.error(apiErrorMessage(e))
    }
  }

  const setLine = (s, active) => {
    const name = `${c.name} (${s.username || s.package})`
    return confirm({
      title: t(active ? 'cust.activateConfirm' : 'cust.suspendConfirm', { name }),
      danger: !active,
      request: () => api.put(`/studio/services/${s.id}/status`, { status: active ? 'active' : 'suspended' }),
    })
  }
  const lines = manage ? c.services.filter((s) => ['active', 'suspended'].includes(s.status)) : []
  const only = lines.length === 1 ? lines[0] : null

  const more = [
    can('billing.view') && { key: 'statement', label: t('bill.statement'), onClick: () => setOpen({ type: 'statement', customer: c }) },
    // একাধিক কানেকশন থাকলে কোনটা চালু/বন্ধ হবে তা মেনুতে আলাদা
    ...(only ? [] : lines.map((s) => ({ key: `s${s.id}`, label: `${s.username || s.package}: ${t(s.status === 'active' ? 'cust.suspend' : 'cust.activate')}`, danger: s.status === 'active', onClick: () => setLine(s, s.status !== 'active') }))),
    ...(manage
      ? ['active', 'free', 'left']
          .filter((s) => (s === 'active' ? ['free', 'left'].includes(c.status) : s !== c.status))
          .map((status) => ({
            key: status,
            label: t(`cust.makeStatus.${status}`),
            danger: status === 'left',
            onClick: () =>
              confirm({
                title: t(`cust.statusConfirm.${status}`, { name: c.name }),
                content: t(`cust.statusHelp.${status}`),
                danger: status === 'left',
                request: () => api.put(`/studio/customers/${c.id}/status`, { status }),
              }),
          }))
      : []),
  ]

  return (
    <>
      <RowActions
        onView={() => navigate(`/studio/customers/${c.id}`)}
        onEdit={manage && (() => load('edit'))}
        onPrint={() => load('form')}
        toggle={only && { active: only.status === 'active', request: (active) => api.put(`/studio/services/${only.id}/status`, { status: active ? 'active' : 'suspended' }), name: `${c.name} (${only.username || only.package})`, help: t('cust.suspendHelp') }}
        remove={manage && { title: t('cust.deleteTitle', { name: c.name }), url: `/studio/customers/${c.id}` }}
        tuck
        more={more}
      />
      {open?.type === 'edit' && <EditCustomerDrawer customer={open.customer} onClose={close} />}
      {open?.type === 'form' && <CustomerFormModal autoPrint customer={open.customer} onClose={close} />}
      {open?.type === 'statement' && <StatementModal customer={open.customer} onClose={close} />}
    </>
  )
}
