import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import bn from './bn'
import en from './en'

const saved = localStorage.getItem('lang')
const lng = saved === 'en' ? 'en' : 'bn'

// <html lang> এ বাংলা সংখ্যার ফন্ট চালু-বন্ধ হয় (index.css)
document.documentElement.lang = lng

i18n.use(initReactI18next).init({
  resources: { bn: { translation: bn }, en: { translation: en } },
  lng,
  fallbackLng: 'bn',
  interpolation: { escapeValue: false },
})

// সার্ভারের লেখাও নতুন ভাষায় আনতে App.jsx সব তথ্য আবার আনে
export function setLanguage(lng) {
  localStorage.setItem('lang', lng)
  document.documentElement.lang = lng
  i18n.changeLanguage(lng)
}

export default i18n
