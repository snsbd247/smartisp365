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
    fontFamily: "'Hind Siliguri', 'Inter', system-ui, sans-serif",
    borderRadius: 6,
  },
}
