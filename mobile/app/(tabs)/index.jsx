// হোম: নিজের তথ্য, প্যাকেজ, মেয়াদ, এখনকার গতি, বকেয়া ও নোটিশ
import { useEffect, useState } from 'react';
import { Linking, Text, View } from 'react-native';
import { get } from '../../src/api/client';
import Badge from '../../src/components/Badge';
import Button from '../../src/components/Button';
import Card from '../../src/components/Card';
import ErrorView from '../../src/components/ErrorView';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { date, daysLeft, digits, kbpsToMbps, mbps, money } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { fontSize, spacing, useTheme } from '../../src/theme';

const SERVICE_TONE = { active: 'success', suspended: 'danger', pending: 'warning', left: 'neutral' };

/** এখনকার গতি: খোলা থাকলে প্রতি ৫ সেকেন্ডে নিজে থেকে আবার দেখে */
function LiveSpeed({ serviceId }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const [live, setLive] = useState(null);

  useEffect(() => {
    let alive = true;
    const read = async () => {
      try {
        const data = await get(`customer/services/${serviceId}/live`);
        if (alive) setLive(data);
      } catch {
        if (alive) setLive((old) => old); // গতি না এলে আগেরটাই থাক, ভুলের বার্তা নয়
      }
    };
    read();
    const timer = setInterval(read, 5000);
    return () => {
      alive = false;
      clearInterval(timer);
    };
  }, [serviceId]);

  if (!live) return <Row label={t('home.liveSpeed')} value={t('common.loading')} />;
  if (live.down === null && live.up === null) {
    return <Row label={t('home.liveSpeed')} value={t('home.liveUnknown')} tone={colors.muted} />;
  }

  return (
    <Row
      label={t('home.liveSpeed')}
      value={t('home.downUp', { down: mbps(live.down), up: mbps(live.up) })}
      tone={colors.primary}
    />
  );
}

function Service({ service }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const left = daysLeft(service.temp_extend_until ?? service.expiry_at);
  const online = service.is_online;

  return (
    <Card title={service.package?.name ?? t('home.noPackage')}>
      <View style={{ flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' }}>
        <Badge label={t(`status.${service.status}`)} tone={SERVICE_TONE[service.status] ?? 'neutral'} />
        {online !== null ? (
          <Badge label={online ? t('home.online') : t('home.offline')} tone={online ? 'success' : 'danger'} />
        ) : null}
      </View>
      {service.package ? (
        <Row
          label={t('home.packageSpeed')}
          value={t('home.downUp', { down: kbpsToMbps(service.package.download_kbps), up: kbpsToMbps(service.package.upload_kbps) })}
        />
      ) : null}
      <LiveSpeed serviceId={service.id} />
      <Row label={t('home.username')} value={service.username} />
      <Row label={t('home.monthlyFee')} value={money(service.monthly_fee)} />
      <Row
        label={t('home.expiry')}
        value={service.expiry_at ? date(service.temp_extend_until ?? service.expiry_at) : '—'}
        tone={left !== null && left <= 3 ? colors.danger : undefined}
      />
      {left !== null ? (
        <Text style={{ color: left < 0 ? colors.danger : colors.muted, fontSize: fontSize.xs }}>
          {left < 0 ? t('home.expiredDays', { days: digits(-left) }) : t('home.daysLeft', { days: digits(left) })}
        </Text>
      ) : null}
      {service.suspend_reason ? (
        <Text style={{ color: colors.danger, fontSize: fontSize.xs }}>{service.suspend_reason}</Text>
      ) : null}
    </Card>
  );
}

export default function Home() {
  const { t } = useI18n();
  const { colors } = useTheme();
  const { data, error, loading, refreshing, reload } = useApi('customer/home');

  if (loading) return <Loading />;
  if (error) return <ErrorView error={error} onRetry={reload} />;

  const due = Number(data?.balance ?? 0);

  return (
    <Screen onRefresh={reload} refreshing={refreshing}>
      <Card>
        <Text style={{ color: colors.text, fontSize: fontSize.xl, fontWeight: '700' }}>{data.customer.name}</Text>
        <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>
          {t('home.code')}: {digits(data.customer.code)} · {digits(data.customer.mobile)}
        </Text>
      </Card>

      <Card title={t('home.dues')}>
        <Text style={{ color: due > 0 ? colors.danger : colors.success, fontSize: fontSize.xxl, fontWeight: '700' }}>
          {money(due)}
        </Text>
        <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
          {due > 0 ? t('home.duesNote', { count: digits(data.open_invoices) }) : t('home.noDues')}
        </Text>
      </Card>

      {(data.marquee ?? []).length || (data.outages ?? []).length ? (
        <Card title={t('home.notice')}>
          {(data.outages ?? []).map((outage, index) => (
            <Text key={`outage-${index}`} style={{ color: colors.warning, fontSize: fontSize.sm }}>
              ⚠️ {outage.title ?? outage.reason ?? t('home.outage')}
            </Text>
          ))}
          {(data.marquee ?? []).map((line, index) => (
            <Text key={`marquee-${index}`} style={{ color: colors.text, fontSize: fontSize.sm }}>
              • {line}
            </Text>
          ))}
        </Card>
      ) : null}

      {(data.services ?? []).map((service) => (
        <Service key={service.id} service={service} />
      ))}

      {(data.notices ?? []).map((notice) => (
        <Card key={notice.id} title={notice.title}>
          {notice.body ? <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>{notice.body}</Text> : null}
          <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{date(notice.at)}</Text>
        </Card>
      ))}

      {data.company?.hotline ? (
        <Button
          title={t('home.callHotline', { number: digits(data.company.hotline) })}
          variant="outline"
          onPress={() => Linking.openURL(`tel:${data.company.hotline}`)}
        />
      ) : null}
    </Screen>
  );
}
