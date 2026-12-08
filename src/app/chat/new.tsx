import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useTranslation } from 'react-i18next';

import { addMembers, createDirect, createGroup, fetchDirectory } from '@/api/chat';
import { Avatar } from '@/components/Avatar';
import { Button, ErrorText, LoadingState, Text, TextField } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { spacing, useTheme } from '@/theme';

/** People picker: direct message, new group, or adding members to an existing group (?thread=ID). */
export default function NewChat() {
  const { mode, thread, exclude } = useLocalSearchParams<{ mode?: string; thread?: string; exclude?: string }>();
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [picked, setPicked] = useState<number[]>([]);
  const [title, setTitle] = useState('');
  const isGroup = mode === 'group';
  const adding = !!thread;
  const hidden = useMemo(() => (exclude ? exclude.split(',').map(Number) : []), [exclude]);

  useEffect(() => {
    const id = setTimeout(() => setDebounced(search.trim()), 350);
    return () => clearTimeout(id);
  }, [search]);

  const dir = useInfiniteQuery({
    queryKey: ['directory', debounced],
    queryFn: ({ pageParam }) => fetchDirectory(debounced, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last, all) => (all.flatMap((p) => p.items).length < last.total ? all.length + 1 : undefined),
  });
  const people = (dir.data?.pages.flatMap((p) => p.items) ?? []).filter((u) => !hidden.includes(u.id));

  const go = useMutation({
    mutationFn: async (directId?: number) => {
      if (adding) return addMembers(Number(thread), picked);
      if (isGroup) return createGroup(title.trim(), picked);
      return createDirect(directId ?? 0);
    },
    onSuccess: (th) => {
      void qc.invalidateQueries({ queryKey: ['threads'] });
      void qc.invalidateQueries({ queryKey: ['thread'] });
      if (adding) router.back();
      else router.replace({ pathname: '/chat/[id]', params: { id: String(th.id) } });
    },
  });

  const multi = isGroup || adding;
  const toggle = (id: number) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Stack.Screen options={{ title: adding ? t('chat.addMembers') : isGroup ? t('chat.newGroup') : t('chat.newChat') }} />
      <View style={{ padding: spacing.md, gap: spacing.sm }}>
        {isGroup && !adding ? <TextField label={t('chat.groupName')} value={title} onChangeText={setTitle} maxLength={80} /> : null}
        <TextField label={t('chat.searchPeople')} value={search} onChangeText={setSearch} autoCorrect={false} />
      </View>
      {dir.isPending ? (
        <LoadingState />
      ) : (
        <FlatList
          data={people}
          keyExtractor={(u) => String(u.id)}
          contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: 120 }}
          ListEmptyComponent={<Text muted style={{ textAlign: 'center' }}>{t('chat.noPeople')}</Text>}
          onEndReached={() => dir.hasNextPage && !dir.isFetchingNextPage && dir.fetchNextPage()}
          renderItem={({ item }) => {
            const on = picked.includes(item.id);
            return (
              <Pressable
                accessibilityRole={multi ? 'checkbox' : 'button'}
                accessibilityState={{ checked: on }}
                onPress={() => (multi ? toggle(item.id) : go.mutate(item.id))}
                style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 56, borderBottomWidth: 1, borderBottomColor: colors.border }}
              >
                <Avatar uri={item.avatar} name={item.name} />
                <View style={{ flex: 1 }}>
                  <Text variant="bodyMedium">{decodeEntities(item.name)}</Text>
                  <Text variant="caption" muted>{t(`roles.${item.role}`)}</Text>
                </View>
                {multi ? <Ionicons name={on ? 'checkmark-circle' : 'ellipse-outline'} size={26} color={on ? colors.accent : colors.muted} /> : null}
              </Pressable>
            );
          }}
        />
      )}
      {multi ? (
        <View style={{ position: 'absolute', left: 0, right: 0, bottom: 0, padding: spacing.md, gap: spacing.xs, backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border }}>
          {go.isError ? <ErrorText>{t('chat.groupCreateFailed')}</ErrorText> : null}
          <Text variant="caption" muted>{t('chat.selected', { count: picked.length })}</Text>
          <Button label={adding ? t('chat.addMembers') : t('chat.create')} loading={go.isPending} disabled={picked.length === 0 || (!adding && title.trim().length === 0)} onPress={() => go.mutate(undefined)} />
        </View>
      ) : null}
    </View>
  );
}
