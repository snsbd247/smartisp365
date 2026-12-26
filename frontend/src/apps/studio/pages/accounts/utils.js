import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'
import { money } from '@/utils/money'

export const ACCOUNT_TYPES = ['asset', 'liability', 'equity', 'income', 'expense']
export const SUBTYPES = { asset: ['current', 'fixed'], liability: ['current', 'long'], equity: [], income: ['operating', 'other', 'contra'], expense: ['direct', 'operating'] }
export const TYPE_COLORS = { asset: 'blue', liability: 'orange', equity: 'purple', income: 'green', expense: 'red' }
export const MONEY_TYPES = ['cash', 'bank', 'mobile', 'gateway']
export const MONEY_METHODS = ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'upay', 'gw_bkash', 'gw_nagad', 'gw_sslcommerz', 'gw_test']
export const VOUCHER_TYPES = ['expense', 'income', 'transfer', 'journal', 'refund']
export const VOUCHER_COLORS = { expense: 'red', income: 'green', transfer: 'blue', journal: 'purple', refund: 'orange' }
export const VOUCHER_STATUSES = ['approved', 'pending', 'rejected', 'cancelled']
export const ENTRY_TYPES = ['invoice', 'payment', 'reversal', 'waiver', 'refund', 'reseller', 'vendor', 'purchase', 'stock', 'sale', 'deposit', 'expense', 'income', 'transfer', 'journal', 'settlement', 'payroll', 'opening']

export const DAY = 'YYYY-MM-DD'
export const today = () => dayjs().format(DAY)
export const noFuture = (d) => d.isAfter(dayjs(), 'day')
// ডেবিট/ক্রেডিটের ঘর: শূন্য হলে ফাঁকা
export const amount = (value) => (value ? money(value) : '')

// ফর্মের তালিকা: হিসাবের খাত ও টাকার হিসাব (ব্যালেন্সসহ)
export function useAccountOptions() {
  return useQuery({
    queryKey: ['studio', 'account-options'],
    queryFn: async () => (await api.get('/studio/accounts/options')).data.data,
    staleTime: 30_000,
  })
}

export function useAccountSettings() {
  return useQuery({
    queryKey: ['studio', 'account-settings'],
    queryFn: async () => (await api.get('/studio/accounts/settings')).data.data,
    staleTime: 60_000,
  })
}

/** খাতের তালিকা ধরন অনুযায়ী ভাগ করে; types এর ক্রমে। manual = হাতে লেখা যায় এমন, cash = টাকার হিসাবও */
export function accountGroups(accounts = [], t, { types = ACCOUNT_TYPES, manual = true, cash = false } = {}) {
  return types
    .map((type) => ({
      label: t(`acc.types.${type}`),
      title: type,
      options: accounts
        .filter((a) => a.type === type && (!manual || a.selectable) && (cash || a.subtype !== 'cash'))
        .map((a) => ({ value: a.id, label: `${a.name} · ${a.code}` })),
    }))
    .filter((group) => group.options.length)
}

export const rangePresets = (t) => [
  { label: t('report.thisMonth'), value: [dayjs().startOf('month'), dayjs()] },
  { label: t('report.lastMonth'), value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')] },
  { label: t('report.last30'), value: [dayjs().subtract(29, 'day'), dayjs()] },
]

// বাংলাদেশের অর্থবছর: জুলাই–জুন
export const fiscalYear = () => {
  const now = dayjs()
  const start = now.month() >= 6 ? now.startOf('year').month(6) : now.subtract(1, 'year').startOf('year').month(6)
  return [start.startOf('month'), now]
}
