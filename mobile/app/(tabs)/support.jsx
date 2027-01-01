// সাপোর্ট: অভিযোগের তালিকা ও নতুন অভিযোগ
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { post } from '../../src/api/client';
import Badge from '../../src/components/Badge';
import Button from '../../src/components/Button';
import Card from '../../src/components/Card';
import Empty from '../../src/components/Empty';
import ErrorView from '../../src/components/ErrorView';
import Field from '../../src/components/Field';
import Loading from '../../src/components/Loading';
import Row from '../../src/components/Row';
import Screen from '../../src/components/Screen';
import { dateTime, digits } from '../../src/format';
import useApi from '../../src/hooks/useApi';
import { useI18n } from '../../src/i18n';
import { fontSize, radius, spacing, useTheme } from '../../src/theme';

const TICKET_TONE = { open: 'warning', pending: 'warning', in_progress: 'info', resolved: 'success', closed: 'neutral' };

/** চিপ: ক্যাটাগরি বা সংযোগ বাছতে */
function Chip({ label, selected, onPress }) {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityState={{ selected }}
      style={{
        paddingVertical: spacing.sm,
        paddingHorizontal: spacing.md,
        borderRadius: radius.pill,
        borderWidth: 1,
        borderColor: selected ? colors.primary : colors.border,
        backgroundColor: selected ? colors.primary : 'transparent',
      }}
    >
      <Text style={{ color: selected ? colors.onPrimary : colors.text, fontSize: fontSize.sm }}>{label}</Text>
    </Pressable>
  );
}

function NewTicket({ options, onCreated }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [category, setCategory] = useState(null);
  const [service, setService] = useState(null);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  const send = async () => {
    setError(null);
    if (!category) return setError(t('support.categoryRequired'));
    if (description.trim().length < 5) return setError(t('support.descriptionRequired'));
    setBusy(true);
    try {
      await post('customer/tickets', {
        category_id: category,
        customer_service_id: service,
        subject: subject || null,
        description: description.trim(),
      });
      setSubject('');
      setDescription('');
      setCategory(null);
      setOpen(false);
      onCreated();
    } catch (problem) {
      setError(problem.message);
    } finally {
      setBusy(false);
    }
  };

  if (!open) return <Button title={t('support.new')} onPress={() => setOpen(true)} />;

  return (
    <Card title={t('support.new')}>
      <Text style={{ fontSize: fontSize.sm }}>{t('support.category')}</Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
        {(options?.categories ?? []).map((item) => (
          <Chip key={item.id} label={item.name} selected={category === item.id} onPress={() => setCategory(item.id)} />
        ))}
      </View>
      {(options?.services ?? []).length > 1 ? (
        <>
          <Text style={{ fontSize: fontSize.sm }}>{t('support.service')}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
            {options.services.map((item) => (
              <Chip
                key={item.id}
                label={item.username ?? item.package}
                selected={service === item.id}
                onPress={() => setService(service === item.id ? null : item.id)}
              />
            ))}
          </View>
        </>
      ) : null}
      <Field label={t('support.subject')} value={subject} onChangeText={setSubject} />
      <Field
        label={t('support.description')}
        value={description}
        onChangeText={setDescription}
        multiline
        numberOfLines={4}
        error={error}
      />
      <Button title={t('support.send')} onPress={send} loading={busy} />
      <Button title={t('common.cancel')} variant="link" onPress={() => setOpen(false)} />
    </Card>
  );
}

export default function Support() {
  const { t } = useI18n();
  const { colors } = useTheme();
  const tickets = useApi('customer/tickets');
  const options = useApi('customer/tickets/options');

  if (tickets.loading) return <Loading />;
  if (tickets.error) return <ErrorView error={tickets.error} onRetry={tickets.reload} />;

  const rows = tickets.data ?? [];

  return (
    <Screen onRefresh={tickets.reload} refreshing={tickets.refreshing}>
      <NewTicket options={options.data} onCreated={tickets.reload} />

      {!rows.length ? <Empty message={t('support.noTickets')} /> : null}

      {rows.map((ticket) => (
        <Pressable key={ticket.id} onPress={() => router.push(`/ticket/${ticket.id}`)} accessibilityRole="button">
          <Card>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
              <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>{digits(ticket.number)}</Text>
              <Badge label={t(`ticket.${ticket.status}`)} tone={TICKET_TONE[ticket.status] ?? 'neutral'} />
            </View>
            <Text style={{ color: colors.text, fontSize: fontSize.sm }}>{ticket.subject ?? ticket.category?.name}</Text>
            <Row label={t('support.openedAt')} value={dateTime(ticket.created_at)} />
            {ticket.overdue || ticket.sla_breached ? (
              <Text style={{ color: colors.danger, fontSize: fontSize.xs }}>{t('support.late')}</Text>
            ) : null}
          </Card>
        </Pressable>
      ))}
    </Screen>
  );
}
