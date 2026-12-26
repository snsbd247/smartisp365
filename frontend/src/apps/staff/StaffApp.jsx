import { Suspense, lazy } from 'react'
import { Link, Navigate, Route, Routes } from 'react-router-dom'
import { Button } from 'antd'
import { useTranslation } from 'react-i18next'
import { DollarOutlined, FieldTimeOutlined, InboxOutlined, ScheduleOutlined, SearchOutlined, UserOutlined } from '@ant-design/icons'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import LoginPage from '@/components/LoginPage'
import InstallApp from '@/components/InstallApp'
import MobileShell from '@/components/MobileShell'
import NotificationBell from '@/components/NotificationBell'
import ProfileCard from '@/components/ProfileCard'
import Collection from './pages/Collection'
import CustomerView from './pages/CustomerView'
import MyStock from './pages/MyStock'
import NewConnection from './pages/NewConnection'
import Search from './pages/Search'
import Tasks from './pages/Tasks'
import TicketView from './pages/TicketView'
import WorkOrderView from './pages/WorkOrderView'

const MyHrPage = lazy(() => import('./pages/MyHrPage'))
const MapPoint = lazy(() => import('./pages/MapPoint'))

// UI.md §৬: নিচে ট্যাব বার — আজকের কাজ · কালেকশন · কাস্টমার সার্চ · আমার মাল · প্রোফাইল
const tabs = [
  { path: '/staff/home', icon: <ScheduleOutlined />, label: 'staff.tasks', also: ['/staff/tickets', '/staff/work-orders', '/staff/new-connection', '/staff/map-point'] },
  { path: '/staff/collection', icon: <DollarOutlined />, label: 'staff.collection' },
  { path: '/staff/search', icon: <SearchOutlined />, label: 'staff.search', also: ['/staff/customers'] },
  { path: '/staff/stock', icon: <InboxOutlined />, label: 'inv.staffTab' },
  { path: '/staff/profile', icon: <UserOutlined />, label: 'common.profile', also: ['/staff/hr'] },
]

function Shell() {
  const { user } = useAuth()
  return <MobileShell tabs={tabs} color="#00838F" subtitle={user?.role_labels?.join(', ')} extra={<NotificationBell light />} />
}

function Profile() {
  const { t } = useTranslation()
  const { user } = useAuth()
  return (
    <>
      <Link to="/staff/hr">
        <Button block size="large" type="primary" icon={<FieldTimeOutlined />} style={{ marginBottom: 16 }}>
          {t('hr.myHr')}
        </Button>
      </Link>
      <InstallApp />
      <ProfileCard
        items={[
          ['profile.name', user.name],
          ['login.mobile', user.mobile],
          ['profile.role', user.role_labels?.join(', ')],
          ['profile.branch', user.branch?.name],
        ]}
      />
    </>
  )
}

// /staff — স্টাফ লগিন, /staff/* — স্টাফ অ্যাপ: আজকের কাজ (মাঠের কাজ ও টিকেট), কাস্টমার সার্চ, বিল নেওয়া, কালেকশন
export default function StaffApp() {
  return (
    <PanelProvider panel="staff">
      {/* ফোনের হোম স্ক্রিনে অ্যাপ হিসেবে বসানো (HTTPS এ) */}
      <link rel="manifest" href={`${import.meta.env.BASE_URL}staff.json`} />
      <link rel="apple-touch-icon" href={`${import.meta.env.BASE_URL}staff-192.png`} />
      <meta name="theme-color" content="#00838F" />
      <Routes>
        <Route
          index
          element={
            <LoginPage
              title="login.staffTitle"
              loginLabel="login.mobile"
              loginPlaceholder="01XXXXXXXXX"
              large
              background="linear-gradient(135deg, #00695C 0%, #00838F 100%)"
            />
          }
        />
        <Route
          element={
            <RequireAuth>
              <Shell />
            </RequireAuth>
          }
        >
          <Route path="home" element={<Tasks />} />
          <Route path="tickets/:id" element={<TicketView />} />
          <Route path="work-orders/:id" element={<WorkOrderView />} />
          <Route path="new-connection" element={<NewConnection />} />
          <Route path="map-point" element={<Suspense fallback={null}><MapPoint /></Suspense>} />
          <Route path="hr" element={<Suspense fallback={null}><MyHrPage /></Suspense>} />
          <Route path="collection" element={<Collection />} />
          <Route path="search" element={<Search />} />
          <Route path="stock" element={<MyStock />} />
          <Route path="customers/:id" element={<CustomerView />} />
          <Route path="profile" element={<Profile />} />
          <Route path="*" element={<Navigate to="/staff/home" replace />} />
        </Route>
      </Routes>
    </PanelProvider>
  )
}
