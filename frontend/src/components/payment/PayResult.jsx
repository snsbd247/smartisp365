import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, App, Button, Descriptions, Result, Skeleton, Typography } from 'antd'
import { ClockCircleOutlined, DownloadOutlined, LoadingOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import { useCompany } from '@/hooks/useCompany'
import { money } from '@/utils/money'
import { GatewayName } from './PayForm'
import { downloadSlip } from './slipPdf'
import { term } from '@/utils/bangla'

// কোড কেনার সাথে তৈরি হওয়া পোর্টালের আইডি ও পাসওয়ার্ড। এই মোবাইলে আগেই আইডি থাকলে তা এখানে দেখানো হয় না, SMS এ যায়।
function Account({ account }) {
  const { t } = useTranslation()
  if (!account.code) return <Alert type="info" style={{ marginTop: 12, textAlign: 'left' }} title={t(account.sms ? 'hotspot.addedToOldSms' : 'hotspot.addedToOld')} />
  return (
    <div style={{ marginTop: 16, paddingTop: 12, borderTop: '1px solid rgba(128,128,128,.3)' }}>
      <div>{t('hotspot.yourAccount')}</div>
      {[
        ['portal.customerId', account.code],
        ['login.password', account.password],
      ].map(([label, value]) => (
        <div key={label} style={{ fontSize: 16, marginTop: 4 }}>
          {t(label)}:{' '}
          <Typography.Text copyable strong style={{ fontSize: 18, fontFamily: 'monospace' }}>
            {value}
          </Typography.Text>
        </div>
      ))}
      <Typography.Text type="secondary" style={{ fontSize: 13 }}>
        {t(account.sms ? 'hotspot.accountHelpSms' : 'hotspot.accountHelp')}
      </Typography.Text>
    </div>
  )
}

// সফল বিল পেমেন্টের স্লিপ (PDF) — ব্রাউজারেই তৈরি হয়
function SlipButton({ data }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const company = useCompany()
  const [busy, setBusy] = useState(false)

  async function download() {
    setBusy(true)
    try {
      await downloadSlip({ company, data, t })
    } catch {
      message.error(t('pay.slipFailed'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Button type="primary" size="large" block icon={<DownloadOutlined />} loading={busy} onClick={download} style={{ maxWidth: 440, height: 52 }}>
      {t('pay.slip')}
    </Button>
  )
}

const WAIT_MS = 180_000 // এতক্ষণ ৪ সেকেন্ড পরপর দেখা; তারপর অফিসের যাচাইয়ের (প্রতি ৫ মিনিটে) উপর ছেড়ে দেওয়া

// গেটওয়ে থেকে ফেরার পর ফলাফল (পোর্টাল ও Quick Pay) — ref দিয়ে লগিন ছাড়াই
// actions(main) = নিচের বোতাম (হোম, বিল ...); main=false হলে ওগুলোর কোনোটা primary হবে না
// (ব্যর্থ হলে "আবার চেষ্টা করুন" ই একমাত্র primary); retryTo = আবার দেওয়ার পেজ
export default function PayResult({ refId, actions, retryTo }) {
  const { t } = useTranslation()
  const [gaveUp, setGaveUp] = useState(false)

  useEffect(() => {
    const timer = setTimeout(() => setGaveUp(true), WAIT_MS)
    return () => clearTimeout(timer)
  }, [])

  const { data, error, refetch, isFetching } = useQuery({
    queryKey: ['public', 'pay-status', refId],
    queryFn: async () => (await api.get(`/public/pay/status/${refId}`, { skipAuthEvent: true })).data.data,
    enabled: Boolean(refId),
    retry: (count, e) => e?.response?.status !== 404 && count < 2,
    refetchInterval: (query) => ((query.state.data?.status === 'initiated' || query.state.data?.voucher?.ready === false) && !gaveUp ? 4000 : false),
  })

  if (!refId || error?.response?.status === 404) return <Result status="404" title={t('pay.notFound')} extra={actions(true)} />
  if (error) {
    return (
      <Result
        status="warning"
        title={apiErrorMessage(error)}
        extra={
          <Button onClick={() => refetch()} loading={isFetching}>
            {t('common.retry')}
          </Button>
        }
      />
    )
  }
  if (!data) return <Skeleton active />

  const details = (
    <Descriptions
      size="small"
      column={1}
      bordered
      style={{ maxWidth: 440, margin: '0 auto' }}
      items={[
        { key: 'amount', label: t('pay.amount'), children: <b>{money(data.amount)}</b> },
        { key: 'method', label: t('bill.method'), children: <GatewayName gateway={data.gateway} label={data.gateway_label} sandbox={data.sandbox} /> },
        data.customer && { key: 'customer', label: t('portal.customerId'), children: `${data.customer.code} · ${data.customer.name}` },
        data.trx_id && { key: 'trx', label: term('TrxID'), children: data.trx_id },
        data.receipt_no && { key: 'receipt', label: t('pay.receipt'), children: data.receipt_no },
        { key: 'time', label: t('pay.time'), children: <DateText value={data.paid_at || data.created_at} /> },
        { key: 'ref', label: t('pay.ref'), children: data.ref },
        data.due !== null && { key: 'due', label: t('pay.dueNow'), children: money(data.due) },
      ].filter(Boolean)}
    />
  )

  // Hotspot এর ভাউচার কেনা হলে কোডটাই আসল জিনিস
  const voucher = data.voucher && (
    <div style={{ maxWidth: 440, margin: '0 auto 16px', padding: 16, textAlign: 'center', border: '2px dashed #2E7D32', borderRadius: 12 }}>
      <div>{t('hotspot.yourCode')}</div>
      <Typography.Text copyable strong style={{ fontSize: 28, fontFamily: 'monospace', letterSpacing: 2 }}>
        {data.voucher.code}
      </Typography.Text>
      <div>
        {data.voucher.package} · {data.voucher.validity} {t(`pkg.units.${data.voucher.validity_unit}`)}
      </div>
      <Alert type={data.voucher.ready ? 'success' : 'info'} style={{ marginTop: 12, textAlign: 'left' }} title={t(data.voucher.ready ? 'hotspot.codeReady' : 'hotspot.codeWait')} />
      {data.account && <Account account={data.account} />}
      {data.voucher.ready && data.voucher.login && (
        <Button type="primary" size="large" block style={{ marginTop: 12 }} href={`${data.voucher.login}#code=${data.voucher.code}`}>
          {t('hotspot.connectNow')}
        </Button>
      )}
      {data.account && (
        <Link to="/login" state={{ login: data.account.code }}>
          <Button size="large" block style={{ marginTop: 8 }}>
            {t('hotspot.openPortal')}
          </Button>
        </Link>
      )}
    </div>
  )

  // ফল → বিবরণ → বোতাম (মোবাইলে পুরো চওড়ায়)
  const view = (result, buttons) => (
    <>
      <Result style={{ padding: '24px 8px 16px' }} {...result} />
      {voucher}
      {details}
      <div style={{ display: 'flex', justifyContent: 'center', flexWrap: 'wrap', gap: 8, margin: '20px 0 8px' }}>{buttons}</div>
    </>
  )

  if (data.status === 'success') {
    const bill = data.purpose !== 'hotspot'
    return view(
      { status: 'success', title: t('pay.success'), subTitle: t(bill ? 'pay.successHelp' : 'hotspot.paid') },
      <>
        {bill && <SlipButton data={data} />}
        {actions(!bill && !data.account)}
      </>,
    )
  }

  if (data.status === 'initiated') {
    return view(
      {
        icon: gaveUp ? <ClockCircleOutlined style={{ color: '#F57C00' }} /> : <LoadingOutlined />,
        title: t(gaveUp ? 'pay.pending' : 'pay.checking'),
        subTitle: t(gaveUp ? 'pay.pendingHelp' : 'pay.checkingHelp'),
      },
      <>
        <Button onClick={() => refetch()} loading={isFetching}>
          {t('common.refresh')}
        </Button>
        {actions(true)}
      </>,
    )
  }

  // failed / cancelled / expired
  return view(
    { status: data.status === 'cancelled' ? 'warning' : 'error', title: t(`pay.result.${data.status}`), subTitle: data.error || t('pay.failedHelp') },
    <>
      {retryTo && (
        <Link to={retryTo}>
          <Button type="primary">{t('pay.tryAgain')}</Button>
        </Link>
      )}
      {actions(!retryTo)}
    </>,
  )
}
