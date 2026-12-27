import { Button, Dropdown, Tooltip } from 'antd'
import { DeleteOutlined, EditOutlined, EllipsisOutlined, EyeOutlined, PoweroffOutlined, PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAction } from '@/hooks/useAction'

const stop = (e) => e.stopPropagation()

/**
 * তালিকার প্রতি সারির বাটন, সব পেজে একই ক্রম ও আইকন: দেখা, এডিট, প্রিন্ট, চালু/বন্ধ, মুছুন, তারপর "আরো"।
 * অনুমতি বা অবস্থার কারণে যেটা লাগবে না সেটা না দিলেই (false/null) বাটন আসে না।
 *
 * onView / onEdit / onPrint : ফাংশন
 * toggle = { active, name, url } বা { …, request(active) } : বন্ধ করার আগে জিজ্ঞেস করে; help = বন্ধ করলে কী হবে
 * remove = { title, content, url } বা { …, request } : সবসময় জিজ্ঞেস করে; মোছা জিনিস রিসাইকেল বিনে যায়, না গেলে forever
 * tuck = মোছার বাটন সারিতে না রেখে "আরো" মেনুর শেষে
 * children : নিজের বিশেষ বাটন (সবার আগে) · more : মেনুর আইটেম [{ key, label, onClick, danger, icon }]
 */
export default function RowActions({ onView, onEdit, onPrint, toggle, remove, tuck, more, children }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const items = [...(more || []), tuck && remove && { key: 'delete', label: t('common.delete'), icon: <DeleteOutlined />, danger: true, onClick: () => askRemove() }].filter(Boolean)

  function flip() {
    const request = () => (toggle.request ? toggle.request(!toggle.active) : api.put(toggle.url, { active: !toggle.active }))
    if (!toggle.active) return run(request)
    confirm({ title: t('common.disableAsk', { name: toggle.name }), content: toggle.help, okText: t('common.disable'), request })
  }

  function askRemove() {
    const { content, forever, url, ...rest } = remove
    confirm({
      okText: t('common.delete'),
      request: () => api.delete(url),
      ...rest,
      content: (
        <>
          {content && <p style={{ marginTop: 0 }}>{content}</p>}
          {t(forever ? 'common.cannotUndo' : 'trash.note')}
        </>
      ),
    })
  }

  const icon = (key, label, Icon, onClick, className) => (
    <Tooltip key={key} title={label}>
      <Button size="small" type="text" icon={<Icon />} aria-label={label} className={className} onClick={onClick} />
    </Tooltip>
  )

  return (
    // সারিতে ক্লিক করলে যেসব তালিকা খোলে, সেখানে বাটনের ক্লিক যেন সারিতে না যায়
    <span role="presentation" onClick={stop} onKeyDown={stop}>
      <span className="row-tools">
        {children}
        {onView && icon('view', t('common.view'), EyeOutlined, onView, 't-view')}
        {onEdit && icon('edit', t('common.edit'), EditOutlined, onEdit)}
        {onPrint && icon('print', t('common.print'), PrinterOutlined, onPrint)}
        {toggle && icon('toggle', t(toggle.active ? 'common.disable' : 'common.enable'), PoweroffOutlined, flip, toggle.active ? 't-off' : 't-on')}
        {remove && !tuck && icon('delete', t('common.delete'), DeleteOutlined, askRemove, 't-del')}
        {items.length > 0 && (
          <Dropdown trigger={['click']} menu={{ items }}>
            <Button size="small" type="text" icon={<EllipsisOutlined />} aria-label={t('cust.more')} />
          </Dropdown>
        )}
      </span>
    </span>
  )
}
