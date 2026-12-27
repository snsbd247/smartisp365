import { Link } from 'react-router-dom'
import { CheckOutlined, WifiOutlined } from '@ant-design/icons'
import { imageUrl } from '@/components/site/content'
import { ICONS } from '@/components/site/icons'
import { usePageTitle } from '@/hooks/usePageTitle'
import fiber from './fiber.webp' // Unsplash (বিনামূল্যে ব্যবহারের লাইসেন্স): photo-1597733336794-12d05021d510
import { useContent } from './useSite'

export function Icon({ name }) {
  const Shape = ICONS[name] ?? WifiOutlined
  return <Shape />
}

// সাইটের ভেতরের ঠিকানা রাউটারে, বাইরেরটা নতুন ট্যাবে
export function SiteLink({ to, children, ...props }) {
  if (!to) return <span {...props}>{children}</span>
  if (to.startsWith('/')) return <Link to={to} {...props}>{children}</Link>
  return <a href={to} {...(/^https?:/i.test(to) && { target: '_blank', rel: 'noreferrer' })} {...props}>{children}</a>
}

export function Btn({ to, line, children, ...props }) {
  if (!children || !to) return null
  return (
    <SiteLink to={to} className={`w-btn${line ? ' w-btn-line' : ''}`} {...props}>
      {children}{!line && ' →'}
    </SiteLink>
  )
}

// গাঢ় পটভূমি: Studio থেকে দেওয়া ছবি, না থাকলে ফাইবারের ছবি
export function DarkBg({ as: Tag = 'section', image, className = '', children }) {
  return (
    <Tag className={`w-dark-bg ${className}`} style={{ backgroundImage: `url("${imageUrl(image) ?? fiber}")` }}>
      {children}
    </Tag>
  )
}

export const Eyebrow = ({ children }) => (children ? <span className="w-eyebrow">{children}</span> : null)

export function Head({ c }) {
  return (
    <div className="w-head">
      <Eyebrow>{c.eyebrow}</Eyebrow>
      {c.title && <h2>{c.title}</h2>}
      {c.text && <p>{c.text}</p>}
    </div>
  )
}

export const Check = () => (
  <span className="w-check">
    <CheckOutlined />
  </span>
)

export function Section({ c, soft, children }) {
  return (
    <section className={`w-sec${soft ? ' w-soft' : ''}`}>
      <div className="w-box">
        <Head c={c} />
        {children}
      </div>
    </section>
  )
}

export function Steps({ name, soft }) {
  const c = useContent()(name)
  if (!c.show || !c.items.length) return null
  return (
    <Section c={c} soft={soft}>
      <div className="w-grid" data-count={c.items.length}>
        {c.items.map((s, i) => (
          <article key={i} className="w-card w-step">
            <b>{String(i + 1).padStart(2, '0')}</b>
            <h3>{s.title}</h3>
            <p>{s.text}</p>
          </article>
        ))}
      </div>
    </Section>
  )
}

function Cta() {
  const c = useContent()('cta')
  if (!c.show) return null
  return (
    <section className="w-cta">
      <div className="w-box">
        <div>
          <h2>{c.title}</h2>
          <p>{c.text}</p>
        </div>
        <Btn to={c.link}>{c.button}</Btn>
      </div>
    </section>
  )
}

// ভেতরের সব পাতার খোলস: উপরে শিরোনামের পট্টি, নিচে যোগাযোগের ডাক। name দিলে লেখা আসে Studio এর "পাতার শিরোনাম" থেকে
export function Page({ name, title, text, image, cta = true, bare, children }) {
  const content = useContent()
  const heads = content('heads')
  const shown = name ? heads[`${name}_title`] : title
  const intro = name ? heads[`${name}_text`] : text
  usePageTitle(shown)
  return (
    <>
      <DarkBg image={image || heads.image} className="w-inner">
        <div className="w-box">
          <div className="w-crumbs">
            <Link to="/">{content('menu').home || '⌂'}</Link>
            <span>›</span>
            <span>{shown}</span>
          </div>
          <h1>{shown}</h1>
          {intro && <p>{intro}</p>}
        </div>
      </DarkBg>
      {bare ? children : <div className="w-box w-page">{children}</div>}
      {cta && <Cta />}
    </>
  )
}
