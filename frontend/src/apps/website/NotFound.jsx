import { Link } from 'react-router-dom'
import { Button, Result } from 'antd'
import { useTranslation } from 'react-i18next'

export default function NotFound() {
  const { t } = useTranslation()
  return (
    <Result
      status="404"
      title="404"
      subTitle={t('website.notFound')}
      extra={
        <Link to="/">
          <Button type="primary">{t('website.goHome')}</Button>
        </Link>
      }
    />
  )
}
