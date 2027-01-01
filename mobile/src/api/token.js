// লগিন টোকেন রাখা: SecureStore, না চললে AsyncStorage
import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';

const KEY = 'auth_token';
let cached; // undefined = এখনও পড়া হয়নি

export async function getToken() {
  if (cached !== undefined) return cached;
  let value = null;
  try {
    value = await SecureStore.getItemAsync(KEY);
  } catch {
    // SecureStore না থাকলে নিচের fallback
  }
  cached = value ?? (await AsyncStorage.getItem(KEY));
  return cached;
}

export async function setToken(token) {
  cached = token;
  try {
    await SecureStore.setItemAsync(KEY, token);
    await AsyncStorage.removeItem(KEY);
  } catch {
    await AsyncStorage.setItem(KEY, token);
  }
}

export async function clearToken() {
  cached = null;
  try {
    await SecureStore.deleteItemAsync(KEY);
  } catch {
    // SecureStore না থাকলে কিছু করার নেই
  }
  await AsyncStorage.removeItem(KEY);
}
