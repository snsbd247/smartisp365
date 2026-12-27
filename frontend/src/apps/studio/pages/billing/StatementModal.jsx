import { useState } from 'react'
import { App, Button, DatePicker, Space, Typography } from 'antd'
import { FileExcelOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import { download } from '@/utils/download'
import { money } from '@/utils/money'
import PrintRows from './PrintRows'

// কাস্টমার স্টেটমেন্ট: তারিখের মধ্যে শুরুর ব্যালেন্স, প্রতিটি বিল/পেমেন্ট/সমন্বয়, শেষের ব্যালেন্স।
// PDF = প্রিন্ট → "Save as PDF" (বাংলা ফন্ট ঠিক থাকে); Excel সার্ভার থেকে।
export default function StatementModal({ customer, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [range, setRange] = useState(() => [dayjs().subtract(5, 'month').startOf('month'), dayjs()])
  const [exporting, setExporting] = useState(false)
  const [printedAt] = useState(() => dayjs().toISOString())
  const params = { from: range[0].format('YYYY-MM-DD'), to: range[1].format('YYYY-MM-DD') }
  const { data, error } = useQuery({
    queryKey: ['studio', 'statement', customer.id, params],
    queryFn: async () => (await api.get(`/studio/customers/${customer.id}/statement`, { params })).data.data,
    placeholderData: (previous) => previous,
  })
  const amount = (value) => (value ? money(value) : '')

  async function exportExcel() {
    setExporting(true)
    try {
      await download(`/studio/customers/${customer.id}/statement/export`, params)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setExporting(false)
    }
  }

  return (
    <PrintModal
      title={t('bill.statement')}
      width={900}
      loading={!data}
      error={error}
      onClose={onClose}
      extra={
        <Button key="xlsx" icon={<FileExcelOutlined />} loading={exporting} disabled={!data} onClick={exportExcel}>
          {t('common.excel')}
        </Button>
      }
      toolbar={
        <Space wrap>
          <DatePicker.RangePicker
            value={range}
            format="DD-MM-YYYY"
            allowClear={false}
            disabledDate={(d) => d.isAfter(dayjs(), 'day')}
            onChange={(value) => value && setRange(value)}
            presets={[
              { label: t('bill.thisMonth'), value: [dayjs().startOf('month'), dayjs()] },
              { label: t('bill.lastMonth'), value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')] },
              { label: t('bill.lastMonths', { n: 6 }), value: [dayjs().subtract(5, 'month').startOf('month'), dayjs()] },
              { label: t('bill.lastMonths', { n: 12 }), value: [dayjs().subtract(11, 'month').startOf('month'), dayjs()] },
            ]}
          />
          <Typography.Text type="secondary">{t('bill.pdfHelp')}</Typography.Text>
        </Space>
      }
    >
      {data && (
        <>
          <div style={{ textAlign: 'center', fontWeight: 700, fontSize: 16 }}>{t('bill.statementTitle')}</div>
          <PrintRows
            rows={[
              [t('ticket.customer'), `${data.customer.name} (${data.customer.code})`, true],
              [t('login.mobile'), data.customer.mobile],
              [t('portal.address'), data.customer.address],
              [
                t('btrc.period'),
                <span key="p">
                  <DateText value={data.from} withTime={false} /> — <DateText value={data.to} withTime={false} />
                </span>,
              ],
            ]}
          />
          <table className="print-table">
            <thead>
              <tr>
                <th>{t('bill.date')}</th>
                <th>{t('common.type')}</th>
                <th>{t('bill.description')}</th>
                <th className="num">{t('bill.debit')}</th>
                <th className="num">{t('bill.credit')}</th>
                <th className="num">{t('bill.balance')}</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colSpan={5}>
                  <strong>{t('bill.opening')}</strong>
                </td>
                <td className="num">
                  <Balance value={data.opening} />
                </td>
              </tr>
              {data.rows.map((row) => (
                <tr key={row.id}>
                  <td style={{ whiteSpace: 'nowrap' }}>
                    <DateText value={row.date} withTime={false} />
                  </td>
                  <td>{t(`bill.txTypes.${row.type}`, row.type)}</td>
                  <td>{row.note}</td>
                  <td className="num">{amount(row.debit)}</td>
                  <td className="num">{amount(row.credit)}</td>
                  <td className="num">
                    <Balance value={row.balance} />
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <tr>
                  <td colSpan={6} style={{ textAlign: 'center', color: '#8c8c8c' }}>
                    {t('bill.noEntries')}
                  </td>
                </tr>
              )}
              <tr>
                <td colSpan={3}>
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
          <Typography.Text type="secondary" style={{ display: 'block', marginTop: 8, fontSize: 12 }}>
            {t('bill.due')} (+) · {t('bill.advance')} (−) · <DateText value={printedAt} />
          </Typography.Text>
        </>
      )}
    </PrintModal>
  )
}
