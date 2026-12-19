import { Link, Route, Routes } from 'react-router-dom'
import { Button, Card, Col, Result, Row, Typography } from 'antd'
import {
  ClockCircleOutlined,
  CreditCardOutlined,
  CustomerServiceOutlined,
  LoginOutlined,
  ThunderboltOutlined,
  WifiOutlined,
} from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import LanguageSwitch from '@/components/LanguageSwitch'

// domainname.com/ — ওয়েবসাইট (ফেজ ১: প্রাথমিক হোম পেজ, ফেজ ১০: পূর্ণ CMS)
// নিয়ম: এখানে শুধু কাস্টমার লগিন (/login) এর লিংক থাকবে; /studio, /staff, /reseller এর লিংক থাকবে না।
const YEAR = new Date().getFullYear()

const features = [
  { icon: <ThunderboltOutlined />, key: 'fiber' },
  { icon: <CustomerServiceOutlined />, key: 'support' },
  { icon: <CreditCardOutlined />, key: 'pay' },
  { icon: <WifiOutlined />, key: 'hotspot' },
]

function Header() {
  const { t } = useTranslation()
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
        <Link to="/" style={{ fontWeight: 700, fontSize: 20, color: '#0D47A1', fontFamily: 'Inter, sans-serif' }}>
          {t('app.name')}
        </Link>
        <nav style={{ display: 'flex', gap: 16, marginLeft: 16, flexWrap: 'wrap' }} className="site-nav">
          <a href="#packages">{t('website.nav.packages')}</a>
          <a href="#features">{t('website.nav.features')}</a>
          <a href="#contact">{t('website.nav.contact')}</a>
        </nav>
        <div style={{ flex: 1 }} />
        <LanguageSwitch />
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

function Home() {
  const { t } = useTranslation()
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
          {t('website.heroText')}
        </Typography.Paragraph>
        <Row gutter={[12, 12]} justify="center">
          <Col>
            <a href="#packages">
              <Button size="large" style={{ minWidth: 180 }}>
                {t('website.seePackages')}
              </Button>
            </a>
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
        <Result icon={<ClockCircleOutlined style={{ color: '#1565C0' }} />} title={t('website.packagesSoon')} subTitle={t('website.packagesSoonText')} />
      </Section>

      <Section id="contact" title={t('website.nav.contact')}>
        <Typography.Paragraph style={{ textAlign: 'center', fontSize: 16 }}>{t('website.contactText')}</Typography.Paragraph>
      </Section>

      <footer style={{ background: '#0D2B4E', color: 'rgba(255,255,255,.8)', padding: '24px 20px', textAlign: 'center' }}>
        © {YEAR} {t('app.name')} · {t('website.rights')}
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
        <Route path="*" element={<NotFound />} />
      </Routes>
    </div>
  )
}
