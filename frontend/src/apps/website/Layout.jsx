import { useState } from 'react'
import { NavLink, Link } from 'react-router-dom'
import { CloseOutlined, DownOutlined, EnvironmentOutlined, FacebookOutlined, MailOutlined, MenuOutlined, PhoneOutlined, WhatsAppOutlined, WifiOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import LanguageSwitch from '@/components/LanguageSwitch'
import { useCompany } from '@/hooks/useCompany'
import { tel, whatsappLink } from './links'
import { Btn, SiteLink } from './parts'
import { useContent, useSite } from './useSite'

const YEAR = new Date().getFullYear()
const MAX_LINKS = 6

function Brand() {
  const company = useCompany()
  return (
    <Link to="/" className="w-brand">
      {company.logo ? (
        <img src={company.logo} alt={company.name} />
      ) : (
        <>
          <span className="w-mark">
            <WifiOutlined />
          </span>
          {company.name}
        </>
      )}
    </Link>
  )
}

function useMenu() {
  const m = useContent()('menu')
  const { data: site } = useSite()
  const links = [
    { to: '/', label: m.home },
    { to: '/packages', label: m.packages },
    { to: '/about', label: m.about },
    { to: '/coverage', label: m.coverage },
    { to: '/contact', label: m.contact },
    ...(site?.menu ?? []).map((p) => ({ to: `/page/${encodeURIComponent(p.slug)}`, label: p.title })),
    site?.posts.length > 0 && { to: '/blog', label: m.blog },
    site?.faqs.length > 0 && { to: '/faq', label: m.faq },
  ].filter((l) => l?.label)
  const of = (types) => (site?.servers ?? []).filter((s) => types.includes(s.type))
  const servers = [
    { label: m.ftp, items: of(['ftp', 'movie', 'other']) },
    { label: m.tv, items: of(['live_tv']) },
  ].filter((s) => s.label && s.items.length)
  return { m, links, servers }
}

function Drop({ label, children }) {
  return (
    <details className="w-drop" name="w-drop" onClick={(e) => e.target.closest('a') && e.currentTarget.removeAttribute('open')}>
      <summary>
        {label} <DownOutlined style={{ fontSize: 10 }} />
      </summary>
      <div>{children}</div>
    </details>
  )
}

const Servers = ({ groups }) =>
  groups.map((g) =>
    g.items.length === 1 ? (
      <SiteLink key={g.label} to={g.items[0].url}>
        {g.label}
      </SiteLink>
    ) : (
      <Drop key={g.label} label={g.label}>
        {g.items.map((s) => (
          <SiteLink key={s.id} to={s.url}>
            {s.name}
          </SiteLink>
        ))}
      </Drop>
    ),
  )

export function Header() {
  const { t } = useTranslation()
  const company = useCompany()
  const top = useContent()('top')
  const { m, links, servers } = useMenu()
  const [open, setOpen] = useState(false)
  const phone = company.hotline || company.phone
  const item = (l) => (
    <NavLink key={l.to} to={l.to} end={l.to === '/'}>
      {l.label}
    </NavLink>
  )
  return (
    <>
      {top.show && (
        <div className="w-top">
          <div className="w-box">
            <div className="w-row">
              {top.status && (
                <span>
                  <i className="w-dot" />
                  {top.status}
                </span>
              )}
              {phone && (
                <a href={tel(phone)}>
                  <PhoneOutlined /> {phone}
                </a>
              )}
              {company.email && (
                <a href={`mailto:${company.email}`}>
                  <MailOutlined /> {company.email}
                </a>
              )}
            </div>
            <div className="w-row">
              <Servers groups={servers} />
              <LanguageSwitch />
            </div>
          </div>
        </div>
      )}
      <header className="w-header">
        <nav className="w-box w-nav">
          <Brand />
          <button type="button" className="w-toggle" aria-label={t('website.menu')} aria-expanded={open} onClick={() => setOpen(!open)}>
            {open ? <CloseOutlined /> : <MenuOutlined />}
          </button>
          {/* নিয়ম: এখানে শুধু কাস্টমার লগিন ও বিলের লিংক; /studio, /staff, /reseller এর লিংক থাকবে না */}
          <div className={`w-links${open ? ' open' : ''}`} onClick={(e) => e.target.closest('a') && setOpen(false)}>
            {links.slice(0, MAX_LINKS).map(item)}
            {links.length > MAX_LINKS && <Drop label={t('website.more')}>{links.slice(MAX_LINKS).map(item)}</Drop>}
            {(open || !top.show) && <Servers groups={servers} />}
            {(open || !top.show) && (
              <span className={top.show ? 'w-mobile' : undefined}>
                <LanguageSwitch />
              </span>
            )}
            {m.login && (
              <Link to="/login" className="w-btn w-login">
                {m.login}
              </Link>
            )}
            <Btn to={m.pay_link}>{m.pay}</Btn>
          </div>
        </nav>
      </header>
    </>
  )
}

export function Footer() {
  const company = useCompany()
  const f = useContent()('footer')
  const { links, servers } = useMenu()
  const phone = company.hotline || company.phone
  const rows = [
    [<EnvironmentOutlined key="i" />, company.address],
    [<PhoneOutlined key="i" />, phone, phone && tel(phone)],
    [<MailOutlined key="i" />, company.email, `mailto:${company.email}`],
    [<WhatsAppOutlined key="i" />, company.whatsapp && `WhatsApp: ${company.whatsapp}`, company.whatsapp && whatsappLink(company.whatsapp)],
    [<FacebookOutlined key="i" />, company.facebook_url && 'Facebook', company.facebook_url],
  ].filter(([, value]) => value)
  return (
    <footer className="w-footer">
      <div className="w-box w-foot-grid">
        <div>
          <Brand />
          {f.text && <p>{f.text}</p>}
          {rows.map(([icon, value, href], i) => (
            <div key={i} className="w-foot-row">
              {icon}
              <SiteLink to={href}>{value}</SiteLink>
            </div>
          ))}
        </div>
        <div>
          <h3>{f.links_title}</h3>
          <div className="w-foot-links">
            {links.map((l) => (
              <Link key={l.to} to={l.to}>
                {l.label}
              </Link>
            ))}
          </div>
        </div>
        <div>
          <h3>{f.services_title}</h3>
          <div className="w-foot-links">
            {f.services.map((s, i) => (
              <SiteLink key={i} to={s.link}>
                {s.title}
              </SiteLink>
            ))}
            {servers.flatMap((g) => g.items).map((s) => (
              <SiteLink key={s.id} to={s.url}>
                {s.name}
              </SiteLink>
            ))}
          </div>
        </div>
        <div>
          <h3>{f.contact_title}</h3>
          <p>{f.contact_text}</p>
          <Btn to={f.link}>{f.button}</Btn>
        </div>
      </div>
      <div className="w-box w-copy">
        <span>
          © {YEAR} <b>{company.name}</b> · {f.rights}
        </span>
        <span>{f.slogan || company.tagline}</span>
      </div>
    </footer>
  )
}
