// সাদা (ডার্কে গাঢ়) কার্ড
import { Text, View } from 'react-native';
import { fontSize, radius, spacing, useTheme } from '../theme';

export default function Card({ title, children, style }) {
  const { colors } = useTheme();

  return (
    <View
      style={[
        {
          backgroundColor: colors.card,
          borderColor: colors.border,
          borderWidth: 1,
          borderRadius: radius.lg,
          padding: spacing.lg,
          gap: spacing.sm,
        },
        style,
      ]}
    >
      {title ? <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>{title}</Text> : null}
      {children}
    </View>
  );
}
