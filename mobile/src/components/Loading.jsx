// লোড হওয়ার ঘূর্ণি
import { ActivityIndicator, View } from 'react-native';
import { spacing, useTheme } from '../theme';

export default function Loading() {
  const { colors } = useTheme();

  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: spacing.xl }}>
      <ActivityIndicator size="large" color={colors.primary} />
    </View>
  );
}
