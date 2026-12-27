import { theme } from 'antd'

// UI.md এর ডিজাইন টোকেন — রঙ বদলাতে হলে এখানে এবং UI.md দুই জায়গায় আপডেট করুন
export const colors = {
  primary: '#1565C0',
  success: '#2E7D32',
  warning: '#F9A825',
  danger: '#C62828',
  info: '#00838F',
  neutral: '#607D8B',
}

export const antdTheme = {
  token: {
    colorPrimary: colors.primary,
    colorSuccess: colors.success,
    // গাঢ় রঙ থেকে antd যে হালকা শেড বানায় তা ঘোলাটে, তাই ট্যাগ ও Alert এর জন্য আলাদা দেওয়া
    colorSuccessBg: '#E8F5E9',
    colorSuccessBorder: '#A5D6A7',
    colorInfoBg: '#E0F2F4',
    colorInfoBorder: '#80CBC4',
    colorWarning: colors.warning,
    colorError: colors.danger,
    colorInfo: colors.info,
    fontFamily: 'var(--font)' /* index.css: বাংলায় সংখ্যার ফন্ট সহ */,
    borderRadius: 6,
  },
}

// ডার্ক মোড (Studio ও রিসেলার): একই ব্র্যান্ড রঙ, কিন্তু হালকা পটভূমির টোকেনগুলো বাদ — সেগুলো antd নিজে ডার্কের জন্য বানায়
export const darkTheme = {
  inherit: false,
  algorithm: theme.darkAlgorithm,
  token: {
    colorPrimary: colors.primary,
    colorSuccess: colors.success,
    colorWarning: colors.warning,
    colorError: colors.danger,
    colorInfo: colors.info,
    fontFamily: antdTheme.token.fontFamily,
    borderRadius: antdTheme.token.borderRadius,
  },
}

// Studio ও রিসেলার প্যানেলের নকশা (docs/Smart_ISP_365_*.html); লাইট ও ডার্ক দুটোর উপরেই বসে (ThemeModeProvider)
export const panelTheme = {
  light: { token: { colorPrimary: '#0868DF', colorInfo: '#0868DF', colorBgLayout: '#F3F6FB', colorInfoBg: '#EAF3FF', colorInfoBorder: '#B9D6FB', colorBorderSecondary: '#E1E8F2', borderRadius: 8, borderRadiusLG: 12 }, components: { Table: { headerBg: '#EDF4FF', headerColor: '#344356', borderColor: '#EDF1F5', rowHoverBg: '#F8FBFF', rowSelectedBg: '#EFF6FF', rowSelectedHoverBg: '#E6F0FF' } } },
  dark: {
    token: { colorPrimary: '#2B82EA', colorLink: '#6CB0FF', colorInfo: '#4A9BFF', colorSuccess: '#3DBB78', colorWarning: '#F2A33A', colorError: '#F0616C', colorBgBase: '#17202B', colorBgLayout: '#0F1620', colorBgContainer: '#17202B', colorBgElevated: '#1D2834', colorBorder: '#35424F', colorBorderSecondary: '#2A3644', borderRadius: 8, borderRadiusLG: 12 },
    components: { Table: { headerBg: '#1D2B3D', borderColor: '#24303D', rowHoverBg: '#1D2834' } },
  },
}

// প্রিন্টের কাগজ সবসময় লাইট
export const lightTheme = { ...antdTheme, inherit: false, algorithm: theme.defaultAlgorithm }
