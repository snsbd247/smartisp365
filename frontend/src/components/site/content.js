import { API_ORIGIN } from '@/config'
import { DEFAULTS } from './defaults'

export const imageUrl = (name) => (name ? `${API_ORIGIN}/api/v1/public/site/images/${name}` : null)

const langOf = (lang) => (DEFAULTS[lang] ? lang : 'bn')

// না বদলালে যা দেখায়। ইংরেজি আলাদা না লিখলে মালিকের বাংলা লেখাটাই দেখায়, শুরুর লেখা নয়।
export const baseOf = (content, lang, section) => ({ ...DEFAULTS[langOf(lang)][section], ...(lang === 'en' ? content?.bn?.[section] : null) })

export const sectionOf = (content, lang, section) => ({ ...baseOf(content, lang, section), ...content?.[langOf(lang)]?.[section] })
