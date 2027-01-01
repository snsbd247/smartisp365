// নিচের ৫টা ট্যাব
import Ionicons from '@expo/vector-icons/Ionicons';
import { Tabs } from 'expo-router/js-tabs';
import { useEffect } from 'react';
import { useI18n } from '../../src/i18n';
import { registerPush } from '../../src/push';
import { useTheme } from '../../src/theme';

const TABS = [
  { name: 'index', label: 'nav.home', icon: 'home-outline' },
  { name: 'bills', label: 'nav.bills', icon: 'receipt-outline' },
  { name: 'usage', label: 'nav.usage', icon: 'speedometer-outline' },
  { name: 'support', label: 'nav.support', icon: 'chatbubbles-outline' },
  { name: 'profile', label: 'nav.profile', icon: 'person-outline' },
];

export default function TabsLayout() {
  const { t } = useI18n();
  const { colors } = useTheme();

  // লগিনের পর একবার: push টোকেন সার্ভারে জমা (অনুমতি না দিলে অ্যাপ স্বাভাবিকভাবেই চলে)
  useEffect(() => {
    registerPush();
  }, []);

  return (
    <Tabs screenOptions={{ tabBarActiveTintColor: colors.primary, tabBarInactiveTintColor: colors.muted }}>
      {TABS.map((tab) => (
        <Tabs.Screen
          key={tab.name}
          name={tab.name}
          options={{
            title: t(tab.label),
            tabBarIcon: ({ color, size }) => <Ionicons name={tab.icon} color={color} size={size} />,
          }}
        />
      ))}
    </Tabs>
  );
}
