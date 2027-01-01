// নোটিফিকেশন: ফোনের push টোকেন নিয়ে সার্ভারে জমা দেওয়া ও মোছা
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';
import { del, post } from './api/client';

// অ্যাপ খোলা থাকলেও নোটিফিকেশন দেখাবে
Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

const projectId = Constants.expoConfig?.extra?.eas?.projectId ?? Constants.easConfig?.projectId;

/** অনুমতি চায়, টোকেন আনে — না পেলে null (টোকেন কখনো লগ করা হয় না) */
export async function getPushToken() {
  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync('default', {
      name: 'Smart ISP 365',
      importance: Notifications.AndroidImportance.DEFAULT,
    });
  }

  const current = await Notifications.getPermissionsAsync();
  const allowed = current.granted || (await Notifications.requestPermissionsAsync()).granted;
  if (!allowed) return null;

  try {
    const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    return data;
  } catch {
    // Expo প্রজেক্ট আইডি না থাকলে বা নেটওয়ার্ক না পেলে push ছাড়াই অ্যাপ চলবে
    return null;
  }
}

/** লগিনের পর: টোকেন সার্ভারে জমা */
export async function registerPush() {
  const token = await getPushToken();
  if (!token) return false;
  try {
    await post('customer/devices', {
      token,
      platform: Platform.OS,
      app_version: Constants.expoConfig?.version ?? null,
    });
    return true;
  } catch {
    return false;
  }
}

/** লগআউটের আগে: এই ফোনে আর নোটিফিকেশন নয় */
export async function unregisterPush() {
  try {
    const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    await del('customer/devices', { token: data });
  } catch {
    // টোকেন না পেলে বা সার্ভার না পেলে চুপচাপ; পাসওয়ার্ড বদলালে সার্ভার নিজেই মুছে দেয়
  }
}
