// প্রোফাইল: নিজের তথ্য, ভাষা, নোটিফিকেশন ও লগআউট
import { useState } from 'react';
import { Alert, Linking, Text, View } from 'react-native';
import Badge from '../../src/components/Badge';
import Button from '../../src/components/Button';
import Card from '../../src/components/Card';
import ErrorView from '../../src/components/ErrorView';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { date, digits, money } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { registerPush, unregisterPush } from '../../src/push';
import { useAuth } from '../../src/state/AuthContext';
import { fontSize, spacing, useTheme } from '../../src/theme';

const SERVICE_TONE = { active: 'success', suspended: 'danger', pending: 'warning', left: 'neutral' };

export default function Profile() {
  const { t, lang, setLanguage } = useI18n();
  const { colors } = useTheme();
  const { customer, logout } = useAuth();
  const home = useApi('customer/home');
  const [busy, setBusy] = useState(null);

  if (home.loading) return <Loading />;
  if (home.error) return <ErrorView error={home.error} onRetry={home.reload} />;

  const me = home.data?.customer ?? customer ?? {};
  const company = home.data?.company ?? {};

  const enablePush = async () => {
    setBusy('push');
    const done = await registerPush();
    setBusy(null);
    Alert.alert(t(done ? 'profile.pushOn' : 'profile.pushFailed'));
  };

  const signOut = () => {
    Alert.alert(t('profile.logout'), t('profile.logoutConfirm'), [
      { text: t('common.cancel'), style: 'cancel' },
      {
        text: t('profile.logout'),
        style: 'destructive',
        onPress: async () => {
          setBusy('logout');
          await unregisterPush();
          await logout();
        },
      },
    ]);
  };

  return (
    <Screen onRefresh={home.reload} refreshing={home.refreshing}>
      <Card>
        <Text style={{ color: colors.text, fontSize: fontSize.lg, fontWeight: '700' }}>{me.name}</Text>
        <Row label={t('home.code')} value={digits(me.code)} />
        <Row label={t('profile.mobile')} value={digits(me.mobile)} />
        {me.alt_mobile ? <Row label={t('profile.altMobile')} value={digits(me.alt_mobile)} /> : null}
        {me.email ? <Row label={t('profile.email')} value={me.email} /> : null}
        {me.address ? <Row label={t('profile.address')} value={me.address} /> : null}
        <Row label={t('home.dues')} value={money(home.data?.balance ?? 0)} />
      </Card>

      {(home.data?.services ?? []).map((service) => (
        <Card key={service.id} title={service.package?.name ?? t('home.noPackage')}>
          <View style={{ flexDirection: 'row', gap: spacing.sm }}>
            <Badge label={t(`status.${service.status}`)} tone={SERVICE_TONE[service.status] ?? 'neutral'} />
          </View>
          {service.username ? <Row label={t('home.username')} value={service.username} /> : null}
          <Row label={t('home.monthlyFee')} value={money(service.monthly_fee)} />
          {service.expiry_at ? <Row label={t('home.expiry')} value={date(service.expiry_at)} /> : null}
        </Card>
      ))}

      <Card title={t('profile.language')}>
        <View style={{ flexDirection: 'row', gap: spacing.sm }}>
          <Button
            title="বাংলা"
            variant={lang === 'bn' ? 'primary' : 'outline'}
            onPress={() => setLanguage('bn')}
            style={{ flex: 1 }}
          />
          <Button
            title="English"
            variant={lang === 'en' ? 'primary' : 'outline'}
            onPress={() => setLanguage('en')}
            style={{ flex: 1 }}
          />
        </View>
      </Card>

      <Card title={t('profile.notification')}>
        <Text style={{ color: colors.muted, fontSize: fontSize.sm }}>{t('profile.pushNote')}</Text>
        <Button title={t('profile.pushEnable')} variant="outline" loading={busy === 'push'} onPress={enablePush} />
      </Card>

      {company.hotline || company.phone ? (
        <Card title={company.name ?? t('app.name')}>
          <Button
            title={t('home.callHotline', { number: digits(company.hotline ?? company.phone) })}
            variant="outline"
            onPress={() => Linking.openURL(`tel:${company.hotline ?? company.phone}`)}
          />
        </Card>
      ) : null}

      <Button title={t('profile.logout')} variant="danger" loading={busy === 'logout'} onPress={signOut} />
    </Screen>
  );
}
