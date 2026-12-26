import { Button, Dropdown, Space, Tooltip } from 'antd'
import { CheckCircleOutlined, DeleteOutlined, EditOutlined, EyeOutlined, MoreOutlined, PrinterOutlined, StopOutlined } from '@ant-design/icons'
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
 * children : নিজের বিশেষ বাটন (সবার আগে) · more : মেনুর আইটেম [{ key, label, onClick, danger, icon }]
 */
export default function RowActions({ onView, onEdit, onPrint, toggle, remove, more, children }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const items = (more || []).filter(Boolean)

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

  const icon = (key, label, Icon, onClick, props) => (
    <Tooltip key={key} title={label}>
      <Button size="small" type="text" icon={<Icon />} aria-label={label} onClick={onClick} {...props} />
    </Tooltip>
  )

  return (
    // সারিতে ক্লিক করলে যেসব তালিকা খোলে, সেখানে বাটনের ক্লিক যেন সারিতে না যায়
    <span role="presentation" onClick={stop} onKeyDown={stop}>
      <Space size={2}>
        {children}
        {onView && icon('view', t('common.view'), EyeOutlined, onView)}
        {onEdit && icon('edit', t('common.edit'), EditOutlined, onEdit)}
        {onPrint && icon('print', t('common.print'), PrinterOutlined, onPrint)}
        {toggle && icon('toggle', t(toggle.active ? 'common.disable' : 'common.enable'), toggle.active ? StopOutlined : CheckCircleOutlined, flip, toggle.active ? undefined : { style: { color: '#389E0D' } })}
        {remove && icon('delete', t('common.delete'), DeleteOutlined, askRemove, { danger: true })}
        {items.length > 0 && (
          <Dropdown trigger={['click']} menu={{ items }}>
            <Button size="small" type="text" icon={<MoreOutlined />} aria-label={t('cust.more')} />
          </Dropdown>
        )}
      </Space>
    </span>
  )
}
