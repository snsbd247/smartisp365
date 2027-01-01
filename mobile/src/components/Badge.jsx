// ছোট রঙিন লেবেল (চালু / বন্ধ / বকেয়া)
import { Text, View } from 'react-native';
import { fontSize, radius, spacing, useTheme } from '../theme';

export default function Badge({ label, tone = 'neutral' }) {
  const { colors } = useTheme();
  const color = colors[tone] ?? colors.neutral;

  return (
    <View
      style={{
        alignSelf: 'flex-start',
        backgroundColor: color + '22',
        borderColor: color,
        borderWidth: 1,
        borderRadius: radius.pill,
        paddingHorizontal: spacing.md,
        paddingVertical: 2,
      }}
    >
      <Text style={{ color, fontSize: fontSize.xs, fontWeight: '600' }}>{label}</Text>
    </View>
  );
}
