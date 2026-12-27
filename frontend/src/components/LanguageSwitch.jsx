import { Segmented } from 'antd'
import { useTranslation } from 'react-i18next'
import { setLanguage } from '@/i18n'

export default function LanguageSwitch() {
  const { t, i18n } = useTranslation()
  return (
    <Segmented
      size="small"
      value={i18n.language}
      options={[
        { label: t('common.languages.bn'), value: 'bn' },
        { label: t('common.languages.en'), value: 'en' },
      ]}
      onChange={setLanguage}
    />
  )
}
