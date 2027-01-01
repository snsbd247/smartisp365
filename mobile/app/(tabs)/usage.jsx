// ডাটা ব্যবহার: ৩০ দিনের দৈনিক হিসাব ও এখনকার লাইভ স্পিড
import { useEffect, useRef, useState } from 'react';
import { Text, View } from 'react-native';
import { get } from '../../src/api/client';
import Card from '../../src/components/Card';
import Empty from '../../src/components/Empty';
import ErrorView from '../../src/components/ErrorView';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { bytes, date, digits, mbps } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { fontSize, radius, useTheme } from '../../src/theme';

/** প্রতি ৫ সেকেন্ডে এখনকার স্পিড আনে; ব্যর্থ হলে আগেরটাই দেখায় */
function useLive(serviceId) {
  const [live, setLive] = useState(null);
  const timer = useRef(null);

  useEffect(() => {
    let alive = true;
    const tick = async () => {
      try {
        const next = await get(`customer/services/${serviceId}/live`);
        if (alive) setLive(next);
      } catch {
        // নেটওয়ার্ক কেটে গেলে আগের মানটাই থাক
      }
    };
    tick();
    timer.current = setInterval(tick, 5000);
    return () => {
      alive = false;
      clearInterval(timer.current);
    };
  }, [serviceId]);

  return live;
}

function Bars({ usage }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const top = Math.max(1, ...usage.map((day) => day.down + day.up));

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
      {!usage.length ? <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>{t('common.empty')}</Text> : null}
    </View>
  );
}

function ServiceUsage({ service }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const live = useLive(service.id);
  const usage = service.usage ?? [];
  const total = usage.reduce((sum, day) => sum + day.down + day.up, 0);
  const today = usage[usage.length - 1];

  return (
    <Card title={service.package?.name ?? t('home.noPackage')}>
      <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>
        {live && (live.down !== null || live.up !== null)
          ? t('home.downUp', { down: mbps(live.down), up: mbps(live.up) })
          : t('home.liveUnknown')}
      </Text>
      <Row label={t('usage.today')} value={today ? bytes(today.down + today.up) : bytes(0)} />
      <Row label={t('usage.month')} value={bytes(total)} />
      <Row label={t('usage.download')} value={bytes(usage.reduce((sum, day) => sum + day.down, 0))} />
      <Row label={t('usage.upload')} value={bytes(usage.reduce((sum, day) => sum + day.up, 0))} />
      <Bars usage={usage} />
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t('usage.chartNote', { days: digits(usage.length) })}</Text>
      {usage
        .slice()
        .reverse()
        .slice(0, 7)
        .map((day) => (
          <Row key={day.date} label={date(day.date)} value={bytes(day.down + day.up)} />
        ))}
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
