// আইকন ও শিরোনামসহ সাদা কার্ড (কাস্টমার ডিটেইলসের মতো পেজে)
export default function Section({ icon, title, note, extra, className = '', children }) {
  return (
    <section className={`panel-card section ${className}`}>
      <header>
        {icon}
        <h2>
          {title} {note && <small>{note}</small>}
        </h2>
        {extra}
      </header>
      {children}
    </section>
  )
}
