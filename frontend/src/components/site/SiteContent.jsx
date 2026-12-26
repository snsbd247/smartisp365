import './site.css'

// html সার্ভারে Markdown থেকে তৈরি (Cms/Support/Markdown): ভেতরে কাঁচা HTML বা javascript: লিংক থাকে না
export default function SiteContent({ html }) {
  return <div className="site-content" dangerouslySetInnerHTML={{ __html: html }} />
}
