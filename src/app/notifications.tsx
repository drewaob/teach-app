import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useRouter } from 'expo-router';
import { FlatList, Pressable, ScrollView, Switch, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchNotifications, fetchPrefs, markNotificationsRead, savePrefs } from '@/api/chat';
import type { AppNotification, NotifPrefs } from '@/api/types';
import { Button, ErrorState, LoadingState, Text } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';

const CATS: (keyof NotifPrefs)[] = ['messages', 'courses', 'events', 'announcements', 'directory'];

export default function NotificationsScreen() {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['notifications', i18n.language], queryFn: fetchNotifications });
  const prefs = useQuery({ queryKey: ['notif-prefs'], queryFn: fetchPrefs });
  const readAll = useMutation({ mutationFn: () => markNotificationsRead(), onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }) });
  const setPref = useMutation({
    mutationFn: (p: Partial<NotifPrefs>) => savePrefs(p),
    onSuccess: (data) => qc.setQueryData(['notif-prefs'], data),
  });

  function open(n: AppNotification) {
    void markNotificationsRead([n.id]).then(() => qc.invalidateQueries({ queryKey: ['notifications'] }));
    if (n.data.screen === 'chat' && n.data.thread_id) router.push({ pathname: '/chat/[id]', params: { id: String(n.data.thread_id) } });
    else if (n.data.screen === 'quiz' && n.data.id) router.push({ pathname: '/quiz/[id]', params: { id: String(n.data.id) } });
  }

  if (list.isPending) return <LoadingState />;
  if (list.isError || !list.data) return <ErrorState onRetry={() => list.refetch()} />;
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('notif.title') }} />
      <Text variant="heading">{t('notif.settings')}</Text>
      <View style={{ borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
        {CATS.map((k, i) => (
          <View key={k} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 52, paddingHorizontal: spacing.md, borderTopWidth: i ? 1 : 0, borderTopColor: colors.border }}>
            <Text style={{ flex: 1 }}>{t(`notif.${k}`)}</Text>
            <Switch value={prefs.data?.[k] ?? true} onValueChange={(v) => setPref.mutate({ [k]: v })} accessibilityLabel={t(`notif.${k}`)} trackColor={{ true: colors.accent }} />
          </View>
        ))}
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <Text variant="heading">{t('notif.title')}</Text>
        {list.data.unread > 0 ? <Button label={t('notif.markAll')} variant="link" onPress={() => readAll.mutate()} /> : null}
      </View>
      {list.data.items.length === 0 ? <Text muted>{t('notif.empty')}</Text> : null}
      <FlatList
        scrollEnabled={false}
        data={list.data.items}
        keyExtractor={(n) => String(n.id)}
        contentContainerStyle={{ gap: spacing.sm }}
        renderItem={({ item }) => (
          <Pressable
            accessibilityRole="button"
            onPress={() => open(item)}
            style={{ padding: spacing.md, gap: 4, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: item.read ? colors.border : colors.accent }}
          >
            <Text variant="bodyMedium">{decodeEntities(item.title)}</Text>
            {item.body ? <Text muted>{decodeEntities(item.body)}</Text> : null}
            <Text variant="caption" muted>{new Date(item.created_at).toLocaleString(i18n.language)}</Text>
          </Pressable>
        )}
      />
    </ScrollView>
  );
}
