import { Steps } from 'antd'
import { useTranslation } from 'react-i18next'

// কাস্টমারের অনুরোধ কোন ধাপে: প্যাকেজ বদল ২ ধাপ, লাইন সরানো ৪ ধাপ (পোর্টাল ও Studio একই)
export default function RequestStages({ request, vertical = false }) {
  const { t } = useTranslation()
  const { type, status, visit } = request
  const stages = type === 'package' ? ['sent', 'changed'] : ['sent', 'approved', 'visit', 'moved']
  const done = status === 'completed' ? stages.length : visit ? 2 : 1 // visit = অনুমোদনের পর টেকনিশিয়ানের কাজ খোলা হয়েছে
  const stopped = ['rejected', 'cancelled'].includes(status)
  return (
    <Steps
      size="small"
      orientation={vertical ? 'vertical' : 'horizontal'}
      current={Math.min(done, stages.length - 1)}
      status={stopped ? 'error' : status === 'completed' ? 'finish' : 'process'}
      items={stages.map((s) => ({ title: t(`sreq.stage.${s}`) }))}
    />
  )
}
