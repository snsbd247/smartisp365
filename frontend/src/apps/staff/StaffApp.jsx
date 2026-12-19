import { Navigate, Route, Routes } from 'react-router-dom'
import { DollarOutlined, ScheduleOutlined, SearchOutlined, UserOutlined } from '@ant-design/icons'
import { Alert, Card, Empty, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import LoginPage from '@/components/LoginPage'
import MobileShell from '@/components/MobileShell'
import ProfileCard from '@/components/ProfileCard'

// UI.md §৬: নিচে ট্যাব বার — আজকের কাজ · কালেকশন · কাস্টমার সার্চ · প্রোফাইল
const tabs = [
  { path: '/staff/home', icon: <ScheduleOutlined />, label: 'staff.tasks' },
  { path: '/staff/collection', icon: <DollarOutlined />, label: 'staff.collection' },
  { path: '/staff/search', icon: <SearchOutlined />, label: 'staff.search' },
  { path: '/staff/profile', icon: <UserOutlined />, label: 'common.profile' },
]

function Shell() {
  const { user } = useAuth()
  return <MobileShell tabs={tabs} color="#00838F" subtitle={user?.role_labels?.join(', ')} />
}

function Tasks() {
  const { t } = useTranslation()
  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('staff.tasks')}
      </Typography.Title>
      <Card>
        <Empty description={t('staff.noTasks')} />
      </Card>
      <Alert type="info" showIcon title={t('staff.phaseNote')} style={{ marginTop: 16 }} />
    </>
  )
}

function Profile() {
  const { user } = useAuth()
  return (
    <ProfileCard
      items={[
        ['profile.name', user.name],
        ['login.mobile', user.mobile],
        ['profile.role', user.role_labels?.join(', ')],
        ['profile.branch', user.branch?.name],
      ]}
    />
  )
}

// /staff — স্টাফ লগিন, /staff/* — স্টাফ অ্যাপ (পূর্ণ অ্যাপ ফেজ ৮ এ)
export default function StaffApp() {
  return (
    <PanelProvider panel="staff">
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
          <Route path="collection" element={<ComingSoon title="staff.collection" phase={8} home="/staff/home" />} />
          <Route path="search" element={<ComingSoon title="staff.search" phase={2} home="/staff/home" />} />
          <Route path="profile" element={<Profile />} />
          <Route path="*" element={<Navigate to="/staff/home" replace />} />
        </Route>
      </Routes>
    </PanelProvider>
  )
}
