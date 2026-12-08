import { useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { FlatList, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchEvents } from '@/api/library';
import { LiveClasses } from '@/components/LiveClasses';
import { Button, Chip, ErrorState, LoadingState, Screen, Text } from '@/components/ui';
import { eventDateParts } from '@/lib/format';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';

export default function EventsScreen() {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const [past, setPast] = useState(false);
  const [mode, setMode] = useState<'live' | 'site'>('live');
  const q = useInfiniteQuery({
    queryKey: ['events', past, i18n.language],
    queryFn: ({ pageParam }) => fetchEvents(past, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last, all) => (all.length < last.pages ? all.length + 1 : undefined),
  });
  const items = useMemo(() => q.data?.pages.flatMap((p) => p.items) ?? [], [q.data]);
  return (
    <Screen>
      <View style={{ padding: spacing.md, gap: spacing.md }}>
        <Text variant="title">{t('events.title')}</Text>
        <View style={{ flexDirection: 'row', gap: spacing.sm }}>
          <Chip label={t('events.live')} selected={mode === 'live'} onPress={() => setMode('live')} />
          <Chip label={t('events.siteEvents')} selected={mode === 'site'} onPress={() => setMode('site')} />
        </View>
        {mode === 'site' ? (
          <View style={{ flexDirection: 'row', gap: spacing.sm }}>
            <Chip label={t('events.upcoming')} selected={!past} onPress={() => setPast(false)} />
            <Chip label={t('events.past')} selected={past} onPress={() => setPast(true)} />
          </View>
        ) : null}
      </View>
      {mode === 'live' ? (
        <LiveClasses />
      ) : q.isPending ? (
        <LoadingState />
      ) : q.isError && items.length === 0 ? (
        <ErrorState onRetry={() => q.refetch()} />
      ) : (
        <FlatList
          data={items}
          keyExtractor={(e) => String(e.id)}
          contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
          ListEmptyComponent={
            <View style={{ gap: spacing.md, alignItems: 'center' }}>
              <Text muted style={{ textAlign: 'center' }}>{t('events.empty')}</Text>
              {!past ? <Button label={t('events.seePast')} variant="outline" onPress={() => setPast(true)} /> : null}
            </View>
          }
          onEndReached={() => q.hasNextPage && !q.isFetchingNextPage && q.fetchNextPage()}
          renderItem={({ item }) => {
            const d = eventDateParts(item.start, i18n.language);
            return (
              <Pressable
                accessibilityRole="button"
                onPress={() => router.push({ pathname: '/event/[id]', params: { id: String(item.id) } })}
                style={{ flexDirection: 'row', gap: spacing.md, padding: spacing.md, minHeight: 72, alignItems: 'center', borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}
              >
                <View style={{ width: 56, height: 64, borderRadius: radius.md, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' }}>
                  <Text variant="heading" style={{ color: colors.primaryText }}>{d.day}</Text>
                  <Text variant="caption" style={{ color: colors.primaryText }}>{d.month}</Text>
                </View>
                <View style={{ flex: 1, gap: 2 }}>
                  <Text variant="bodyMedium" numberOfLines={3}>{decodeEntities(item.title)}</Text>
                  <Text variant="caption" muted>{item.all_day ? t('events.allDay') : d.time}</Text>
                  {item.venue ? <Text variant="caption" muted numberOfLines={1}>{item.venue.name}</Text> : null}
                </View>
              </Pressable>
            );
          }}
        />
      )}
    </Screen>
  );
}
