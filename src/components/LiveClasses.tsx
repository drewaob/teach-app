import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { Linking, Platform, Pressable, SectionList, Switch, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchLive } from '@/api/live';
import type { LiveSession } from '@/api/types';
import { useRouter } from 'expo-router';
import { Button, ErrorState, LoadingState, Text } from '@/components/ui';
import { remindersEnabled, setRemindersEnabled, syncReminders } from '@/lib/reminders';
import { decodeEntities } from '@/lib/text';
import { useAuth } from '@/stores/auth';
import { radius, spacing, useTheme } from '@/theme';

export function LiveClasses() {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const session = useAuth((s) => s.session);
  const router = useRouter();
  const [remind, setRemind] = useState(false);
  const [denied, setDenied] = useState(false);
  const q = useQuery({ queryKey: ['live', session?.user.id], queryFn: () => fetchLive(30), enabled: !!session, refetchInterval: 60_000 });

  const time = (iso: string) => new Intl.DateTimeFormat(i18n.language, { hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
  const sections = useMemo(() => {
    const map = new Map<string, LiveSession[]>();
    for (const s of q.data?.items ?? []) {
      const key = new Date(s.start).toDateString();
      map.set(key, [...(map.get(key) ?? []), s]);
    }
    const today = new Date().toDateString();
    const tomorrow = new Date(Date.now() + 86400000).toDateString();
    return [...map.entries()].map(([key, data]) => ({
      title: key === today ? t('events.today') : key === tomorrow ? t('events.tomorrow') : new Intl.DateTimeFormat(i18n.language, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(key)),
      data,
    }));
  }, [q.data, i18n.language, t]);

  useEffect(() => {
    void remindersEnabled().then(setRemind);
  }, []);
  useEffect(() => {
    if (q.data) void syncReminders(q.data.items, (s) => decodeEntities(s.title), (s) => t('events.reminderBody', { time: time(s.start) })).catch(() => {});
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q.data, remind, i18n.language]);

  async function toggle(on: boolean) {
    const ok = await setRemindersEnabled(on);
    setDenied(on && !ok);
    setRemind(on && ok);
  }

  if (!session) return <Text muted style={{ padding: spacing.lg }}>{t('lesson.signIn')}</Text>;
  if (q.isPending) return <LoadingState />;
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />;

  return (
    <SectionList
      sections={sections}
      keyExtractor={(s) => s.id}
      stickySectionHeadersEnabled={false}
      contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
      ListHeaderComponent={
        Platform.OS === 'web' ? undefined : (
          <View style={{ gap: spacing.xs, marginBottom: spacing.sm }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.md, minHeight: 44 }}>
              <Text style={{ flex: 1 }}>{t('events.remind')}</Text>
              <Switch value={remind} onValueChange={toggle} accessibilityLabel={t('events.remind')} trackColor={{ true: colors.accent }} />
            </View>
            {denied ? <Text variant="caption" muted>{t('events.reminderDenied')}</Text> : null}
          </View>
        )
      }
      ListEmptyComponent={
        <View style={{ gap: spacing.md, alignItems: 'center' }}>
          <Text muted style={{ textAlign: 'center' }}>{t('events.liveEmpty')}</Text>
          {session.user.role === 'administrator' ? <Button label={t('events.scheduleLive')} variant="accent" onPress={() => router.push('/admin/live-edit')} /> : null}
        </View>
      }
      renderSectionHeader={({ section }) => (
        <Text variant="heading" style={{ marginTop: spacing.sm, textTransform: 'capitalize' }}>{section.title}</Text>
      )}
      renderItem={({ item }) => {
        const start = new Date(item.start).getTime();
        const end = new Date(item.end).getTime();
        const now = Date.now();
        const live = now >= start - 10 * 60000 && now <= end;
        return (
          <View style={{ padding: spacing.md, gap: spacing.sm, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: live ? colors.accent : colors.border }}>
            <View style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center' }}>
              <Ionicons name="videocam-outline" size={22} color={colors.accent} />
              <Text variant="bodyMedium" style={{ flex: 1 }}>{decodeEntities(item.title)}</Text>
              {live ? <Text variant="caption" style={{ color: colors.accent, fontWeight: '700' }}>{t('events.liveNow')}</Text> : null}
            </View>
            <Text muted>{time(item.start)} – {time(item.end)}</Text>
            {item.course ? <Text variant="caption" muted>{decodeEntities(item.course.title)}</Text> : null}
            {item.note ? <Text variant="caption">{item.note}</Text> : null}
            {item.passcode ? <Text variant="caption" muted>{t('events.passcode', { code: item.passcode })}</Text> : null}
            {item.zoom_url ? (
              <Pressable
                accessibilityRole="button"
                onPress={() => void Linking.openURL(item.zoom_url!)}
                style={{ minHeight: 44, borderRadius: radius.md, backgroundColor: live ? colors.accent : colors.primary, alignItems: 'center', justifyContent: 'center' }}
              >
                <Text variant="bodyMedium" style={{ color: colors.primaryText }}>{t('events.joinZoom')}</Text>
              </Pressable>
            ) : (
              <Text variant="caption" muted>{t('events.noZoom')}</Text>
            )}
          </View>
        );
      }}
    />
  );
}
