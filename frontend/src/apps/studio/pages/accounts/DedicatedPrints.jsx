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
import { useAction } from '@/hooks/useAction'
import { money } from '@/utils/money'
import { term } from '@/utils/bangla'
import { inWords } from '@/utils/words'
import { amount, DAY, fiscalYear, rangePresets } from './utils'

const BASE = '/studio/accounts/dedicated'
const plain = (n) => Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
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
function challanLines(inv) {
  const net = round(inv.subtotal - inv.discount)
  const lines = inv.items.map((item) => ({ ...item, net: inv.subtotal > 0 ? round((item.amount * net) / inv.subtotal) : 0 }))
  const fix = (key, total) => {
    const last = lines[lines.length - 1]
    last[key] = round(last[key] + total - lines.reduce((s, l) => s + l[key], 0))
  }
  fix('net', net)
  lines.forEach((l) => (l.tax = round((l.net * inv.vat_rate) / 100)))
  fix('tax', inv.vat)
  return lines
}

// মূসক-৬.৩ (কর চালানপত্র): সরকারি ছকের লেখা, তাই প্যানেলের ভাষা যা-ই হোক সবসময় বাংলায়
export function ChallanPrint({ id, onClose }) {
  const { t, i18n } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const { data: inv, error } = useInvoice(id)
  const [busy, setBusy] = useState(false)
  const issued = !!inv?.challan_no

  async function issue() {
    setBusy(true)
    await run(() => api.post(`${BASE}/invoices/${id}/challan`))
    setBusy(false)
  }

  const lines = inv ? challanLines(inv) : []
  const sum = (key) => round(lines.reduce((s, l) => s + l[key], 0))
  return (
    <PrintModal title={t('acc.challanTitle')} width={1060} loading={!inv} error={error} header={false} onClose={onClose}>
      {inv && !issued && (
        <div style={{ textAlign: 'center', padding: 24 }}>
          <p>{t('acc.challanHelp')}</p>
          {can('accounts.manage') && (
            <Button type="primary" loading={busy} icon={<FileProtectOutlined />} onClick={issue}>
              {t('acc.issueChallan')}
            </Button>
          )}
        </div>
      )}
      {inv && issued && (
        <div style={{ fontSize: 13 }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <div style={{ flex: 1 }} />
            <div style={{ textAlign: 'center', flex: 3 }}>
              <div style={{ fontWeight: 700 }}>{t('acc.mushak.government')}</div>
              <div style={{ fontWeight: 700 }}>{t('acc.mushak.board')}</div>
              <div style={{ fontWeight: 700, fontSize: 16, marginTop: 6 }}>{t('acc.mushak.title')}</div>
              <div>{t('acc.mushak.rule')}</div>
            </div>
            <div style={{ flex: 1, textAlign: 'right' }}>
              <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{t('acc.mushak.form')}</span>
            </div>
          </div>
          <div style={{ margin: '12px 0' }}>
            <Info
              rows={[
                [t('acc.mushak.sellerName'), inv.seller.name || t('app.name')],
                [t('acc.mushak.sellerBin'), inv.seller.bin || '………………………………'],
                [t('acc.mushak.sellerAddress'), inv.seller.address],
              ]}
            />
          </div>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 24, flexWrap: 'wrap', marginBottom: 12 }}>
            <div style={{ flex: '1 1 360px' }}>
              <Info
                rows={[
                  [t('acc.mushak.buyerName'), inv.client.name],
                  [t('acc.mushak.buyerBin'), inv.client.bin || '—'],
                  [t('acc.mushak.buyerAddress'), inv.client.address || '—'],
                  [t('acc.mushak.destination'), inv.client.address || '—'],
                ]}
              />
            </div>
            <Info
              rows={[
                [t('acc.mushak.number'), <strong key="n">{inv.challan_no}</strong>],
                [t('acc.mushak.date'), dayjs(inv.challan_at).format('DD-MM-YYYY')],
                [t('acc.mushak.time'), dayjs(inv.challan_at).format('hh:mm A')],
                [t('acc.mushak.bill'), inv.number],
              ]}
            />
          </div>
          <div style={{ overflowX: 'auto' }}>
            <table className="print-table print-wide">
              <thead>
                <tr>
                  <th>{t('acc.mushak.serial')}</th>
                  <th>{t('acc.mushak.description')}</th>
                  <th>{t('acc.mushak.unit')}</th>
                  <th>{t('acc.mushak.quantity')}</th>
                  <th>{t('acc.mushak.unitPrice')}</th>
                  <th>{t('acc.mushak.price')}</th>
                  <th>{t('acc.mushak.sdRate')}</th>
                  <th>{t('acc.mushak.sd')}</th>
                  <th>{t('acc.mushak.vatRate')}</th>
                  <th>{t('acc.mushak.vat')}</th>
                  <th>{t('acc.mushak.total')}</th>
                </tr>
              </thead>
              <tbody>
                {lines.map((l, i) => (
                  <tr key={l.id}>
                    <td>{i + 1}</td>
                    <td>{l.description}</td>
                    <td>{l.mbps ? term('Mbps') : t('acc.mushak.service')}</td>
                    <td className="num">{l.mbps ?? 1}</td>
                    <td className="num">{plain(l.net / (l.mbps || 1))}</td>
                    <td className="num">{plain(l.net)}</td>
                    <td className="num">0%</td>
                    <td className="num">0.00</td>
                    <td className="num">{inv.vat_rate}%</td>
                    <td className="num">{plain(l.tax)}</td>
                    <td className="num">{plain(l.net + l.tax)}</td>
                  </tr>
                ))}
                <tr style={{ fontWeight: 700 }}>
                  <td colSpan={5} className="num">
                    {t('acc.mushak.grand')}
                  </td>
                  <td className="num">{plain(sum('net'))}</td>
                  <td />
                  <td className="num">0.00</td>
                  <td />
                  <td className="num">{plain(sum('tax'))}</td>
                  <td className="num">{plain(sum('net') + sum('tax'))}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div style={{ marginTop: 8 }}>
            {t('acc.mushak.words')}: <strong>{inWords(inv.total, i18n.language)}</strong>
          </div>
          <div style={{ marginTop: 32 }}>
            <Info
              rows={[
                [t('acc.mushak.signatory'), inv.signatory || '………………………………'],
                [t('acc.mushak.post'), inv.signatory_title || '………………………………'],
                [t('acc.mushak.signature'), '………………………………'],
                [t('acc.mushak.seal'), ' '],
              ]}
            />
          </div>
          <div style={{ marginTop: 40, fontSize: 11, borderTop: '1px solid #d9d9d9', paddingTop: 4 }}>
            {t('acc.mushak.note')}
            <br />
            {t('acc.mushak.without')}
          </div>
        </div>
      )}
    </PrintModal>
  )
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
