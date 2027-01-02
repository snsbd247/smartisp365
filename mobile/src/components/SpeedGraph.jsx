// লাইভ গ্রাফ: শেষ কয়েক সেকেন্ডের ডাউনলোড ও আপলোড গতি (বাড়তি লাইব্রেরি ছাড়াই, View দিয়ে)
import { Text, View } from 'react-native';
import { digits, mbps } from '../format';
import { useI18n } from '../i18n';
import { fontSize, radius, spacing, useTheme } from '../theme';

const HEIGHT = 110;
const SLOTS = 20; // ডান দিক থেকে ভরে, তাই শুরুতে গ্রাফ খালি খালি লাগে না

/** history = [{ at, down, up }] (bps); limitBps = প্যাকেজের ডাউনলোড সীমা, স্কেল ঠিক রাখতে */
export default function SpeedGraph({ history = [], limitBps = 0 }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const peak = Math.max(1, limitBps, ...history.map((one) => Math.max(one.down, one.up)));
  const slots = [...Array(Math.max(0, SLOTS - history.length)).fill(null), ...history.slice(-SLOTS)];
  const bar = (value, color) => (
    <View
      style={{
        flex: 1,
        height: Math.max(2, (Number(value ?? 0) / peak) * HEIGHT),
        backgroundColor: color,
        borderTopLeftRadius: radius.sm,
        borderTopRightRadius: radius.sm,
      }}
    />
  );

  return (
    <View style={{ gap: spacing.xs }}>
      <View
        accessibilityLabel={t('usage.graphLabel')}
        style={{
          flexDirection: 'row',
          alignItems: 'flex-end',
          height: HEIGHT,
          gap: 2,
          backgroundColor: colors.background,
          borderRadius: radius.md,
          padding: spacing.xs,
        }}
      >
        {slots.map((one, index) => (
          <View key={index} style={{ flex: 1, flexDirection: 'row', alignItems: 'flex-end', gap: 1, height: HEIGHT }}>
            {one ? bar(one.down, colors.success) : null}
            {one ? bar(one.up, colors.info) : null}
          </View>
        ))}
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
        <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
          {t('usage.graphScale', { mbps: mbps(peak) })}
        </Text>
        <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
          {t('usage.graphWindow', { seconds: digits(SLOTS * 3) })}
        </Text>
      </View>
    </View>
  );
}
