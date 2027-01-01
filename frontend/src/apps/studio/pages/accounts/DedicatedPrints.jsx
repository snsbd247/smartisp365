import { useState } from 'react'
import { Button, DatePicker } from 'antd'
import { FileProtectOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import Challan63 from '@/components/mushak/Challan63'
import { money } from '@/utils/money'
import { term } from '@/utils/bangla'
import { inWords } from '@/utils/words'
import { amount, DAY, fiscalYear, rangePresets } from './utils'

const BASE = '/studio/accounts/dedicated'
const round = (n) => Math.round(n * 100) / 100

function useInvoice(id) {
  return useQuery({ queryKey: ['studio', 'dedicated-invoice', id], queryFn: async () => (await api.get(`${BASE}/invoices/${id}`)).data.data })
}

const billMonth = (inv) => (['auto', 'month'].includes(inv.generated_by) ? dayjs(inv.period_start).format('MM-YYYY') : null)

function Info({ rows }) {
  return (
    <table style={{ fontSize: 13 }}>
      <tbody>
        {rows
          .filter(([, value]) => value)
          .map(([label, value]) => (
            <tr key={label}>
              <td style={{ paddingRight: 8, whiteSpace: 'nowrap', verticalAlign: 'top' }}>{label}:</td>
              <td>{value}</td>
            </tr>
          ))}
      </tbody>
    </table>
  )
}

// কর্পোরেট ক্লায়েন্টের মাসিক বিল (A4)
export function InvoicePrint({ id, onChallan, onClose }) {
  const { t, i18n } = useTranslation()
  const { can } = useAuth()
  const { data: inv, error } = useInvoice(id)
  const discounted = inv?.discount > 0
  const others = inv ? round(inv.client.balance - inv.due) : 0
  return (
    <PrintModal
      title={inv?.number ?? t('bill.invoice')}
      width={860}
      loading={!inv}
      error={error}
      onClose={onClose}
      extra={
        inv &&
        inv.status !== 'cancelled' &&
        inv.generated_by !== 'opening' &&
        (inv.challan_no || can('accounts.manage')) && (
          <Button key="challan" icon={<FileProtectOutlined />} onClick={() => onChallan(inv)}>
            {t('acc.challan')}
          </Button>
        )
      }
    >
      {inv && (
        <>
          <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 18, margin: '4px 0 12px' }}>{t('acc.invoiceTitle')}</div>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, flexWrap: 'wrap', marginBottom: 12 }}>
            <div style={{ flex: '1 1 300px' }}>
              <div style={{ fontWeight: 700 }}>{inv.client.name}</div>
              <Info
                rows={[
                  [t('acc.contactPerson'), inv.client.contact_person],
                  [t('portal.address'), inv.client.address],
                  [t('login.mobile'), inv.client.mobile],
                  ['BIN', inv.client.bin],
                ]}
              />
            </div>
            <Info
              rows={[
                [t('bill.invoiceNo'), <strong key="n">{inv.number}</strong>],
                [t('acc.forMonth'), billMonth(inv)],
                [t('bill.invoiceDate'), <DateText key="i" value={inv.issue_date} withTime={false} />],
                [t('bill.dueDate'), <DateText key="d" value={inv.due_date} withTime={false} />],
                [t('acc.challanNo'), inv.challan_no],
                [t('common.status'), inv.status === 'cancelled' ? t('status.cancelled') : null],
              ]}
            />
          </div>
          <table className="print-table">
            <thead>
              <tr>
                <th style={{ width: 32 }}>#</th>
                <th>{t('bill.description')}</th>
                <th className="num">{term('Mbps')}</th>
                <th className="num">{t('acc.rate')}</th>
                <th className="num">{t('acc.daysCol')}</th>
                <th className="num">{t('bill.amount')}</th>
              </tr>
            </thead>
            <tbody>
              {inv.items.map((item, i) => (
                <tr key={item.id}>
                  <td>{i + 1}</td>
                  <td>{item.description}</td>
                  <td className="num">{item.mbps ?? ''}</td>
                  <td className="num">{item.mbps ? money(item.rate) : ''}</td>
                  <td className="num">{item.days ?? ''}</td>
                  <td className="num">{money(item.amount)}</td>
                </tr>
              ))}
              {[
                (discounted || inv.vat > 0) && [t('bill.subtotal'), money(inv.subtotal)],
                discounted && [t('bill.discount'), `- ${money(inv.discount)}`],
                inv.vat > 0 && [`${term('VAT')} (${inv.vat_rate}%)`, money(inv.vat)],
                [t('bill.total'), money(inv.total), true],
                inv.paid > 0 && [t('bill.paid'), money(inv.paid)],
                inv.paid > 0 && [t('bill.due'), money(inv.due), true],
              ]
                .filter(Boolean)
                .map(([label, value, strong]) => (
                  <tr key={label} style={{ fontWeight: strong ? 700 : 400 }}>
                    <td colSpan={5} className="num">
                      {label}
                    </td>
                    <td className="num">{value}</td>
                  </tr>
                ))}
            </tbody>
          </table>
          <div style={{ marginTop: 8 }}>
            {t('acc.inWords')}: <strong>{inWords(inv.total, i18n.language)}</strong>
          </div>
          {others > 0 && inv.status !== 'cancelled' && (
            <div style={{ marginTop: 4 }}>
              {t('acc.otherDue')}: {money(others)} · {t('acc.allDue')}: <strong>{money(inv.client.balance)}</strong>
            </div>
          )}
          {inv.note && <div style={{ marginTop: 8 }}>{inv.note}</div>}
          <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 56 }}>
            <div style={{ width: 220, textAlign: 'center', borderTop: '1px solid #8c8c8c', paddingTop: 4 }}>{t('acc.authorizedSign')}</div>
          </div>
        </>
      )}
    </PrintModal>
  )
}

// বিলের ছাড় প্রতিটা লাইনে ভাগ করে VAT ছাড়া দাম ও VAT; পয়সার পার্থক্য শেষ লাইনে
// মূসক-৬.৩: ছকটা শেয়ার্ড (components/mushak/Challan63.jsx), এখানে শুধু ডেডিকেটেড বিলের ঠিকানা
export function ChallanPrint({ id, onClose }) {
  return <Challan63 url={`${BASE}/invoices/${id}/challan`} permission="accounts.manage" onClose={onClose} />
}

// ক্লায়েন্টের হিসাব: বিল, পেমেন্ট ও ব্যালেন্স
export function DedicatedStatement({ client, onClose }) {
  const { t } = useTranslation()
  const [range, setRange] = useState(() => [dayjs().subtract(5, 'month').startOf('month'), dayjs()])
  const params = { from: range[0].format(DAY), to: range[1].format(DAY) }
  const { data, error } = useQuery({
    queryKey: ['studio', 'dedicated-statement', client.id, params],
    queryFn: async () => (await api.get(`${BASE}/clients/${client.id}/statement`, { params })).data.data,
    placeholderData: (previous) => previous,
  })
  return (
    <PrintModal
      title={t('bill.statement')}
      width={900}
      loading={!data}
      error={error}
      onClose={onClose}
      toolbar={
        <DatePicker.RangePicker
          value={range}
          format="DD-MM-YYYY"
          allowClear={false}
          disabledDate={(d) => d.isAfter(dayjs(), 'day')}
          onChange={(value) => value && setRange(value)}
          presets={[...rangePresets(t), { label: t('acc.fiscalYear'), value: fiscalYear() }]}
        />
      }
    >
      {data && (
        <>
          <div style={{ textAlign: 'center', marginBottom: 12 }}>
            <div style={{ fontWeight: 700, fontSize: 16 }}>{t('bill.statementTitle')}</div>
            <div>{data.client.name}</div>
            <DateText value={data.from} withTime={false} /> — <DateText value={data.to} withTime={false} />
          </div>
          <table className="print-table">
            <thead>
              <tr>
                <th>{t('bill.date')}</th>
                <th>{t('bill.description')}</th>
                <th className="num">{t('bill.debit')}</th>
                <th className="num">{t('bill.credit')}</th>
                <th className="num">{t('bill.balance')}</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colSpan={4}>
                  <strong>{t('bill.opening')}</strong>
                </td>
                <td className="num">
                  <Balance value={data.opening} />
                </td>
              </tr>
              {data.rows.map((r) => (
                <tr key={r.id}>
                  <td style={{ whiteSpace: 'nowrap' }}>
                    <DateText value={r.date} withTime={false} />
                  </td>
                  <td>{r.note}</td>
                  <td className="num">{amount(r.debit)}</td>
                  <td className="num">{amount(r.credit)}</td>
                  <td className="num">
                    <Balance value={r.balance} />
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <tr>
                  <td colSpan={5} style={{ textAlign: 'center', color: '#8c8c8c' }}>
                    {t('bill.noEntries')}
                  </td>
                </tr>
              )}
              <tr>
                <td colSpan={2}>
                  <strong>{t('bill.closing')}</strong>
                </td>
                <td className="num">
                  <strong>{money(data.debit)}</strong>
                </td>
                <td className="num">
                  <strong>{money(data.credit)}</strong>
                </td>
                <td className="num">
                  <Balance value={data.closing} strong />
                </td>
              </tr>
            </tbody>
          </table>
        </>
      )}
    </PrintModal>
  )
}
