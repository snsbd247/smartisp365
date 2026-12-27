import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { money, speed } from '@/utils/money'
import { Btn, Head, Page, Steps } from './parts'
import { useConnectionOptions } from './useConnectionOptions'
import { useContent } from './useSite'

function Plan({ p, form }) {
  const { t } = useTranslation()
  const c = useContent()('packages')
  const lines = p.features?.length ? p.features : c.features.map((f) => f.title)
  return (
    <article className={`w-plan${p.is_popular ? ' w-popular' : ''}`}>
      {p.is_popular && c.popular && <span className="w-tag">{c.popular}</span>}
      <h3>{p.name}</h3>
      <div className="w-speed">
        {speed(p.download_kbps)} <small>{t('website.speed')}</small>
      </div>
      <div className="w-price">
        {money(p.price)} / {p.validity > 1 ? `${p.validity} ` : ''}
        {t(`pkg.units.${p.validity_unit}`)}
      </div>
      <ul>
        {lines.map((line) => (
          <li key={line}>✓ {line}</li>
        ))}
      </ul>
      <Btn to={form ? `/apply?package=${p.id}` : '/contact'}>{c.button}</Btn>
    </article>
  )
}

// হোমে তিনটা, জনপ্রিয়টা মাঝে
function pickThree(plans) {
  const popular = plans.findIndex((p) => p.is_popular)
  const start = Math.max(0, Math.min(popular - 1, plans.length - 3))
  return plans.slice(start, start + 3)
}

// home = হোমে শুধু বাছাই করাগুলো, আর নিচে "সব দেখুন"
export function PlanSection({ home }) {
  const { t } = useTranslation()
  const c = useContent()('packages')
  const { data } = useConnectionOptions()
  if (home && !c.show) return null
  const all = data?.packages ?? []
  const plans = home ? pickThree(all.filter((p) => p.show_on_home)) : all
  return (
    <section className="w-sec w-plans" id="packages">
      <div className="w-box">
        <Head c={c} />
        {data && !plans.length && <p className="w-lead" style={{ textAlign: 'center' }}>{t('website.packagesSoonText')}</p>}
        <div className="w-grid" data-count={plans.length}>
          {plans.map((p) => (
            <Plan key={p.id} p={p} form={data.form} />
          ))}
        </div>
        {home && c.all && all.length > plans.length && (
          <div className="w-more">
            <Link to="/packages">{c.all} →</Link>
          </div>
        )}
      </div>
    </section>
  )
}

// /packages
export default function Packages() {
  return (
    <Page name="packages" bare>
      <PlanSection />
      <Steps name="steps" soft />
    </Page>
  )
}
