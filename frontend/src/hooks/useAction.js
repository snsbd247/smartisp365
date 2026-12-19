import { App } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'

// বাটনের কাজ: API কল, বার্তা দেখানো, তারপর খোলা পেজের ডাটা নতুন করে আনা
export function useAction() {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()

  async function run(request) {
    try {
      const res = await request()
      if (res.data?.message) message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['studio'] })
      return res
    } catch (e) {
      message.error(apiErrorMessage(e))
      return null
    }
  }

  // মোছা, বন্ধ করা ইত্যাদির আগে নিশ্চিত করা
  function confirm({ title, content, okText, danger = true, request, onDone }) {
    modal.confirm({
      title,
      content,
      okText: okText || t('common.yes'),
      okButtonProps: { danger },
      cancelText: t('common.cancel'),
      onOk: async () => {
        const res = await run(request)
        if (res) onDone?.(res)
      },
    })
  }

  return { run, confirm }
}
