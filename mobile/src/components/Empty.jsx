// খালি তালিকার বার্তা
import { Text, View } from 'react-native';
import { useI18n } from '../i18n';
import { fontSize, spacing, useTheme } from '../theme';

export default function Empty({ message }) {
  const { colors } = useTheme();
  const { t } = useI18n();

  return (
    <View style={{ alignItems: 'center', padding: spacing.xl }}>
      <Text style={{ color: colors.muted, fontSize: fontSize.sm, textAlign: 'center' }}>{message ?? t('common.empty')}</Text>
    </View>
  );
}
