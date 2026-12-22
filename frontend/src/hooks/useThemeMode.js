import { createContext, useContext } from 'react'

// Studio ও রিসেলার প্যানেলের লাইট/ডার্ক মোড (components/ThemeModeProvider)
export const ThemeModeContext = createContext({ mode: 'light', toggle: () => {} })

export function useThemeMode() {
  return useContext(ThemeModeContext)
}
