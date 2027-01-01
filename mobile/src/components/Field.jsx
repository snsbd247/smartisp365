// ইনপুট + লেবেল + ভুলের বার্তা
import { Text, TextInput, View } from 'react-native';
import { fontSize, radius, spacing, useTheme } from '../theme';

export default function Field({ label, error, hint, style, ...input }) {
  const { colors } = useTheme();

  return (
    <View style={{ gap: spacing.xs }}>
      {label ? <Text style={{ color: colors.text, fontSize: fontSize.sm }}>{label}</Text> : null}
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.muted}
        style={[
          {
            minHeight: 48,
            borderWidth: 1,
            borderColor: error ? colors.danger : colors.border,
            borderRadius: radius.md,
            backgroundColor: colors.card,
            color: colors.text,
            fontSize: fontSize.md,
            paddingHorizontal: spacing.md,
          },
          style,
        ]}
        {...input}
      />
      {error ? <Text style={{ color: colors.danger, fontSize: fontSize.xs }}>{error}</Text> : null}
      {!error && hint ? <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{hint}</Text> : null}
    </View>
  );
}
