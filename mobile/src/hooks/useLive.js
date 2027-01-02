// এখনকার গতি বারবার আনে আর শেষ কয়েকটা মান জমিয়ে রাখে (লাইভ গ্রাফের জন্য)
import { useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { get } from '../api/client';

const EVERY = 3000; // প্রতি ৩ সেকেন্ডে একটা বিন্দু
const KEEP = 20; // শেষ ~৬০ সেকেন্ড

/** { live, history } — অ্যাপ পেছনে গেলে ডাকা বন্ধ, ফিরে এলে আবার চালু */
export default function useLive(serviceId) {
  const [live, setLive] = useState(null);
  const [history, setHistory] = useState([]);
  const alive = useRef(true);

  useEffect(() => {
    alive.current = true;
    setHistory([]);
    let timer = null;

    const tick = async () => {
      try {
        const next = await get(`customer/services/${serviceId}/live`);
        if (!alive.current) return;
        setLive(next);
        setHistory((old) => [...old, { at: next.at, down: next.down ?? 0, up: next.up ?? 0 }].slice(-KEEP));
      } catch {
        // নেটওয়ার্ক কেটে গেলে আগের মানটাই থাক
      }
    };

    const start = () => {
      if (timer) return;
      tick();
      timer = setInterval(tick, EVERY);
    };
    const stop = () => {
      clearInterval(timer);
      timer = null;
    };

    if (AppState.currentState === 'active') start();
    const watch = AppState.addEventListener('change', (state) => (state === 'active' ? start() : stop()));

    return () => {
      alive.current = false;
      stop();
      watch.remove();
    };
  }, [serviceId]);

  return { live, history };
}
