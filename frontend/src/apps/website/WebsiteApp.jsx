import { Link, Route, Routes } from 'react-router-dom'
import { Button, Card, Col, Result, Row, Typography } from 'antd'
import {
  CreditCardOutlined,
  CustomerServiceOutlined,
  EnvironmentOutlined,
  FacebookOutlined,
  LoginOutlined,
  MailOutlined,
  PhoneOutlined,
  ThunderboltOutlined,
  WalletOutlined,
  WifiOutlined,
} from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import LanguageSwitch from '@/components/LanguageSwitch'
import { useCompany } from '@/hooks/useCompany'
import { money, speed } from '@/utils/money'
import Apply from './Apply'
import Hotspot, { Unpaid } from './Hotspot'
import QuickPay, { QuickPayResult } from './QuickPay'
import { useConnectionOptions } from './useConnectionOptions'

// domainname.com/ — ওয়েবসাইট (ফেজ ১: প্রাথমিক হোম পেজ, ফেজ ১০: পূর্ণ CMS)
// নিয়ম: এখানে শুধু কাস্টমার লগিন (/login) ও Quick Pay (/pay) এর লিংক থাকবে; /studio, /staff, /reseller এর লিংক থাকবে না।
const YEAR = new Date().getFullYear()

const features = [
  { icon: <ThunderboltOutlined />, key: 'fiber' },
  { icon: <CustomerServiceOutlined />, key: 'support' },
  { icon: <CreditCardOutlined />, key: 'pay' },
  { icon: <WifiOutlined />, key: 'hotspot' },
]

function Header() {
  const { t } = useTranslation()
  const company = useCompany()
  return (
    <header
      style={{
        position: 'sticky',
        top: 0,
        zIndex: 10,
        background: 'rgba(255,255,255,.96)',
        borderBottom: '1px solid #e5e7eb',
        backdropFilter: 'blur(6px)',
      }}
    >
      <div style={{ maxWidth: 1120, margin: '0 auto', padding: '12px 20px', display: 'flex', alignItems: 'center', gap: 16 }}>
        <Link to="/" style={{ fontWeight: 700, fontSize: 20, color: '#0D47A1', display: 'flex', alignItems: 'center', gap: 10 }}>
          {company.logo && <img src={company.logo} alt="" style={{ maxHeight: 36, maxWidth: 120 }} />}
          {company.name}
        </Link>
        <nav style={{ display: 'flex', gap: 16, marginLeft: 16, flexWrap: 'wrap' }} className="site-nav">
          <a href="#packages">{t('website.nav.packages')}</a>
          <a href="#features">{t('website.nav.features')}</a>
          <a href="#contact">{t('website.nav.contact')}</a>
        </nav>
        <div style={{ flex: 1 }} />
        <LanguageSwitch />
        {/* ছোট স্ক্রিনে লুকানো — সেখানে হিরোতেই বড় বোতাম আছে */}
        <Link to="/pay" className="site-pay">
          <Button icon={<WalletOutlined />}>{t('website.payBill')}</Button>
        </Link>
        <Link to="/login">
          <Button type="primary" icon={<LoginOutlined />}>
            {t('website.customerLogin')}
          </Button>
        </Link>
      </div>
    </header>
  )
}

function Section({ id, title, children, alt }) {
  return (
    <section id={id} style={{ background: alt ? '#fff' : 'transparent', padding: '56px 20px', scrollMarginTop: 64 }}>
      <div style={{ maxWidth: 1120, margin: '0 auto' }}>
        <Typography.Title level={2} style={{ textAlign: 'center', marginTop: 0, marginBottom: 32 }}>
          {title}
        </Typography.Title>
        {children}
      </div>
    </section>
  )
}

// কোম্পানি সেটিংসে যা দেওয়া আছে শুধু সেগুলো দেখায়
function ContactInfo({ company }) {
  const { t } = useTranslation()
  const rows = [
    [<PhoneOutlined key="i" />, 'hotline', company.hotline, `tel:${company.hotline}`],
    [<PhoneOutlined key="i" />, 'phone', company.phone, `tel:${company.phone}`],
    [<MailOutlined key="i" />, 'email', company.email, `mailto:${company.email}`],
    [<FacebookOutlined key="i" />, 'facebook', company.facebook_url, company.facebook_url],
    [<EnvironmentOutlined key="i" />, 'address', company.address],
  ].filter(([, , value]) => value)

  if (!rows.length) return null
  return (
    <Card style={{ maxWidth: 560, margin: '0 auto' }}>
      {rows.map(([icon, key, value, href]) => (
        <div key={key} style={{ display: 'flex', gap: 12, padding: '8px 0', fontSize: 16 }}>
          <span style={{ color: '#1565C0' }}>{icon}</span>
          <Typography.Text type="secondary" style={{ minWidth: 80 }}>
            {t(`website.contact.${key}`)}
          </Typography.Text>
          {href ? (
            <a href={href} style={{ wordBreak: 'break-word' }} {...(key === 'facebook' && { target: '_blank', rel: 'noreferrer' })}>
              {value}
            </a>
          ) : (
            <span style={{ whiteSpace: 'pre-line' }}>{value}</span>
          )}
        </div>
      ))}
    </Card>
  )
}

// প্যাকেজের তালিকা (Studio → প্যাকেজ এ "ওয়েবসাইটে দেখাবে" চালু যেগুলো)
function Packages() {
  const { t } = useTranslation()
  const { data } = useConnectionOptions()
  if (!data) return null
  if (!data.packages.length) return <Typography.Paragraph style={{ textAlign: 'center', fontSize: 16 }}>{t('website.packagesSoonText')}</Typography.Paragraph>
  return (
    <Row gutter={[16, 16]} justify="center">
      {data.packages.map((p) => (
        <Col key={p.id} xs={24} sm={12} lg={6}>
          <Card style={{ height: '100%', textAlign: 'center' }}>
            <Typography.Title level={4} style={{ marginTop: 0 }}>
              {p.name}
            </Typography.Title>
            <div style={{ fontSize: 24, fontWeight: 600, color: '#1565C0' }}>{speed(p.download_kbps)}</div>
            <div style={{ fontSize: 18, margin: '8px 0 16px' }}>
              {money(p.price)} / {p.validity > 1 ? `${p.validity} ` : ''}
              {t(`pkg.units.${p.validity_unit}`)}
            </div>
            {data.form && (
              <Link to={`/apply?package=${p.id}`}>
                <Button type="primary" block>
                  {t('website.applyNow')}
                </Button>
              </Link>
            )}
          </Card>
        </Col>
      ))}
    </Row>
  )
}

function Home() {
  const { t } = useTranslation()
  const { data: options } = useConnectionOptions()
  const company = useCompany()
  return (
    <>
      <section
        style={{
          background: 'linear-gradient(135deg, #0D47A1 0%, #1565C0 55%, #00838F 100%)',
          color: '#fff',
          padding: '88px 20px',
          textAlign: 'center',
        }}
      >
        <Typography.Title style={{ color: '#fff', fontSize: 'clamp(28px, 5vw, 48px)', margin: 0 }}>
          {t('website.heroTitle')}
        </Typography.Title>
        <Typography.Paragraph style={{ color: 'rgba(255,255,255,.9)', fontSize: 18, maxWidth: 640, margin: '16px auto 32px' }}>
          {company.tagline || t('website.heroText')}
        </Typography.Paragraph>
        <Row gutter={[12, 12]} justify="center">
          <Col>
            <a href="#packages">
              <Button size="large" style={{ minWidth: 180 }}>
                {t('website.seePackages')}
              </Button>
            </a>
          </Col>
          {options?.form && (
            <Col>
              <Link to="/apply">
                <Button size="large" icon={<WifiOutlined />} style={{ minWidth: 180 }}>
                  {t('website.newConnection')}
                </Button>
              </Link>
            </Col>
          )}
          <Col>
            <Link to="/pay">
              <Button size="large" icon={<WalletOutlined />} style={{ minWidth: 180, background: '#FFC107', borderColor: '#FFC107', color: '#1F2937', fontWeight: 600 }}>
                {t('website.payOnline')}
              </Button>
            </Link>
          </Col>
          <Col>
            <Link to="/login">
              <Button size="large" type="primary" ghost style={{ minWidth: 180, color: '#fff', borderColor: '#fff' }}>
                {t('website.customerLogin')}
              </Button>
            </Link>
          </Col>
        </Row>
      </section>

      <Section id="features" title={t('website.whyUs')}>
        <Row gutter={[16, 16]}>
          {features.map((f) => (
            <Col key={f.key} xs={24} sm={12} lg={6}>
              <Card style={{ height: '100%', textAlign: 'center' }}>
                <div style={{ fontSize: 36, color: '#1565C0', marginBottom: 8 }}>{f.icon}</div>
                <Typography.Title level={4}>{t(`website.features.${f.key}.title`)}</Typography.Title>
                <Typography.Text type="secondary">{t(`website.features.${f.key}.text`)}</Typography.Text>
              </Card>
            </Col>
          ))}
        </Row>
      </Section>

      <Section id="packages" title={t('website.nav.packages')} alt>
        <Packages />
      </Section>

      <Section id="contact" title={t('website.nav.contact')}>
        <Typography.Paragraph style={{ textAlign: 'center', fontSize: 16 }}>{t('website.contactText')}</Typography.Paragraph>
        <ContactInfo company={company} />
      </Section>

      <footer style={{ background: '#0D2B4E', color: 'rgba(255,255,255,.8)', padding: '24px 20px', textAlign: 'center' }}>
        © {YEAR} {company.name} · {t('website.rights')}
      </footer>
    </>
  )
}

function NotFound() {
  const { t } = useTranslation()
  return (
    <Result
      status="404"
      title="404"
      subTitle={t('website.notFound')}
      extra={
        <Link to="/">
          <Button type="primary">{t('website.goHome')}</Button>
        </Link>
      }
    />
  )
}

export default function WebsiteApp() {
  return (
    <div style={{ minHeight: '100vh', background: '#f5f7fa' }}>
      <Header />
      <Routes>
        <Route index element={<Home />} />
        <Route path="apply" element={<Apply />} />
        <Route path="pay" element={<QuickPay />} />
        <Route path="pay/result" element={<QuickPayResult />} />
        <Route path="hotspot" element={<Hotspot />} />
        <Route path="unpaid" element={<Unpaid />} />
        <Route path="*" element={<NotFound />} />
      </Routes>
    </div>
  )
}
