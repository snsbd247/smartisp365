import { Link } from 'react-router-dom'
import { HomeOutlined, RightOutlined } from '@ant-design/icons'
import { usePageTitle } from '@/hooks/usePageTitle'

// পেজের শিরোনাম + ডান পাশে অ্যাকশন বাটন বা সংখ্যার কার্ড (UI.md §৩)
// crumbs = [{ to, label }] : শিরোনামের উপরে কোথায় আছি
export default function PageHeader({ title, extra, crumbs }) {
  usePageTitle(typeof title === 'string' ? title : null) // ব্রাউজার ট্যাব ও তালিকা প্রিন্টের শিরোনাম
  return (
    <div className="page-head">
      <div>
        {crumbs && (
          <nav className="crumbs">
            <HomeOutlined />
            {crumbs.map((c) => (
              <Link key={c.to} to={c.to}>
                {c.label}
              </Link>
            ))}
            <RightOutlined /> <span>{title}</span>
          </nav>
        )}
        <h1>{title}</h1>
      </div>
      {extra}
    </div>
  )
}
