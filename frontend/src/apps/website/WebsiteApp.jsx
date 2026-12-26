import { useEffect } from 'react'
import { Link, Route, Routes, useLocation } from 'react-router-dom'
import { Button, Card, Carousel, Col, Dropdown, Row, Typography } from 'antd'
import { CreditCardOutlined, CustomerServiceOutlined, LoginOutlined, MenuOutlined, ThunderboltOutlined, WalletOutlined, WifiOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import LanguageSwitch from '@/components/LanguageSwitch'
import { useCompany } from '@/hooks/useCompany'
import { money, speed } from '@/utils/money'
import { usePageTitle } from '@/hooks/usePageTitle'
import Apply from './Apply'
import ContactInfo from './ContactInfo'
import Hotspot, { Unpaid } from './Hotspot'
import NotFound from './NotFound'
import QuickPay, { QuickPayResult } from './QuickPay'
import { Blog, Contact, Coverage, Faq, FaqList, PostCard, SitePage } from './SitePages'
import { useConnectionOptions } from './useConnectionOptions'
import { useSite } from './useSite'

// domainname.com/ — ওয়েবসাইট (লেখা, ব্যানার, FAQ ও কভারেজ আসে Studio → ওয়েবসাইট থেকে)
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
  const { data: site } = useSite()
  const links = [
    { to: '/#packages', label: t('website.nav.packages') },
    { to: '/coverage', label: t('website.nav.coverage') },
    ...(site?.menu ?? []).map((p) => ({ to: `/page/${encodeURIComponent(p.slug)}`, label: p.title })),
    site?.posts.length > 0 && { to: '/blog', label: t('website.nav.blog') },
    site?.faqs.length > 0 && { to: '/faq', label: t('website.nav.faq') },
    { to: '/contact', label: t('website.nav.contact') },
  ].filter(Boolean)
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
          {links.map((l) => (
            <Link key={l.to} to={l.to}>
              {l.label}
            </Link>
          ))}
        </nav>
        <div style={{ flex: 1 }} />
        <LanguageSwitch />
        <Dropdown trigger={['click']} menu={{ items: [...links, { to: '/pay', label: t('website.payBill') }].map((l) => ({ key: l.to, label: <Link to={l.to}>{l.label}</Link> })) }}>
          <Button className="site-menu" icon={<MenuOutlined />} aria-label={t('website.menu')} />
        </Dropdown>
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

// ব্যানারের ছবি (Studio → ওয়েবসাইট → ব্যানার)
function Banners({ items }) {
  if (!items?.length) return null
  return (
    <Carousel autoplay={{ dotDuration: true }} autoplaySpeed={5000} arrows={items.length > 1}>
      {items.map((b) => {
        const slide = (
          <div className="site-banner" style={{ backgroundImage: `url("${b.image}")` }}>
            {(b.title || b.subtitle) && (
              <div className="site-banner-text">
                {b.title && <h2>{b.title}</h2>}
                {b.subtitle && <p>{b.subtitle}</p>}
              </div>
            )}
          </div>
        )
        if (!b.link_url) return <div key={b.id}>{slide}</div>
        return <div key={b.id}>{b.link_url.startsWith('/') ? <Link to={b.link_url}>{slide}</Link> : <a href={b.link_url}>{slide}</a>}</div>
      })}
    </Carousel>
  )
}

function Footer() {
  const { t } = useTranslation()
  const company = useCompany()
  return (
    <footer style={{ background: '#0D2B4E', color: 'rgba(255,255,255,.8)', padding: '24px 20px', textAlign: 'center' }}>
      © {YEAR} {company.name} · {t('website.rights')}
    </footer>
  )
}

function Home() {
  const { t } = useTranslation()
  const { data: options } = useConnectionOptions()
  const company = useCompany()
  const { data: site } = useSite()
  const { hash } = useLocation()
  usePageTitle(null)

  // হেডারের "প্যাকেজ" লিংক অন্য পাতা থেকেও ঠিক জায়গায় নামায় (প্যাকেজ আসার পর)
  const ready = !!options
  useEffect(() => {
    if (hash && ready) document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth' })
  }, [hash, ready])

  return (
    <>
      <Banners items={site?.banners} />
      <section
        style={{
          background: 'linear-gradient(135deg, #0D47A1 0%, #1565C0 55%, #00838F 100%)',
          color: '#fff',
          padding: '88px 20px',
          textAlign: 'center',
        }}
      >
        <Typography.Title style={{ color: '#fff', fontSize: 'clamp(28px, 5vw, 48px)', margin: 0 }}>
          {site?.hero_title || t('website.heroTitle')}
        </Typography.Title>
        <Typography.Paragraph style={{ color: 'rgba(255,255,255,.9)', fontSize: 18, maxWidth: 640, margin: '16px auto 32px' }}>
          {company.tagline || t('website.heroText')}
        </Typography.Paragraph>
        <Row gutter={[12, 12]} justify="center">
          <Col>
            <Link to="/#packages">
              <Button size="large" style={{ minWidth: 180 }}>
                {t('website.seePackages')}
              </Button>
            </Link>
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

      {site?.posts.length > 0 && (
        <Section id="news" title={t('website.nav.blog')}>
          <Row gutter={[16, 16]} justify="center">
            {site.posts.map((p) => (
              <Col key={p.id} xs={24} sm={12} lg={8}>
                <PostCard post={p} />
              </Col>
            ))}
          </Row>
        </Section>
      )}

      {site?.faqs.length > 0 && (
        <Section id="faq" title={t('website.nav.faq')}>
          <div style={{ maxWidth: 860, margin: '0 auto' }}>
            <FaqList faqs={site.faqs.slice(0, 6)} />
          </div>
        </Section>
      )}

      <Section id="contact" title={t('website.nav.contact')}>
        <Typography.Paragraph style={{ textAlign: 'center', fontSize: 16 }}>{t('website.contactText')}</Typography.Paragraph>
        <ContactInfo company={company} />
      </Section>
    </>
  )
}

export default function WebsiteApp() {
  return (
    <div className="site">
      <Header />
      <Routes>
        <Route index element={<Home />} />
        <Route path="page/:slug" element={<SitePage type="page" />} />
        <Route path="blog" element={<Blog />} />
        <Route path="blog/:slug" element={<SitePage type="post" />} />
        <Route path="faq" element={<Faq />} />
        <Route path="coverage" element={<Coverage />} />
        <Route path="contact" element={<Contact />} />
        <Route path="apply" element={<Apply />} />
        <Route path="pay" element={<QuickPay />} />
        <Route path="pay/result" element={<QuickPayResult />} />
        <Route path="hotspot" element={<Hotspot />} />
        <Route path="unpaid" element={<Unpaid />} />
        <Route path="*" element={<NotFound />} />
      </Routes>
      <Footer />
    </div>
  )
}
