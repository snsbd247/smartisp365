// ভুলের বার্তা + আবার চেষ্টা
import { Text, View } from 'react-native';
import { useI18n } from '../i18n';
import { fontSize, spacing, useTheme } from '../theme';
import Button from './Button';

export default function ErrorView({ error, onRetry }) {
  const { colors } = useTheme();
  const { t } = useI18n();

  return (
    <View style={{ alignItems: 'center', padding: spacing.xl, gap: spacing.md }}>
      <Text style={{ color: colors.danger, fontSize: fontSize.sm, textAlign: 'center' }}>
        {error?.message ?? error ?? t('error.server')}
      </Text>
      {onRetry ? <Button title={t('common.retry')} onPress={onRetry} variant="outline" /> : null}
    </View>
  );
}
