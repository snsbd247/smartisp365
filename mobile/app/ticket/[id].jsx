// একটি অভিযোগের বিস্তারিত: ঘটনাপ্রবাহ, উত্তর দেওয়া, আবার খোলা ও রেটিং
import { Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { post } from '../../src/api/client';
import Badge from '../../src/components/Badge';
import Button from '../../src/components/Button';
import Card from '../../src/components/Card';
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

function Stars({ value, onPick }) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', gap: spacing.sm }}>
      {[1, 2, 3, 4, 5].map((star) => (
        <Pressable key={star} onPress={() => onPick(star)} accessibilityRole="button" accessibilityLabel={String(star)}>
          <Text style={{ fontSize: fontSize.xl, color: star <= value ? colors.warning : colors.border }}>★</Text>
        </Pressable>
      ))}
    </View>
  );
}

export default function TicketDetail() {
  const { id } = useLocalSearchParams();
  const { t } = useI18n();
  const { colors } = useTheme();
  const ticket = useApi(`customer/tickets/${id}`);
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(null);
  const [error, setError] = useState(null);
  const [rating, setRating] = useState(0);

  if (ticket.loading) return <Loading />;
  if (ticket.error) return <ErrorView error={ticket.error} onRetry={ticket.reload} />;

  const row = ticket.data;
  const act = async (what, path, payload) => {
    setError(null);
    setBusy(what);
    try {
      await post(path, payload);
      setBody('');
      ticket.reload();
    } catch (problem) {
      setError(problem.message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <Screen onRefresh={ticket.reload} refreshing={ticket.refreshing}>
      <Stack.Screen options={{ title: digits(row.number) }} />

      <Card>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={{ color: colors.text, fontSize: fontSize.md, fontWeight: '600' }}>
            {row.subject ?? row.category?.name}
          </Text>
          <Badge label={t(`ticket.${row.status}`)} tone={TICKET_TONE[row.status] ?? 'neutral'} />
        </View>
        <Text style={{ color: colors.text, fontSize: fontSize.sm }}>{row.description}</Text>
        <Row label={t('support.category')} value={row.category?.name} />
        {row.service ? <Row label={t('support.service')} value={row.service.username ?? row.service.package} /> : null}
        <Row label={t('support.openedAt')} value={dateTime(row.created_at)} />
        {row.assignee ? <Row label={t('support.assignee')} value={row.assignee.name} /> : null}
      </Card>

      <Card title={t('support.timeline')}>
        {(row.timeline ?? []).map((entry) => (
          <View
            key={entry.key}
            style={{
              borderLeftWidth: 2,
              borderLeftColor: entry.kind === 'comment' ? colors.primary : colors.border,
              paddingLeft: spacing.md,
              paddingVertical: spacing.xs,
              borderRadius: radius.sm,
            }}
          >
            <Text style={{ color: colors.muted, fontSize: fontSize.xs }}>
              {(entry.by?.name ?? t('support.system')) + ' · ' + dateTime(entry.at)}
            </Text>
            <Text style={{ color: colors.text, fontSize: fontSize.sm }}>
              {entry.kind === 'comment'
                ? entry.body
                : t(`ticket.event.${entry.type}`) + (entry.new ? ' · ' + entry.new : '')}
            </Text>
          </View>
        ))}
      </Card>

      {row.status === 'closed' ? (
        <Button
          title={t('support.reopen')}
          variant="outline"
          loading={busy === 'reopen'}
          onPress={() => act('reopen', `customer/tickets/${id}/reopen`)}
        />
      ) : (
        <Card title={t('support.reply')}>
          <Field value={body} onChangeText={setBody} multiline numberOfLines={3} error={error} />
          <Button
            title={t('support.send')}
            loading={busy === 'comment'}
            disabled={!body.trim()}
            onPress={() => act('comment', `customer/tickets/${id}/comments`, { body: body.trim() })}
          />
        </Card>
      )}

      {row.status === 'resolved' && !row.rating ? (
        <Card title={t('support.rate')}>
          <Stars value={rating} onPick={setRating} />
          <Button
            title={t('support.send')}
            loading={busy === 'rating'}
            disabled={!rating}
            onPress={() => act('rating', `customer/tickets/${id}/rating`, { rating })}
          />
        </Card>
      ) : null}
    </Screen>
  );
}
