// কার্ডের ভেতরে "নাম : মান" এক সারি
import { Text, View } from 'react-native';
import { fontSize, spacing, useTheme } from '../theme';

export default function Row({ label, value, tone }) {
  const { colors } = useTheme();

  return (
    <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md, paddingVertical: 2 }}>
      <Text style={{ color: colors.muted, fontSize: fontSize.sm, flex: 1 }}>{label}</Text>
      <Text style={{ color: tone ?? colors.text, fontSize: fontSize.sm, fontWeight: '600', flex: 1, textAlign: 'right' }}>
        {value ?? '—'}
      </Text>
    </View>
  );
}
