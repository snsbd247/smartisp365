import { useEffect } from 'react'
import { Route, Routes, useLocation } from 'react-router-dom'
import { ConfigProvider } from 'antd'
import FullPageSpin from '@/components/FullPageSpin'
import About from './About'
import Apply from './Apply'
import BillPage from './BillPage'
import Home from './Home'
import Hotspot, { Unpaid } from './Hotspot'
import { Footer, Header } from './Layout'
import NotFound from './NotFound'
import Packages from './Packages'
import QuickPay, { QuickPayResult } from './QuickPay'
import { Blog, Contact, Coverage, Faq, SitePage } from './SitePages'
import { useContent, useSite } from './useSite'
import './website.css'

// domainname.com/ — ওয়েবসাইট। সব লেখা, ছবি ও রং আসে Studio → ওয়েবসাইট থেকে (শুরুর লেখা components/site/defaults.js)
export default function WebsiteApp() {
  const site = useSite()
  const theme = useContent()('theme')
  const { pathname, hash } = useLocation()

  useEffect(() => {
    if (!hash) window.scrollTo(0, 0)
  }, [pathname, hash])

  // না হলে মালিকের লেখা আসার আগে শুরুর লেখা এক ঝলক দেখা যেত; সার্ভার না পেলে শুরুর লেখাই চলে
  if (site.isPending) return <FullPageSpin />
  return (
    <ConfigProvider theme={{ token: { colorPrimary: theme.primary || undefined, colorLink: theme.primary || undefined, colorInfo: theme.primary || undefined, borderRadius: 10, controlHeightLG: 46 } }}>
      <div className="site" style={{ '--green': theme.primary || undefined, '--navy': theme.dark || undefined }}>
        <Header />
        <main>
          <Routes>
            <Route index element={<Home />} />
            <Route path="packages" element={<Packages />} />
            <Route path="about" element={<About />} />
            <Route path="page/:slug" element={<SitePage type="page" />} />
            <Route path="blog" element={<Blog />} />
            <Route path="blog/:slug" element={<SitePage type="post" />} />
            <Route path="faq" element={<Faq />} />
            <Route path="coverage" element={<Coverage />} />
            <Route path="contact" element={<Contact />} />
            <Route path="apply" element={<Apply />} />
            <Route path="pay" element={<QuickPay />} />
            <Route path="pay/result" element={<QuickPayResult />} />
            <Route path="b/:token" element={<BillPage />} />
            <Route path="hotspot" element={<Hotspot />} />
            <Route path="unpaid" element={<Unpaid />} />
            <Route path="*" element={<NotFound />} />
          </Routes>
        </main>
        <Footer />
      </div>
    </ConfigProvider>
  )
}
