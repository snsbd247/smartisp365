// অনুবাদ: t('a.b', { name }) — ডিফল্ট বাংলা, পছন্দ ফোনে থাকে
import AsyncStorage from '@react-native-async-storage/async-storage';
import { useSyncExternalStore } from 'react';
import bn from './bn';
import en from './en';

const KEY = 'language';
const dictionaries = { bn, en };
const listeners = new Set();
let language = 'bn';
let chosen = false; // সংরক্ষিত পছন্দ পড়ার আগেই কেউ বদলালে সেটাই থাকবে

function apply(next) {
  language = next;
  listeners.forEach((listener) => listener());
}

AsyncStorage.getItem(KEY)
  .then((saved) => {
    if (!chosen && dictionaries[saved]) apply(saved);
  })
  .catch(() => {});

export const getLanguage = () => language;

export function setLanguage(next) {
  if (!dictionaries[next]) return;
  chosen = true;
  apply(next);
  AsyncStorage.setItem(KEY, next).catch(() => {});
}

const lookup = (dictionary, key) => key.split('.').reduce((node, part) => node?.[part], dictionary);

export function t(key, params) {
  const text = lookup(dictionaries[language], key) ?? lookup(bn, key) ?? key;
  return params ? text.replace(/\{(\w+)\}/g, (match, name) => params[name] ?? match) : text;
}

const subscribe = (listener) => {
  listeners.add(listener);
  return () => listeners.delete(listener);
};

/** কম্পোনেন্টে এটা ডাকলে ভাষা বদলালে আবার আঁকা হয় */
export function useI18n() {
  const lang = useSyncExternalStore(subscribe, getLanguage);
  // lang বদলালে নতুন ফাংশন, যাতে memo করা অংশও বদলায়
  return { t: (key, params) => t(key, params), lang, setLanguage };
}
