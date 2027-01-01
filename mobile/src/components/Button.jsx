// বোতাম: variant = primary | outline | link | danger
import { ActivityIndicator, Pressable, Text } from 'react-native';
import { fontSize, radius, spacing, useTheme } from '../theme';

export default function Button({ title, onPress, variant = 'primary', loading = false, disabled = false, style }) {
  const { colors } = useTheme();
  const solid = variant === 'primary' || variant === 'danger';
  const tone = variant === 'danger' ? colors.danger : colors.primary;
  const inactive = disabled || loading;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: inactive, busy: loading }}
      onPress={onPress}
      disabled={inactive}
      style={({ pressed }) => [
        {
          minHeight: 48,
          alignItems: 'center',
          justifyContent: 'center',
          paddingHorizontal: spacing.lg,
          borderRadius: radius.md,
          borderWidth: variant === 'outline' ? 1 : 0,
          borderColor: tone,
          backgroundColor: solid ? tone : 'transparent',
          opacity: inactive ? 0.6 : pressed ? 0.8 : 1,
        },
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator color={solid ? colors.onPrimary : tone} />
      ) : (
        <Text style={{ color: solid ? colors.onPrimary : tone, fontSize: fontSize.md, fontWeight: '600' }}>{title}</Text>
      )}
    </Pressable>
  );
}
