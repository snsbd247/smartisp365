import { Empty, Spin, theme } from 'antd'

/**
 * মোবাইলের সহজ তালিকা: প্রতি সারিতে বাঁয়ে তথ্য, ডানে টাকা।
 * antd এর List বাদ যাচ্ছে (deprecated), তাই নিজের ছোট কম্পোনেন্ট।
 */
export default function RowList({ items, render, onClick, loading = false, empty = null, rowKey = 'id' }) {
  const { token } = theme.useToken()

  if (loading) {
    return (
      <div style={{ padding: 24, textAlign: 'center' }}>
        <Spin />
      </div>
    )
  }
  if (items.length === 0) {
    return empty ?? <Empty style={{ padding: 24 }} image={Empty.PRESENTED_IMAGE_SIMPLE} />
  }

  return items.map((item, i) => {
    const style = {
      display: 'flex',
      alignItems: 'center',
      justifyContent: 'space-between',
      gap: 12,
      padding: '12px 16px',
      borderTop: i > 0 ? `1px solid ${token.colorSplit}` : undefined,
      cursor: onClick ? 'pointer' : undefined,
    }
    if (!onClick) {
      return (
        <div key={item[rowKey]} style={style}>
          {render(item)}
        </div>
      )
    }
    return (
      <div
        key={item[rowKey]}
        style={style}
        role="button"
        tabIndex={0}
        onClick={() => onClick(item)}
        onKeyDown={(e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault()
            onClick(item)
          }
        }}
      >
        {render(item)}
      </div>
    )
  })
}
