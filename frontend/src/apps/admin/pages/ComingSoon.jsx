import { Button, Result } from 'antd'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'

export default function ComingSoon({ title, phase }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  return (
    <Result
      status="info"
      title={t(title)}
      subTitle={`${t('common.comingSoon')} (${t('common.phase')} ${phase})`}
      extra={
        <Button type="primary" onClick={() => navigate('/')}>
          {t('common.backHome')}
        </Button>
      }
    />
  )
}
