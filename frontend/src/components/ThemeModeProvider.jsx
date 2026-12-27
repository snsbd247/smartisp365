import { useEffect, useMemo, useState } from 'react'
import { App as AntApp, ConfigProvider } from 'antd'
import { ThemeModeContext } from '@/hooks/useThemeMode'
import { antdTheme, darkTheme, panelTheme } from '@/theme'
import './panel.css'

const join = (base, look) => ({ ...base, token: { ...base.token, ...look.token }, components: look.components })
const THEMES = { light: join(antdTheme, panelTheme.light), dark: join(darkTheme, panelTheme.dark) }

const STORAGE_KEY = 'smartisp.theme'

function savedMode() {
  try {
    return localStorage.getItem(STORAGE_KEY) === 'dark' ? 'dark' : 'light'
  } catch {
    return 'light'
  }
}

// Studio ও রিসেলার প্যানেলের লাইট/ডার্ক মোড; বাছাই ব্রাউজারে মনে থাকে।
// ভেতরে আলাদা AntApp, যাতে message/modal/notification ও একই থিমে আসে। প্রিন্ট সবসময় লাইট (PrintModal)।
export default function ThemeModeProvider({ children }) {
  const [mode, setMode] = useState(savedMode)

  useEffect(() => {
    document.documentElement.dataset.theme = mode
    return () => {
      delete document.documentElement.dataset.theme
    }
  }, [mode])

  const value = useMemo(
    () => ({
      mode,
      toggle: () =>
        setMode((current) => {
          const next = current === 'dark' ? 'light' : 'dark'
          try {
            localStorage.setItem(STORAGE_KEY, next)
          } catch {
            // প্রাইভেট মোডে localStorage না থাকলেও চলবে, শুধু মনে থাকবে না
          }
          return next
        }),
    }),
    [mode],
  )

  return (
    <ThemeModeContext.Provider value={value}>
      <ConfigProvider theme={THEMES[mode]}>
        <AntApp>{children}</AntApp>
      </ConfigProvider>
    </ThemeModeContext.Provider>
  )
}
