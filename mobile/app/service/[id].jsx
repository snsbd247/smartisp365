// সংযোগের বিস্তারিত: কানেকশন তথ্য, ONU এর লেজার/সিগন্যাল ও লগিন হিস্ট্রি
import { Stack, useLocalSearchParams } from 'expo-router';
import { Text, View } from 'react-native';
import Badge from '../../src/components/Badge';
import Card from '../../src/components/Card';
import Empty from '../../src/components/Empty';
import ErrorView from '../../src/components/ErrorView';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { bytes, date, dateTime, digits, kbpsToMbps } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { fontSize, radius, spacing, useTheme } from '../../src/theme';

const LEVEL_TONE = { good: 'success', weak: 'warning', bad: 'danger' };

/** সেকেন্ড → "২ দিন ৫ ঘণ্টা" ধরনের লেখা */
function uptime(seconds, t) {
  if (!seconds && seconds !== 0) return null;
  const day = Math.floor(seconds / 86400);
  const hour = Math.floor((seconds % 86400) / 3600);
  const minute = Math.floor((seconds % 3600) / 60);
  const parts = [];
  if (day) parts.push(t('service.days', { n: digits(day) }));
  if (hour) parts.push(t('service.hours', { n: digits(hour) }));
  if (!day) parts.push(t('service.minutes', { n: digits(minute) }));
  return parts.join(' ');
}

/** ৭ দিনের RX সিগন্যাল: যত উপরে তত ভালো (dBm ঋণাত্মক, তাই উল্টো করে আঁকা) */
function Signals({ signals }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const values = signals.map((one) => Number(one.rx_power)).filter((one) => Number.isFinite(one));

  if (!values.length) return <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t('service.noSignals')}</Text>;

  const low = Math.min(...values) - 1;
  const high = Math.max(...values) + 1;

  return (
    <View style={{ gap: spacing.xs }}>
      <View style={{ flexDirection: 'row', alignItems: 'flex-end', height: 90, gap: 1, backgroundColor: colors.background, borderRadius: radius.md, padding: spacing.xs }}>
        {signals.map((one, index) => (
          <View
            key={index}
            accessibilityLabel={`${dateTime(one.at)} · ${digits(one.rx_power)} dBm`}
            style={{
              flex: 1,
              height: Math.max(2, ((Number(one.rx_power) - low) / (high - low)) * 90),
              backgroundColor: one.status === 'online' ? colors.success : colors.danger,
              borderRadius: 2,
            }}
          />
        ))}
      </View>
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
        {t('service.signalRange', { low: digits(high.toFixed(1)), high: digits(low.toFixed(1)) })}
      </Text>
    </View>
  );
}

export default function ServiceDetail() {
  const { id } = useLocalSearchParams();
  const { t } = useI18n();
  const { colors } = useTheme();
  const connection = useApi(`customer/services/${id}/connection`);
  const device = useApi(`customer/services/${id}/device`);
  const sessions = useApi(`customer/services/${id}/sessions`);

  if (connection.loading) return <Loading />;
  if (connection.error) return <ErrorView error={connection.error} onRetry={connection.reload} />;

  const line = connection.data ?? {};
  const onu = device.data?.onu;
  const rows = sessions.data ?? [];
  const reload = () => {
    connection.reload();
    device.reload();
    sessions.reload();
  };

  return (
    <>
      <Stack.Screen options={{ title: t('service.title') }} />
      <Screen onRefresh={reload} refreshing={connection.refreshing}>
        <Card title={line.package?.name ?? t('home.noPackage')}>
          <View style={{ flexDirection: 'row', gap: spacing.sm }}>
            <Badge label={t(`status.${line.status}`)} tone={line.status === 'active' ? 'success' : 'danger'} />
            {line.is_online !== null ? (
              <Badge label={t(line.is_online ? 'home.online' : 'home.offline')} tone={line.is_online ? 'success' : 'neutral'} />
            ) : null}
          </View>
          {line.suspend_reason ? <Row label={t('service.suspendReason')} value={line.suspend_reason} /> : null}
          <Row label={t('service.type')} value={t(`service.types.${line.connection_type}`)} />
          <Row label={t('home.username')} value={line.username ? digits(line.username) : '—'} />
          <Row label={t('service.ip')} value={line.ip ? digits(line.ip) : '—'} />
          <Row label={t('service.mac')} value={line.mac ?? '—'} />
          <Row label={t('service.router')} value={line.router ?? '—'} />
          <Row label={t('service.area')} value={line.area ?? '—'} />
          <Row
            label={t('home.packageSpeed')}
            value={line.package ? `${kbpsToMbps(line.package.download_kbps)} / ${kbpsToMbps(line.package.upload_kbps)} Mbps` : '—'}
          />
          <Row label={t('service.uptime')} value={uptime(line.uptime_seconds, t) ?? '—'} />
          <Row label={t('service.lastOnline')} value={line.last_online_at ? dateTime(line.last_online_at) : '—'} />
          <Row label={t('home.expiry')} value={line.expiry_at ? date(line.expiry_at) : '—'} />
          {line.unavailable ? (
            <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t(`usage.why.${line.unavailable}`)}</Text>
          ) : null}
        </Card>

        <Card title={t('service.device')}>
          {device.loading ? <Loading /> : null}
          {!device.loading && !onu ? <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>{t('service.noOnu')}</Text> : null}
          {onu ? (
            <>
              <View style={{ flexDirection: 'row', gap: spacing.sm }}>
                <Badge label={t(`onu.status.${onu.status}`)} tone={onu.status === 'online' ? 'success' : 'danger'} />
                {onu.level ? <Badge label={t(`onu.level.${onu.level}`)} tone={LEVEL_TONE[onu.level]} /> : null}
              </View>
              <Row label={t('service.rx')} value={onu.rx_power === null ? '—' : `${digits(onu.rx_power)} dBm`} />
              <Row label={t('service.oltRx')} value={onu.olt_rx_power === null ? '—' : `${digits(onu.olt_rx_power)} dBm`} />
              <Row label={t('service.tx')} value={onu.tx_power === null ? '—' : `${digits(onu.tx_power)} dBm`} />
              <Row label={t('service.onuSerial')} value={onu.serial ?? onu.mac ?? '—'} />
              <Row label={t('service.onuModel')} value={onu.model ?? '—'} />
              <Row label={t('service.olt')} value={onu.olt ?? '—'} />
              <Row label={t('service.ponPort')} value={onu.port ? digits(onu.port) : '—'} />
              <Row label={t('service.signalAt')} value={onu.signal_at ? dateTime(onu.signal_at) : '—'} />
              <Signals signals={device.data?.signals ?? []} />
            </>
          ) : null}
        </Card>

        <Card title={t('service.history')}>
          {sessions.loading ? <Loading /> : null}
          {!sessions.loading && !rows.length ? <Empty message={t('service.noHistory')} /> : null}
          {rows.map((one) => (
            <View key={one.id} style={{ borderTopColor: colors.border, borderTopWidth: 1, paddingTop: spacing.sm }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text style={{ color: colors.text, fontSize: fontSize.sm, fontWeight: '600' }}>{dateTime(one.started_at)}</Text>
                {one.online ? <Badge label={t('home.online')} tone="success" /> : null}
              </View>
              <Row label={t('service.endedAt')} value={one.ended_at ? dateTime(one.ended_at) : t('service.running')} />
              <Row label={t('service.duration')} value={uptime(one.seconds, t) ?? '—'} />
              <Row label={t('service.sessionData')} value={`${bytes(one.bytes_down)} ↓ · ${bytes(one.bytes_up)} ↑`} />
              {one.ip ? <Row label={t('service.ip')} value={digits(one.ip)} /> : null}
            </View>
          ))}
        </Card>
      </Screen>
    </>
  );
}
