import { Typography } from 'antd'

// পেজের শিরোনাম + ডান পাশে অ্যাকশন বাটন (UI.md §৩)
export default function PageHeader({ title, extra }) {
  return (
    <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginBottom: 16 }}>
      <Typography.Title level={4} style={{ margin: 0 }}>
        {title}
      </Typography.Title>
      {extra}
    </div>
  )
}
