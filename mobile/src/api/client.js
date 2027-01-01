// ব্যাকএন্ডের সাথে সব যোগাযোগ: get / post / del
import { getLanguage, t } from '../i18n';
import { API_URL } from './config';
import { clearToken, getToken } from './token';

const TIMEOUT_MS = 20000;
let unauthorizedHandler = null;

/** 401 এলে কী করা হবে (AuthContext বসায়) */
export function onUnauthorized(handler) {
  unauthorizedHandler = handler;
}

function fail(message, status, errors) {
  const error = new Error(message);
  error.status = status; // 0 = সার্ভারে পৌঁছানো যায়নি
  error.errors = errors ?? {}; // ঘরভিত্তিক ভুল: { field: [বার্তা] }
  return error;
}

async function request(method, path, body) {
  const token = await getToken();
  const headers = { Accept: 'application/json', 'X-Lang': getLanguage() };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  let response;
  let json = null;
  try {
    response = await fetch(`${API_URL}/${path.replace(/^\//, '')}`, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'omit', // অ্যাপ শুধু টোকেন দিয়ে চলে, কুকি দিয়ে নয়
      signal: controller.signal,
    });
    json = await response.json().catch(() => null);
  } catch {
    throw fail(t('error.network'), 0);
  } finally {
    clearTimeout(timer);
  }

  // পুরনো রিকোয়েস্টের 401 যেন নতুন লগিন মুছে না দেয়
  if (response.status === 401 && token === (await getToken())) {
    await clearToken();
    unauthorizedHandler?.();
  }
  if (!response.ok || !json?.success) {
    throw fail(json?.message || t('error.server'), response.status, json?.errors);
  }
  return json.data;
}

export const get = (path) => request('GET', path);
export const post = (path, body = {}) => request('POST', path, body);
export const del = (path, body) => request('DELETE', path, body);
