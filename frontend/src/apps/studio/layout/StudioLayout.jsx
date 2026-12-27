import { useLocation, useNavigate } from 'react-router-dom'
import { Input } from 'antd'
import { BankOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PanelLayout from '@/components/PanelLayout'
import { useCustomerSummary } from '@/hooks/useCustomerSummary'
import { useFieldCounts } from '@/hooks/useField'
import { useTicketCounts } from '@/hooks/useTickets'
import AlertBell from '../components/AlertBell'
import { findParentKey, menuTree, toAntdItems } from '../menu'
import '../studio.css'

export default function StudioLayout() {
  const { t } = useTranslation()
  const { user, can } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()

  // কাস্টমারের প্রোফাইল (/studio/customers/12) মেনুতে "সব কাস্টমার" এর নিচে
  const selected = pathname.replace(/^(\/studio\/customers)\/\d+$/, '$1')
  const parent = findParentKey(selected)
  // অনুমোদনের অপেক্ষায় কয়টা — মেনুতে ব্যাজ
  const { data: approvals } = useQuery({
    queryKey: ['studio', 'approvals-count'],
    queryFn: async () => (await api.get('/studio/approvals/count')).data.data,
    enabled: can('billing.approve'),
    refetchInterval: 120_000,
  })
  // পার্সোনাল bKash/Nagad এ আসা, এখনো অনুমোদন/বাতিল হয়নি এমন SMS — মেনুতে ব্যাজ
  const { data: inbox } = useQuery({
    queryKey: ['studio', 'mfs-summary'],
    queryFn: async () => (await api.get('/studio/mfs/summary')).data.data,
    enabled: can('billing.view'),
    refetchInterval: 120_000,
  })
  // কাউকে দেওয়া হয়নি এমন টিকেট — মেনুতে ব্যাজ
  const { data: tickets } = useTicketCounts(can('tickets.view'))
  // KYC যাচাই বাকি — মেনুতে ব্যাজ
  const { data: customers } = useCustomerSummary(can('customers.view') && can('kyc.view'))
  // নতুন আবেদন ও কাউকে দেওয়া হয়নি এমন কাজ — মেনুতে ব্যাজ
  const { data: field } = useFieldCounts(can('field.view'))

  return (
    <PanelLayout
      items={toAntdItems(menuTree, t, can, {
        '/studio/billing/approvals': approvals?.pending,
        '/studio/billing/mfs-inbox': inbox && inbox.new + inbox.matched,
        '/studio/support/tickets': tickets?.unassigned,
        '/studio/customers/kyc': customers?.kyc_pending,
        '/studio/connection-requests': field?.requests.new,
        '/studio/service-requests': field?.service_requests,
        '/studio/support/work-orders': field?.orders_unassigned,
      })}
      selected={selected}
      parent={parent}
      profile="/studio/profile"
      name={user.name}
      role={user.role_labels?.[0]}
      tools={can('health.view') && <AlertBell />}
      left={(wide, large) => (
        <>
          {large && <span className="st-panel">{t('common.studioPanel')}</span>}
          {wide && (
            <span className="st-pill" title={t('profile.branch')}>
              <BankOutlined /> <span className="st-cut">{user.branch?.name || t('common.allBranches')}</span>
            </span>
          )}
          {can('customers.view') && (
            <Input.Search
              className="st-search"
              placeholder={t('common.search')}
              allowClear={wide}
              enterButton={wide}
              onSearch={(value, _, info) => info?.source !== 'clear' && value.trim() && navigate(`/studio/customers?q=${encodeURIComponent(value.trim())}`)}
            />
          )}
        </>
      )}
    />
  )
}
