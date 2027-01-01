// ডিজাইন টোকেন (UI.md §২ এর রং), লাইট ও ডার্ক
import { useColorScheme } from 'react-native';

export const lightColors = {
  primary: '#1565C0',
  onPrimary: '#FFFFFF',
  success: '#2E7D32',
  warning: '#F9A825',
  danger: '#C62828',
  info: '#00838F',
  neutral: '#607D8B',
  background: '#F3F6FB',
  card: '#FFFFFF',
  text: '#17212D',
  muted: '#5D6B7C',
  border: '#E1E8F2',
};

export const darkColors = {
  primary: '#2B82EA',
  onPrimary: '#FFFFFF',
  success: '#3DBB78',
  warning: '#F2A33A',
  danger: '#F0616C',
  info: '#4A9BFF',
  neutral: '#90A4AE',
  background: '#0F1620',
  card: '#17202B',
  text: '#E8EDF3',
  muted: '#9FADBD',
  border: '#2A3644',
};

export const spacing = { xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 };
export const radius = { sm: 6, md: 8, lg: 12, pill: 999 };
export const fontSize = { xs: 12, sm: 14, md: 16, lg: 18, xl: 22, xxl: 28 };

export function useTheme() {
  const isDark = useColorScheme() === 'dark';
  return { isDark, colors: isDark ? darkColors : lightColors, spacing, radius, fontSize };
}
