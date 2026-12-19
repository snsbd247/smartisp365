import { Button, Result } from 'antd'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'

// পরের ফেজের পেজের জায়গা। home = "ফিরে যান" বাটনের পাথ
export default function ComingSoon({ title, phase, home }) {
  const { t, i18n } = useTranslation()
  const num = phase?.toLocaleString(i18n.language === 'bn' ? 'bn-BD' : 'en-US')
  const navigate = useNavigate()
  return (
    <Result
      status="info"
      title={t(title)}
      subTitle={phase ? `${t('common.comingSoon')} (${t('common.phase')} ${num})` : t('common.comingSoon')}
      extra={
        home && (
          <Button type="primary" onClick={() => navigate(home)}>
            {t('common.backHome')}
          </Button>
        )
      }
    />
  )
}
