// বিল: বকেয়া, বিলের তালিকা, পেমেন্টের ইতিহাস ও অনলাইনে টাকা দেওয়া
import { useState } from 'react';
import { Alert, Linking, Pressable, Text, View } from 'react-native';
import { get, post } from '../../src/api/client';
import Badge from '../../src/components/Badge';
import Button from '../../src/components/Button';
import Card from '../../src/components/Card';
import Empty from '../../src/components/Empty';
import ErrorView from '../../src/components/ErrorView';
import Field from '../../src/components/Field';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { date, digits, money } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { fontSize, spacing, useTheme } from '../../src/theme';

const INVOICE_TONE = { paid: 'success', partial: 'warning', unpaid: 'danger', overdue: 'danger' };
const TAB_EMPTY = { invoices: 'Invoices', payments: 'Payments', ledger: 'Ledger' };

/** হিসাবের এক সারি: কী বাবদ, কত যোগ/বিয়োগ হলো আর তারপর বকেয়া কত দাঁড়াল (পোর্টালের নোট ও হিস্ট্রি) */
function LedgerRow({ entry }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const debit = Number(entry.debit ?? 0);
  const credit = Number(entry.credit ?? 0);

  return (
    <Card>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>{t(`ledger.${entry.type}`)}</Text>
        <Text style={{ color: credit > 0 ? colors.success : colors.danger, fontSize: fontSize.md, fontWeight: '700' }}>
          {(credit > 0 ? '− ' : '+ ') + money(credit > 0 ? credit : debit)}
        </Text>
      </View>
      <Row label={t('bills.ledgerDate')} value={date(entry.created_at)} />
      <Row label={t('bills.balanceAfter')} value={money(entry.balance_after)} />
      {entry.note ? <Row label={t('bills.note')} value={entry.note} /> : null}
    </Card>
  );
}

/** অনলাইনে টাকা দেওয়া: গেটওয়ে বাছা → সার্ভার লিংক দেয় → ফোনের ব্রাউজারে খোলে */
function PayBox({ due, onDone }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const [amount, setAmount] = useState(due > 0 ? String(Math.round(due)) : '');
  const [busy, setBusy] = useState(null);
  const [error, setError] = useState(null);
  const gateways = useApi('public/pay/options');
  const options = gateways.data?.gateways ?? gateways.data ?? [];

  const pay = async (gateway) => {
    setError(null);
    const value = Number(amount);
    if (!value || value < 1) {
      setError(t('bills.amountRequired'));
      return;
    }
    setBusy(gateway);
    try {
      const { url } = await post('customer/pay', { amount: value, gateway });
      await Linking.openURL(url);
      // ফিরে এসে টেনে রিফ্রেশ করলে নতুন অবস্থা দেখা যাবে
      Alert.alert(t('bills.payOpened'), t('bills.payOpenedNote'), [{ text: t('common.ok'), onPress: onDone }]);
    } catch (problem) {
      setError(problem.message);
    } finally {
      setBusy(null);
    }
  };

  if (!options.length) return null;

  return (
    <Card title={t('bills.payNow')}>
      <Field
        label={t('bills.amount')}
        keyboardType="number-pad"
        value={amount}
        onChangeText={setAmount}
        error={error}
        hint={due > 0 ? t('bills.dueHint', { amount: money(due) }) : null}
      />
      <View style={{ gap: spacing.sm }}>
        {options.map((gateway) => (
          <Button
            key={gateway.key ?? gateway}
            title={gateway.name ?? gateway.label ?? gateway.key ?? gateway}
            variant="outline"
            loading={busy === (gateway.key ?? gateway)}
            onPress={() => pay(gateway.key ?? gateway)}
          />
        ))}
      </View>
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>{t('bills.payNote')}</Text>
    </Card>
  );
}

function Invoice({ invoice }) {
  const { t } = useI18n();
  const { colors } = useTheme();
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState(null);
  const status = invoice.is_overdue && invoice.due > 0 ? 'overdue' : invoice.status;

  const toggle = async () => {
    setOpen(!open);
    if (!open && !items) {
      try {
        setItems((await get(`customer/invoices/${invoice.id}`))?.items ?? []);
      } catch {
        setItems([]);
      }
    }
  };

  return (
    <Card>
      <Pressable onPress={toggle} accessibilityRole="button">
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>{digits(invoice.number)}</Text>
          <Badge label={t(`invoice.${status}`)} tone={INVOICE_TONE[status] ?? 'neutral'} />
        </View>
      </Pressable>
      <Row label={t('bills.period')} value={`${date(invoice.period_start)} – ${date(invoice.period_end)}`} />
      <Row label={t('bills.total')} value={money(invoice.total)} />
      <Row
        label={t('bills.due')}
        value={money(invoice.due)}
        tone={Number(invoice.due) > 0 ? colors.danger : colors.success}
      />
      <Row label={t('bills.dueDate')} value={date(invoice.due_date)} />
      {open
        ? (items ?? []).map((item, index) => (
            <Row key={index} label={item.description} value={money(item.amount)} />
          ))
        : null}
      <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
        {open ? t('bills.hideItems') : t('bills.showItems')}
      </Text>
    </Card>
  );
}

export default function Bills() {
  const { t } = useI18n();
  const { colors } = useTheme();
  const [tab, setTab] = useState('invoices');
  const home = useApi('customer/home');
  const list = useApi(`customer/${tab}`);

  if (list.loading && home.loading) return <Loading />;
  if (list.error) return <ErrorView error={list.error} onRetry={list.reload} />;

  const rows = list.data ?? [];
  const reload = () => {
    home.reload();
    list.reload();
  };

  return (
    <Screen onRefresh={reload} refreshing={list.refreshing || home.refreshing}>
      <PayBox due={Number(home.data?.balance ?? 0)} onDone={reload} />

      <View style={{ flexDirection: 'row', gap: spacing.sm }}>
        <Button
          title={t('bills.invoices')}
          variant={tab === 'invoices' ? 'primary' : 'outline'}
          onPress={() => setTab('invoices')}
          style={{ flex: 1 }}
        />
        <Button
          title={t('bills.payments')}
          variant={tab === 'payments' ? 'primary' : 'outline'}
          onPress={() => setTab('payments')}
          style={{ flex: 1 }}
        />
        <Button
          title={t('bills.ledger')}
          variant={tab === 'ledger' ? 'primary' : 'outline'}
          onPress={() => setTab('ledger')}
          style={{ flex: 1 }}
        />
      </View>

      {!rows.length ? <Empty message={t(`bills.no${TAB_EMPTY[tab]}`)} /> : null}

      {tab === 'ledger' ? rows.map((entry) => <LedgerRow key={entry.id} entry={entry} />) : null}

      {tab === 'invoices'
        ? rows.map((invoice) => <Invoice key={invoice.id} invoice={invoice} />)
        : tab === 'payments'
        ? rows.map((payment) => (
            <Card key={payment.id}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>
                  {digits(payment.receipt_no ?? payment.id)}
                </Text>
                <Text style={{ color: colors.success, fontSize: fontSize.md, fontWeight: '700' }}>
                  {money(payment.amount)}
                </Text>
              </View>
              <Row label={t('bills.paidAt')} value={date(payment.paid_at)} />
              <Row label={t('bills.method')} value={t(`method.${payment.method}`)} />
            </Card>
          ))
        : null}
    </Screen>
  );
}
