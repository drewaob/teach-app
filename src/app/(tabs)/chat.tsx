import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { FlatList, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchChatSettings, fetchThreads } from '@/api/chat';
import type { ChatMessage } from '@/api/types';
import { Avatar } from '@/components/Avatar';
import { Button, ErrorState, LoadingState, Screen, Text } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { useAuth } from '@/stores/auth';
import { radius, spacing, useTheme } from '@/theme';

export function previewOf(m: ChatMessage | null, t: (k: string) => string): string {
  if (!m) return '';
  if (m.deleted) return t('chat.deleted');
  if (m.type === 'image') return `📷 ${t('chat.photo')}`;
  if (m.type === 'audio') return `🎤 ${t('chat.voice')}`;
  if (m.type === 'file') return `📎 ${m.file?.name ?? ''}`;
  return m.body;
}

export default function ChatTab() {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const session = useAuth((s) => s.session);
  const q = useQuery({ queryKey: ['threads', session?.user.id], queryFn: fetchThreads, enabled: !!session, refetchInterval: 8000 });
  const settings = useQuery({ queryKey: ['chat-settings'], queryFn: fetchChatSettings, enabled: !!session, staleTime: 600_000 });

  if (!session) {
    return (
      <Screen>
        <View style={{ padding: spacing.lg, gap: spacing.md }}>
          <Text variant="title">{t('chat.title')}</Text>
          <Text muted>{t('chat.signIn')}</Text>
          <Button label={t('auth.login')} onPress={() => router.push('/(auth)/login')} />
        </View>
      </Screen>
    );
  }
  return (
    <Screen>
      <View style={{ padding: spacing.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <Text variant="title">{t('chat.title')}</Text>
        <View style={{ flexDirection: 'row', gap: spacing.sm }}>
          <Pressable accessibilityRole="button" accessibilityLabel={t('chat.newChat')} onPress={() => router.push({ pathname: '/chat/new', params: { mode: 'direct' } })} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Ionicons name="create-outline" size={26} color={colors.primary} />
          </Pressable>
          {settings.data?.can_group !== false ? (
            <Pressable accessibilityRole="button" accessibilityLabel={t('chat.newGroup')} onPress={() => router.push({ pathname: '/chat/new', params: { mode: 'group' } })} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
              <Ionicons name="people-outline" size={26} color={colors.primary} />
            </Pressable>
          ) : null}
        </View>
      </View>
      {q.isPending ? (
        <LoadingState />
      ) : q.isError ? (
        <ErrorState onRetry={() => q.refetch()} />
      ) : (
        <FlatList
          data={q.data.items}
          keyExtractor={(x) => String(x.id)}
          contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
          ListEmptyComponent={<Text muted style={{ textAlign: 'center' }}>{t('chat.empty')}</Text>}
          refreshing={q.isRefetching}
          onRefresh={() => q.refetch()}
          renderItem={({ item }) => {
            const other = item.members.find((m) => m.id !== session.user.id);
            return (
              <Pressable
                accessibilityRole="button"
                onPress={() => router.push({ pathname: '/chat/[id]', params: { id: String(item.id) } })}
                style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, minHeight: 68, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}
              >
                {item.type === 'group' ? (
                  <View style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
                    <Ionicons name="people" size={22} color={colors.onAccent} />
                  </View>
                ) : (
                  <Avatar uri={other?.avatar ?? null} name={item.title} />
                )}
                <View style={{ flex: 1 }}>
                  <Text variant="bodyMedium" numberOfLines={1}>{decodeEntities(item.title)}</Text>
                  <Text variant="caption" muted numberOfLines={1}>{previewOf(item.last, t as (k: string) => string)}</Text>
                </View>
                <View style={{ alignItems: 'flex-end', gap: 4 }}>
                  {item.last ? <Text variant="caption" muted>{new Intl.DateTimeFormat(i18n.language, { hour: '2-digit', minute: '2-digit' }).format(new Date(item.last.created_at))}</Text> : null}
                  {item.unread > 0 ? (
                    <View style={{ minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
                      <Text variant="caption" style={{ color: colors.onAccent, fontWeight: '700' }}>{item.unread}</Text>
                    </View>
                  ) : null}
                </View>
              </Pressable>
            );
          }}
        />
      )}
    </Screen>
  );
}
