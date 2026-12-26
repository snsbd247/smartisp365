import { Btn, DarkBg, Eyebrow, Icon, Page } from './parts'
import { useContent } from './useSite'

// /about
export default function About() {
  const content = useContent()
  const c = content('about')
  const stats = content('stats')
  return (
    <Page name="about" bare>
      <section className="w-sec">
        <div className="w-box">
          <div className="w-split" style={{ marginBottom: 56 }}>
            <div>
              <Eyebrow>{c.eyebrow}</Eyebrow>
              <h2>{c.title}</h2>
              <p className="w-lead" style={{ marginBottom: 30 }}>
                {c.text}
              </p>
              <Btn to={c.link}>{c.button}</Btn>
            </div>
            <DarkBg as="div" image={c.image} className="w-visual">
              {stats.show && stats.items.length > 0 && (
                <div className="w-float w-float-main" style={{ justifyContent: 'space-around', textAlign: 'center' }}>
                  {stats.items.slice(0, 3).map((s, i) => (
                    <div key={i}>
                      <strong style={{ color: 'var(--green-dark)', fontSize: 22 }}>{s.value}</strong>
                      {s.label}
                    </div>
                  ))}
                </div>
              )}
            </DarkBg>
          </div>
          <div className="w-grid" data-count={c.values.length}>
            {c.values.map((v, i) => (
              <article key={i} className="w-card">
                <div className="w-icon">
                  <Icon name={v.icon} />
                </div>
                <h3>{v.title}</h3>
                <p>{v.text}</p>
              </article>
            ))}
          </div>
        </div>
      </section>
    </Page>
  )
}
