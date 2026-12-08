import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchThread, leaveThread, removeMember, renameGroup } from '@/api/chat';
import { Avatar } from '@/components/Avatar';
import { Button, ErrorState, LoadingState, Text, TextField } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { useAuth } from '@/stores/auth';
import { spacing, useTheme } from '@/theme';

export default function GroupInfo() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const threadId = Number(id);
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const me = useAuth((s) => s.session?.user.id ?? 0);
  const q = useQuery({ queryKey: ['thread', threadId], queryFn: () => fetchThread(threadId) });
  const [name, setName] = useState<string | null>(null);
  const refresh = () => {
    void qc.invalidateQueries({ queryKey: ['thread', threadId] });
    void qc.invalidateQueries({ queryKey: ['threads'] });
  };
  const rename = useMutation({ mutationFn: () => renameGroup(threadId, (name ?? '').trim()), onSuccess: refresh });
  const kick = useMutation({ mutationFn: (uid: number) => removeMember(threadId, uid), onSuccess: refresh });
  const leave = useMutation({
    mutationFn: () => leaveThread(threadId),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['threads'] });
      router.dismissTo('/(tabs)/chat');
    },
  });

  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  const th = q.data;
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('chat.members') }} />
      {th.is_admin ? (
        <View style={{ gap: spacing.sm }}>
          <TextField label={t('chat.groupName')} value={name ?? th.title} onChangeText={setName} maxLength={80} />
          <Button label={t('chat.rename')} variant="outline" loading={rename.isPending} disabled={name === null || !name.trim()} onPress={() => rename.mutate()} />
          <Button label={t('chat.addMembers')} onPress={() => router.push({ pathname: '/chat/new', params: { mode: 'group', thread: String(threadId), exclude: th.members.map((m) => m.id).join(',') } })} />
        </View>
      ) : (
        <Text variant="title">{decodeEntities(th.title)}</Text>
      )}
      {th.members.map((m) => (
        <View key={m.id} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 56 }}>
          <Avatar uri={m.avatar} name={m.name} />
          <View style={{ flex: 1 }}>
            <Text variant="bodyMedium">{decodeEntities(m.name)}{m.id === me ? ` (${t('chat.you')})` : ''}</Text>
            {m.member_role === 'admin' ? <Text variant="caption" style={{ color: colors.accent }}>{t('chat.admin')}</Text> : null}
          </View>
          {th.is_admin && m.id !== me ? <Button label={t('chat.remove')} variant="link" onPress={() => kick.mutate(m.id)} /> : null}
        </View>
      ))}
      <Button
        label={t('chat.leave')}
        variant="outline"
        onPress={() => Alert.alert(t('chat.leaveConfirm'), undefined, [{ text: t('common.cancel'), style: 'cancel' }, { text: t('chat.leave'), style: 'destructive', onPress: () => leave.mutate() }])}
      />
    </ScrollView>
  );
}
