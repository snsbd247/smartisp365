import { useState } from 'react'
import { Button, Segmented, Table } from 'antd'
import {
  AimOutlined,
  ApartmentOutlined,
  ApiOutlined,
  CalendarOutlined,
  CarryOutOutlined,
  ClockCircleOutlined,
  CreditCardOutlined,
  EnvironmentOutlined,
  EyeInvisibleOutlined,
  EyeOutlined,
  FileImageOutlined,
  FilePdfOutlined,
  FolderOpenOutlined,
  GlobalOutlined,
  HistoryOutlined,
  HomeOutlined,
  IdcardOutlined,
  KeyOutlined,
  LaptopOutlined,
  MessageOutlined,
  MobileOutlined,
  PauseCircleOutlined,
  PhoneOutlined,
  PlayCircleOutlined,
  PlusOutlined,
  PoweroffOutlined,
  ReloadOutlined,
  SnippetsOutlined,
  SwapOutlined,
  ThunderboltOutlined,
  UserOutlined,
  WalletOutlined,
  WhatsAppOutlined,
  WifiOutlined,
} from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import Section from '@/components/Section'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useServiceNetwork } from '@/hooks/useServiceNetwork'
import { money } from '@/utils/money'
import { onuName } from '@/utils/onu'
import CollectButton from '../../billing/CollectButton'
import ReceiptModal from '../../billing/ReceiptModal'
import DocumentModal from '../DocumentModal'
import ServiceDrawer from '../ServiceDrawer'
import { RecentActivity } from './Activity'
import { whatsapp } from './helpers'
import NoteDrawer from './NoteDrawer'
import { Copy, DaysLeft } from './ProfileBar'
import { WeekUsage } from './Usage'
import { term } from '@/utils/bangla'

function Rows({ items }) {
  return (
    <dl className="cd-rows">
      {items.filter(Boolean).map(([Icon, label, value]) => (
        <div key={label}>
          <dt>
            <Icon /> {label}
          </dt>
          <dd>{value || '—'}</dd>
        </div>
      ))}
    </dl>
  )
}

// গোপন মান: চোখের চিহ্নে চাপলে আসে, আবার চাপলে ঢাকা পড়ে (প্রতিবার দেখা অডিট লগে যায়)
function Secret({ masked, load, label }) {
  const { run } = useAction()
  const { t } = useTranslation()
  const [value, setValue] = useState(null)
  return (
    <>
      {value ?? masked} {value && <Copy text={value} />}{' '}
      <Button
        size="small"
        type="text"
        icon={value === null ? <EyeOutlined /> : <EyeInvisibleOutlined />}
        aria-label={`${label}: ${t('cust.show')}`}
        aria-pressed={value !== null}
        onClick={async () => {
          if (value !== null) return setValue(null)
          const res = await run(load)
          if (res) setValue(Object.values(res.data.data)[0] || '—')
        }}
      />
    </>
  )
}

// ডিটেইলস পেজের প্রথম ট্যাব; service = যে কানেকশন বাছা, onAction(কাজ) = পেজের জানালা (sms, left …), go(ট্যাব)
export default function Summary({ customer, service, onService, onAction, go }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [open, setOpen] = useState(null) // note / service / { document } / { payment }
  const { data: network } = useServiceNetwork(service)
  const { data: onus } = useQuery({
    queryKey: ['studio', 'service-onu', service?.id],
    queryFn: async () => (await api.get(`/studio/services/${service.id}/onu`)).data.data,
    enabled: !!service,
  })
  const manage = can('customers.manage')
  const seesBills = can('billing.view')
  const onu = onus?.onus[0]
  const name = service && (service.username || service.ip_address || service.package)
  const session = network?.session
  const close = () => setOpen(null)

  const setLine = (status) =>
    confirm({
      title: t(status === 'active' ? 'cust.activateConfirm' : 'cust.suspendConfirm', { name }),
      content: status === 'active' ? undefined : t('cust.suspendHelp'),
      danger: status !== 'active',
      request: () => api.put(`/studio/services/${service.id}/status`, { status }),
    })

  const actions = [
    manage &&
      network?.router?.mode === 'control' &&
      ['pppoe', 'hotspot'].includes(service.connection_type) && {
        key: 'kick',
        color: 'green',
        icon: <ReloadOutlined />,
        label: t('cust.restartLine'),
        onClick: () => confirm({ title: t('net.kickConfirm', { name }), content: t('net.kickHelp'), danger: false, okText: t('cust.restartLine'), request: () => api.post(`/studio/services/${service.id}/kick`) }),
      },
    manage && service?.status === 'suspended' && { key: 'on', color: 'green', icon: <PlayCircleOutlined />, label: t('cust.lineOn'), onClick: () => setLine('active') },
    manage && service?.status === 'active' && { key: 'off', color: 'orange', icon: <PauseCircleOutlined />, label: t('cust.pauseLine'), onClick: () => setLine('suspended') },
    manage && customer.status !== 'left' && { key: 'left', color: 'red', icon: <PoweroffOutlined />, label: t('cust.endLine'), onClick: () => onAction('left') },
    manage && service && { key: 'package', color: 'purple', icon: <SwapOutlined />, label: t('cust.changePackage'), onClick: () => setOpen('service') },
    manage && service?.username && { key: 'password', color: 'blue', icon: <KeyOutlined />, label: t('cust.changePassword'), onClick: () => setOpen('service') },
    can('sms.send') && { key: 'sms', color: 'plain', icon: <MessageOutlined />, label: t('cust.sendSms'), onClick: () => onAction('sms') },
  ].filter(Boolean)

  const chat = (mobile) => (
    <>
      {mobile}{' '}
      <a href={whatsapp(mobile)} target="_blank" rel="noreferrer" title={term('WhatsApp')} aria-label={`${term('WhatsApp')} ${mobile}`} className="wa">
        <WhatsAppOutlined />
      </a>
    </>
  )

  return (
    <div className="cd-grid">
      <Section icon={<HomeOutlined />} title={t('cust.basic')} className="a">
        <Rows
          items={[
            [UserOutlined, t('common.name'), customer.name],
            [MobileOutlined, t('login.mobile'), chat(customer.mobile)],
            [PhoneOutlined, t('cust.altMobile'), customer.alt_mobile && chat(customer.alt_mobile)],
            [EnvironmentOutlined, t('portal.address'), customer.address],
            [ApartmentOutlined, t('locations.zone'), customer.zone],
            [AimOutlined, t('locations.area'), customer.area],
            [CalendarOutlined, t('cust.connectionDate'), customer.connection_date && <DateText value={customer.connection_date} withTime={false} />],
            can('kyc.view') && [IdcardOutlined, t('cust.nid'), customer.nid_masked && <Secret key={customer.id} masked={customer.nid_masked} label={t('cust.nid')} load={() => api.get(`/studio/customers/${customer.id}/nid`)} />],
            can('kyc.view') && [CarryOutOutlined, t('cust.kyc'), <StatusTag key="k" status={customer.kyc_status} label={t(`cust.kycStatus.${customer.kyc_status}`)} />],
          ]}
        />
      </Section>

      <Section
        icon={<WifiOutlined />}
        title={t('cust.connectionInfo')}
        className="b"
        extra={customer.services.length > 1 && <Segmented size="small" value={service.id} onChange={onService} options={customer.services.map((s, i) => ({ value: s.id, label: s.username || `${i + 1}` }))} />}
      >
        {service ? (
          <Rows
            items={[
              [ApiOutlined, t('cust.lineType'), t(`pkg.types.${service.connection_type}`)],
              [CarryOutOutlined, t('common.status'), <StatusTag key="s" status={service.status} />],
              service.username && [UserOutlined, t('cust.username'), <span key="u" className="latin">{service.username} <Copy text={service.username} /></span>],
              service.username && manage && [KeyOutlined, t('login.password'), <Secret key={service.id} masked="••••••••" label={t('login.password')} load={() => api.get(`/studio/services/${service.id}/password`)} />],
              [GlobalOutlined, t('cust.ip'), service.ip_address ?? session?.ip ?? network?.last_ip],
              [LaptopOutlined, t('cust.mac'), service.mac_address ?? session?.mac ?? network?.last_mac],
              network?.router && [ApartmentOutlined, t('net.router'), network.router.name],
              onu && [WifiOutlined, term('ONU'), <Button key="o" type="link" size="small" style={{ padding: 0 }} onClick={() => go('services')}>{onuName(onu)}</Button>],
              onu && [ApiOutlined, t('cust.port'), `${onu.device ?? ''} / ${onu.port}${onu.onu_no !== null ? `:${onu.onu_no}` : ''}`],
            ]}
          />
        ) : (
          <div className="cd-none">
            <p>{t('cust.noConnection')}</p>
            {manage && customer.status !== 'left' && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => go('services')}>
                {t('cust.addConnection')}
              </Button>
            )}
          </div>
        )}
      </Section>

      <Section
        icon={<CreditCardOutlined />}
        title={t('cust.packageBilling')}
        className="c"
        extra={
          manage &&
          service && (
            <Button size="small" color="primary" variant="outlined" onClick={() => setOpen('service')}>
              {t('cust.changePackage')}
            </Button>
          )
        }
      >
        <Rows
          items={[
            [SnippetsOutlined, t('cust.currentPackage'), service?.package],
            service && [WalletOutlined, t('cust.monthlyFee'), customer.status === 'free' ? t('status.free') : <strong key="f">{money(service.fee)}</strong>],
            service && [CalendarOutlined, t('cust.billingDay'), service.billing_day ? t('cust.everyMonth', { n: service.billing_day }) : t('cust.byExpiry')],
            service && [ClockCircleOutlined, t('cust.expiry'), service.expiry_at && <span key="e"><DateText value={service.expiry_at} withTime={false} /> <DaysLeft value={service.expiry_at} /></span>],
            service && [HistoryOutlined, t('cust.graceDays'), service.grace_days > 0 && t('cust.withDays', { n: service.grace_days })],
            [WalletOutlined, t(customer.balance < 0 ? 'bill.advance' : 'bill.due'), <Balance key="b" value={customer.balance} strong plain />],
          ]}
        />
        <CollectButton customer={customer} type="primary" block style={{ marginTop: 10 }} />
      </Section>

      <Section icon={<ThunderboltOutlined />} title={t('cust.quick')} className="d">
        <div className="cd-actions">
          {actions.map((a) => (
            <button key={a.key} type="button" className={`c-${a.color}`} onClick={a.onClick}>
              {a.icon} {a.label}
            </button>
          ))}
        </div>
      </Section>

      <div className="e">
        <WeekUsage service={service} />
      </div>
      {seesBills && <RecentPayments customerId={customer.id} onOpen={(payment) => setOpen({ payment })} go={go} />}
      <Section
        icon={<SnippetsOutlined />}
        title={t('cust.notes')}
        className="g"
        extra={
          manage && (
            <Button type="link" size="small" icon={<PlusOutlined />} onClick={() => setOpen('note')}>
              {t('cust.addNote')}
            </Button>
          )
        }
      >
        {customer.notes ? <div className="cd-note">{customer.notes}</div> : <div className="cd-none">{t('cust.noNotes')}</div>}
      </Section>

      <Section icon={<HistoryOutlined />} title={t('cust.activity')} className="h" extra={<Button type="link" size="small" onClick={() => go('activity')}>{t('dashboard.seeAll')} →</Button>}>
        <RecentActivity customerId={customer.id} />
      </Section>
      {can('kyc.view') && (
        <Section
          icon={<FolderOpenOutlined />}
          title={t('cust.files')}
          className="i"
          extra={
            can('kyc.manage') && (
              <Button type="link" size="small" icon={<PlusOutlined />} onClick={() => go('profile')}>
                {t('cust.upload')}
              </Button>
            )
          }
        >
          {customer.documents.length ? (
            <div className="cd-files">
              {customer.documents.map((doc) => (
                <button key={doc.id} type="button" title={doc.name} onClick={() => setOpen({ document: doc })}>
                  {doc.mime === 'application/pdf' ? <FilePdfOutlined style={{ color: 'var(--st-red)' }} /> : <FileImageOutlined />}
                  {t(`cust.documentTypes.${doc.type}`)}
                </button>
              ))}
            </div>
          ) : (
            <div className="cd-none">{t('cust.noDocuments')}</div>
          )}
        </Section>
      )}

      {open === 'note' && <NoteDrawer customerId={customer.id} onClose={close} />}
      {open === 'service' && <ServiceDrawer customer={customer} service={service} onClose={close} />}
      {open?.document && <DocumentModal doc={open.document} onClose={close} />}
      {open?.payment && <ReceiptModal id={open.payment} onClose={close} />}
    </div>
  )
}

function RecentPayments({ customerId, onOpen, go }) {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: ['studio', 'payments', 'recent', customerId],
    queryFn: async () => (await api.get('/studio/billing/payments', { params: { per_page: 5, filter: { customer_id: customerId } } })).data.data,
  })
  return (
    <Section icon={<WalletOutlined />} title={t('dashboard.recentPayments')} className="f" extra={<Button type="link" size="small" onClick={() => go('payments')}>{t('dashboard.seeAll')} →</Button>}>
      <Table
        className="cd-table"
        rowKey="id"
        size="small"
        pagination={false}
        loading={!data}
        dataSource={data}
        scroll={{ x: 'max-content' }}
        locale={{ emptyText: t('cust.noPayments') }}
        columns={[
          { title: t('bill.date'), dataIndex: 'paid_at', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('bill.receiptNo'), dataIndex: 'receipt_no', render: (v, r) => <a role="button" tabIndex={0} onClick={() => onOpen(r.id)} onKeyDown={(e) => e.key === 'Enter' && onOpen(r.id)}>{v}</a> },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('bill.method'), dataIndex: 'method', render: (v) => t(`bill.methods.${v}`, v) },
          { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} label={t(`bill.paymentStatus.${s}`, s)} /> },
        ]}
      />
    </Section>
  )
}
