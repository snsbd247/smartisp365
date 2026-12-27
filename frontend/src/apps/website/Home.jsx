import { Link } from 'react-router-dom'
import { Carousel } from 'antd'
import { CheckOutlined, WalletOutlined } from '@ant-design/icons'
import { useCompany } from '@/hooks/useCompany'
import { usePageTitle } from '@/hooks/usePageTitle'
import { Btn, Check, DarkBg, Eyebrow, Icon, Section, SiteLink } from './parts'
import { tel } from './links'
import { PlanSection } from './Packages'
import { FaqList, PostCard } from './SitePages'
import { useContent, useSite } from './useSite'

// ব্যানারের ছবি (Studio → ওয়েবসাইট → ব্যানার)
function Banners({ items }) {
  if (!items?.length) return null
  return (
    <Carousel autoplay={{ dotDuration: true }} autoplaySpeed={5000} arrows={items.length > 1}>
      {items.map((b) => (
        <div key={b.id}>
          <SiteLink to={b.link_url}>
            <div className="site-banner" style={{ backgroundImage: `url("${b.image}")` }}>
              {(b.title || b.subtitle) && (
                <div className="site-banner-text">
                  {b.title && <strong>{b.title}</strong>}
                  {b.subtitle && <p>{b.subtitle}</p>}
                </div>
              )}
            </div>
          </SiteLink>
        </div>
      ))}
    </Carousel>
  )
}

function Hero({ c, stats }) {
  return (
    <DarkBg image={c.image} className="w-hero">
      <div className="w-box w-hero-in">
        {c.badge && (
          <div className="w-badge">
            <i />
            {c.badge}
          </div>
        )}
        <h1>{c.title}</h1>
        {c.text && <p>{c.text}</p>}
        <div className="w-actions">
          <Btn to={c.link}>{c.button}</Btn>
          <Btn to={c.link2} line>
            {c.button2}
          </Btn>
        </div>
      </div>
      {stats.show && stats.items.length > 0 && (
        <div className="w-stats">
          <div className="w-box">
            {stats.items.slice(0, 4).map((s, i) => (
              <div key={i}>
                <strong>{s.value}</strong>
                <span>{s.label}</span>
              </div>
            ))}
          </div>
        </div>
      )}
    </DarkBg>
  )
}

function Why({ c }) {
  return (
    <section className="w-sec w-soft w-why">
      <div className="w-box w-split">
        <DarkBg as="div" image={c.image} className="w-visual">
          {c.badge_value && (
            <div className="w-float w-float-top">
              <strong>{c.badge_value}</strong>
              {c.badge_label}
            </div>
          )}
          {c.card_title && (
            <div className="w-float w-float-main">
              <Check />
              <div>
                <strong>{c.card_title}</strong>
                {c.card_text}
              </div>
            </div>
          )}
        </DarkBg>
        <div>
          <Eyebrow>{c.eyebrow}</Eyebrow>
          <h2>{c.title}</h2>
          <p className="w-lead">{c.text}</p>
          <div className="w-points">
            {c.points.map((p, i) => (
              <div key={i}>
                <Check />
                {p.title}
              </div>
            ))}
          </div>
          <Btn to={c.link}>{c.button}</Btn>
        </div>
      </div>
    </section>
  )
}

function Payment({ c, link }) {
  return (
    <section className="w-sec w-pay">
      <div className="w-box w-split">
        <div>
          <Eyebrow>{c.eyebrow}</Eyebrow>
          <h2>{c.title}</h2>
          <p className="w-lead">{c.text}</p>
          <div className="w-methods">
            {c.methods.map((m, i) => (
              <span key={i} style={{ color: m.color || undefined }}>
                {m.title}
              </span>
            ))}
          </div>
          <Btn to={link || '/pay'}>{c.button}</Btn>
        </div>
        {c.card_title && (
          <div className="w-paycard">
            <div className="w-icon">
              <WalletOutlined />
            </div>
            <strong>{c.card_title}</strong>
            <p>{c.card_text}</p>
            <b>{c.card_note}</b>
          </div>
        )}
      </div>
    </section>
  )
}

function Help({ c }) {
  const company = useCompany()
  const phone = company.hotline || company.phone
  return (
    <DarkBg image={c.image} className="w-help">
      <div className="w-box">
        <div>
          <Eyebrow>{c.eyebrow}</Eyebrow>
          <h2>{c.title}</h2>
          <p>{c.text}</p>
          <Btn to={c.link}>{c.button}</Btn>
        </div>
        {phone && (
          <div className="w-hot">
            <small>{c.hotline}</small>
            <a href={tel(phone)}>{phone}</a>
            {c.note && <b>● {c.note}</b>}
            {company.email && <a href={`mailto:${company.email}`}>{company.email}</a>}
          </div>
        )}
      </div>
    </DarkBg>
  )
}

export default function Home() {
  const content = useContent()
  const { data: site } = useSite()
  usePageTitle(null)
  const [features, why, payment, help, reviews, news, faqs] = ['features', 'why', 'payment', 'help', 'reviews', 'news', 'faqs'].map(content)

  return (
    <>
      <Hero c={content('hero')} stats={content('stats')} />
      {content('banners').show && <Banners items={site?.banners} />}
      {features.show && (
        <Section c={features}>
          <div className="w-grid" data-count={features.items.length}>
            {features.items.map((f, i) => (
              <article key={i} className="w-card">
                <span className="w-no" aria-hidden="true">
                  {String(i + 1).padStart(2, '0')}
                </span>
                <div className="w-icon">
                  <Icon name={f.icon} />
                </div>
                <h3>{f.title}</h3>
                <p>{f.text}</p>
              </article>
            ))}
          </div>
        </Section>
      )}
      {why.show && <Why c={why} />}
      <PlanSection home />
      {payment.show && <Payment c={payment} link={content('menu').pay_link} />}
      {help.show && <Help c={help} />}
      {reviews.show && reviews.items.length > 0 && (
        <Section c={reviews} soft>
          <div className="w-grid" data-count={reviews.items.length}>
            {reviews.items.map((r, i) => (
              <article key={i} className="w-card w-quote">
                <div className="w-stars" role="img" aria-label={`${r.stars}/5`}>
                  {'★'.repeat(r.stars)}
                </div>
                <p>“{r.text}”</p>
                <div className="w-person">
                  <i>{r.name ? r.name.trim().split(/\s+/).slice(0, 2).map((w) => new Intl.Segmenter('bn').segment(w)[Symbol.iterator]().next().value.segment).join('') : <CheckOutlined />}</i>
                  <div>
                    <strong>{r.name}</strong>
                    {r.role}
                  </div>
                </div>
              </article>
            ))}
          </div>
        </Section>
      )}
      {news.show && site?.posts.length > 0 && (
        <Section c={news}>
          <div className="w-grid" data-count={site.posts.length}>
            {site.posts.map((p) => (
              <PostCard key={p.id} post={p} />
            ))}
          </div>
          <div className="w-more">
            <Link to="/blog">{news.all}</Link>
          </div>
        </Section>
      )}
      {faqs.show && site?.faqs.length > 0 && (
        <Section c={faqs} soft>
          <div style={{ maxWidth: 860, margin: '0 auto' }}>
            <FaqList faqs={site.faqs.slice(0, 6)} />
          </div>
        </Section>
      )}
    </>
  )
}
