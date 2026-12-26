import { App, Input } from 'antd'
import { LinkOutlined, MessageOutlined, WhatsAppOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'

/**
 * বিল (invoice) বা রসিদ (payment) কাস্টমারকে পাঠানো: WhatsApp, SMS বা লিংক কপি।
 * লিংকে লগিন ছাড়াই ওই একটা কাগজ খোলে (/b/…)। শুধু Studio তে।
 * itemsFor(type, id) = মেনুর আইটেম · sms(type, id) = একসাথে অনেকগুলোয় (BulkBar)
 */
export function useShare() {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const { can, base } = useAuth()

  const post = (type, id, via) => api.post(`/studio/billing/share/${type}/${id}`, { via })

  async function attempt(work) {
    try {
      return await work()
    } catch (e) {
      message.error(apiErrorMessage(e))
      return null
    }
  }

  async function whatsapp(type, id) {
    // ক্লিকের সাথে সাথে না খুললে ব্রাউজার জানালা আটকে দেয়
    const tab = window.open('', '_blank')
    if (tab) tab.opener = null
    const res = await attempt(() => post(type, id, 'whatsapp'))
    if (!res) return tab?.close()
    if (tab) tab.location.replace(res.data.data.whatsapp)
    else window.location.assign(res.data.data.whatsapp)
  }

  async function sms(type, id) {
    const res = await attempt(() => post(type, id, 'sms'))
    if (res) message.success(res.data.message)
  }

  async function copy(type, id) {
    const res = await attempt(() => post(type, id, 'link'))
    if (!res) return
    const { url, text } = res.data.data
    try {
      await navigator.clipboard.writeText(url)
      message.success(t('share.copied'))
    } catch {
      // http তে ব্রাউজার কপি করতে দেয় না, তাই লেখাটা দেখানো
      modal.info({ title: t('share.copy'), width: 520, okText: t('common.close'), content: <Input.TextArea readOnly autoSize value={text} onFocus={(e) => e.target.select()} /> })
    }
  }

  const allowed = base === '/studio' && can('billing.view')
  const itemsFor = (type, id) =>
    allowed
      ? [
          { key: 'wa', icon: <WhatsAppOutlined />, label: t('share.whatsapp'), onClick: () => whatsapp(type, id) },
          can('sms.send') && { key: 'sms', icon: <MessageOutlined />, label: t('share.sms'), onClick: () => modal.confirm({ title: t('share.smsAsk'), okText: t('sms.send'), cancelText: t('common.cancel'), onOk: () => sms(type, id) }) },
          { key: 'link', icon: <LinkOutlined />, label: t('share.copy'), onClick: () => copy(type, id) },
        ].filter(Boolean)
      : []

  return { itemsFor, canSms: allowed && can('sms.send'), smsEach: (type, id) => post(type, id, 'sms') }
}
