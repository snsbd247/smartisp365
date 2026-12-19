import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import bn from './bn'
import en from './en'

const saved = localStorage.getItem('lang')

i18n.use(initReactI18next).init({
  resources: { bn: { translation: bn }, en: { translation: en } },
  lng: saved || 'bn',
  fallbackLng: 'bn',
  interpolation: { escapeValue: false },
})

export function setLanguage(lng) {
  localStorage.setItem('lang', lng)
  i18n.changeLanguage(lng)
  document.documentElement.lang = lng
}

export default i18n
