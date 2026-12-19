import { Segmented } from 'antd'
import { useTranslation } from 'react-i18next'
import { setLanguage } from '@/i18n'

export default function LanguageSwitch() {
  const { i18n } = useTranslation()
  return (
    <Segmented
      size="small"
      value={i18n.language}
      options={[
        { label: 'বাংলা', value: 'bn' },
        { label: 'EN', value: 'en' },
      ]}
      onChange={setLanguage}
    />
  )
}
