// ব্যবহার: লাইভ গ্রাফে এখনকার গতি, ৩০ দিনের হিসাব ও সংযোগের বিস্তারিত লিংক
import { Link } from 'expo-router';
import { Text, View } from 'react-native';
import Card from '../../src/components/Card';
import Empty from '../../src/components/Empty';
import ErrorView from '../../src/components/ErrorView';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import SpeedGraph from '../../src/components/SpeedGraph';
import { bytes, date, digits, kbpsToMbps, mbps } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import useLive from '../../src/hooks/useLive';
import { useI18n } from '../../src/i18n';
import { fontSize, radius, spacing, useTheme } from '../../src/theme';

/** বড় করে এখনকার ডাউনলোড/আপলোড, সাথে প্যাকেজের সীমা */
function Now({ label, value, limit, color }) {
  const { t } = useI18n();
  const { colors } = useTheme();

  return (
    <View style={{ flex: 1, gap: 2 }}>
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{label}</Text>
      <Text style={{ color, fontSize: fontSize.xxl, fontWeight: '700' }}>{value === null ? '—' : mbps(value)}</Text>
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
        {limit ? t('usage.ofLimit', { mbps: kbpsToMbps(limit) }) : 'Mbps'}
      </Text>
    </View>
  );
}

function Bars({ usage }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const top = Math.max(1, ...usage.map((day) => day.down + day.up));

  if (!usage.length) return <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>{t('common.empty')}</Text>;

  return (
    <View style={{ flexDirection: 'row', alignItems: 'flex-end', height: 120, gap: 2 }}>
      {usage.map((day) => (
        <View
          key={day.date}
          accessibilityLabel={`${date(day.date)} · ${bytes(day.down + day.up)}`}
          style={{
            flex: 1,
            height: Math.max(2, ((day.down + day.up) / top) * 120),
            backgroundColor: colors.primary,
            borderRadius: radius.sm,
          }}
        />
      ))}
    </View>
  );
}

function ServiceUsage({ service }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const { live, history } = useLive(service.id);
  const usage = service.usage ?? [];
  const down = usage.reduce((sum, day) => sum + day.down, 0);
  const up = usage.reduce((sum, day) => sum + day.up, 0);
  const today = usage[usage.length - 1];
  const onu = live?.onu;

  return (
    <Card title={service.package?.name ?? t('home.noPackage')}>
      <View style={{ flexDirection: 'row', gap: spacing.md }}>
        <Now label={t('usage.liveDown')} value={live ? live.down : null} limit={service.package?.download_kbps} color={colors.success} />
        <Now label={t('usage.liveUp')} value={live ? live.up : null} limit={service.package?.upload_kbps} color={colors.info} />
      </View>

      <SpeedGraph history={history} limitBps={Number(service.package?.download_kbps ?? 0) * 1000} />

      {live?.unavailable ? (
        <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t(`usage.why.${live.unavailable}`)}</Text>
      ) : null}

      {onu ? (
        <Row
          label={t('usage.onuSignal')}
          value={onu.rx_power === null ? '—' : `${digits(onu.rx_power)} dBm · ${t(`onu.level.${onu.level ?? 'unknown'}`)}`}
          tone={onu.level === 'bad' ? colors.danger : onu.level === 'weak' ? colors.warning : colors.success}
        />
      ) : null}

      <Row label={t('usage.today')} value={today ? bytes(today.down + today.up) : bytes(0)} />
      <Row label={t('usage.month')} value={bytes(down + up)} />
      <Row label={t('usage.download')} value={bytes(down)} />
      <Row label={t('usage.upload')} value={bytes(up)} />
      <Bars usage={usage} />
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t('usage.chartNote', { days: digits(usage.length) })}</Text>
      {!usage.length ? <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t('usage.why.no_usage')}</Text> : null}

      <Link href={`/service/${service.id}`} style={{ color: colors.primary, fontSize: fontSize.sm, fontWeight: '600', paddingTop: spacing.xs }}>
        {t('usage.details')}
      </Link>
    </Card>
  );
}

export default function Usage() {
  const { t } = useI18n();
  const home = useApi('customer/home');

  if (home.loading) return <Loading />;
  if (home.error) return <ErrorView error={home.error} onRetry={home.reload} />;

  const services = home.data?.services ?? [];

  return (
    <Screen onRefresh={home.reload} refreshing={home.refreshing}>
      {!services.length ? <Empty message={t('usage.noService')} /> : null}
      {services.map((service) => (
        <ServiceUsage key={service.id} service={service} />
      ))}
    </Screen>
  );
}
