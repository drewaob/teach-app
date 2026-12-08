import { useQuery } from '@tanstack/react-query';
import { Stack, useRouter } from 'expo-router';
import { Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchGrades } from '@/api/profile';
import { ErrorState, LoadingState, Text } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';

export default function GradesScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const q = useQuery({ queryKey: ['grades'], queryFn: fetchGrades });
  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  const label = (r: string, status: string) =>
    r === 'passed' ? t('account.passed') : r === 'failed' ? t('account.failed') : status === 'finished' ? t('account.finished') : t('account.inProgress');
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('account.grades') }} />
      {q.data.items.length === 0 ? <Text muted>{t('account.noGrades')}</Text> : null}
      {q.data.items.map((c) => (
        <View key={c.course_id} style={{ padding: spacing.md, gap: spacing.sm, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
          <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/course/[id]', params: { id: String(c.course_id) } })}>
            <Text variant="bodyMedium">{decodeEntities(c.title)}</Text>
          </Pressable>
          <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.border, overflow: 'hidden' }}>
            <View style={{ width: `${c.progress.percent}%`, height: 8, backgroundColor: colors.accent }} />
          </View>
          <Text variant="caption" muted>
            {t('account.progress')}: {c.progress.percent}% · {label(c.result, c.status)}
          </Text>
          {c.quizzes.map((z) => (
            <View key={z.id} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm, minHeight: 32, alignItems: 'center' }}>
              <Text style={{ flex: 1 }} numberOfLines={2}>{decodeEntities(z.title)}</Text>
              <Text variant="caption" muted>
                {z.best_percent !== null ? t('account.bestScore', { percent: z.best_percent }) : '—'} · {t('account.attempts', { count: z.attempts })}
              </Text>
            </View>
          ))}
        </View>
      ))}
    </ScrollView>
  );
}
