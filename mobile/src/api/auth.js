// কাস্টমার লগিন, OTP ও লগআউট
import { get, post } from './client';
import { clearToken, setToken } from './token';

// সার্ভার কাস্টমারের তথ্যের সাথেই token পাঠায়
async function keepToken(data) {
  const { token, ...customer } = data;
  if (!token) throw new Error('token missing');
  await setToken(token);
  return customer;
}

/** পাসওয়ার্ড দিয়ে লগিন — এখানে কাস্টমার আইডি লাগে, মোবাইল নম্বর চলে না */
export async function login({ mobile_or_code, password, device_name }) {
  return keepToken(await post('customer/auth/login', { login: mobile_or_code, password, device_name }));
}

/** সার্ভারে OTP চালু আছে কি না: { otp: boolean } */
export const loginOptions = () => get('customer/auth/options');

export const sendOtp = ({ mobile_or_code }) => post('customer/auth/otp', { login: mobile_or_code });

export async function otpLogin({ mobile_or_code, code, device_name }) {
  return keepToken(await post('customer/auth/otp/login', { login: mobile_or_code, code, device_name }));
}

export const me = () => get('customer/auth/me');

export async function logout() {
  try {
    await post('customer/auth/logout');
  } catch {
    // নেট না থাকলেও ফোন থেকে লগআউট হবে
  } finally {
    await clearToken();
  }
}
