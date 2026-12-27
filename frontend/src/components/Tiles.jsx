import { Link } from 'react-router-dom'

/**
 * সংখ্যার কার্ডের সারি: items = [{ key, label, value, hint, icon, color, tone, to, onClick, on }]
 * color = blue / green / red / orange / purple / pink / grey (আইকনের রঙ) · tone = bad / good / warn (সংখ্যার রঙ)
 * to = চাপলে যে পেজে যাবে · onClick, on = ফিল্টারের মতো কার্ড · value না থাকলে (এখনো আসেনি) …
 */
export default function Tiles({ items, min }) {
  const list = items.filter(Boolean)
  return (
    <div className="tiles" style={{ '--n': list.length, '--min': min && `${min}px` }}>
      {list.map(({ key, label, value, hint, icon: Icon, color = 'blue', tone, to, onClick, on }) => {
        const Box = to ? Link : onClick ? 'button' : 'div'
        const props = to ? { to } : onClick ? { type: 'button', onClick, 'aria-pressed': on === undefined ? undefined : !!on } : {}
        return (
          <Box key={key ?? label} className={on ? 'tile on' : 'tile'} {...props}>
            {Icon && (
              <i className={`ring c-${color}`}>
                <Icon />
              </i>
            )}
            <div>
              <span>{label}</span>
              <b className={tone}>{value ?? '…'}</b>
              {hint && <small>{hint}</small>}
            </div>
          </Box>
        )
      })}
    </div>
  )
}
