import { useState } from 'react'
import { useAuth } from '@/auth/AuthContext'

const read = (store, key, initial) => {
  try {
    return JSON.parse(store.getItem(key)) ?? initial
  } catch {
    return initial
  }
}

/** useState এর মতো, তবে এই ব্রাউজারে মনে থাকে; ইউজার আলাদা হলে আলাদা। name না দিলে মনে রাখে না। */
export function useStored(name, initial, store = window.localStorage) {
  const { panel, user } = useAuth()
  const key = name && `${panel}:${user?.id}:${name}`
  const [value, setValue] = useState(() => (key ? read(store, key, initial) : initial))
  const set = (next) =>
    setValue((old) => {
      const result = typeof next === 'function' ? next(old) : next
      try {
        if (key) store.setItem(key, JSON.stringify(result))
      } catch {
        // জায়গা না থাকলে শুধু এই পেজে থাকে
      }
      return result
    })
  return [value, set]
}
