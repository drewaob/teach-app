import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchLibrary, fetchLibraryFilters } from '@/api/library';
import { Chip, ErrorState, LoadingState, Screen, Text, TextField } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';

function useDebounced<T>(value: T, ms: number): T {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), ms);
    return () => clearTimeout(id);
  }, [value, ms]);
  return v;
}

export default function LibraryScreen() {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const [search, setSearch] = useState('');
  const [type, setType] = useState<number | undefined>();
  const [shelf, setShelf] = useState<number | undefined>();
  const [language, setLanguage] = useState<number | undefined>();
  const debounced = useDebounced(search.trim(), 400);

  const filters = useQuery({ queryKey: ['library-filters'], queryFn: fetchLibraryFilters, staleTime: 3600_000 });
  const list = useInfiniteQuery({
    queryKey: ['library', debounced, type, shelf, language],
    queryFn: ({ pageParam }) => fetchLibrary({ search: debounced, type, shelf, language, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last, all) => (all.length < last.pages ? all.length + 1 : undefined),
  });
  const items = useMemo(() => list.data?.pages.flatMap((p) => p.items) ?? [], [list.data]);
  const asList = <T,>(v: T[] | undefined): T[] => (Array.isArray(v) ? v : []);
  const topShelves = asList(filters.data?.shelves).filter((s) => s.parent === 0);

  return (
    <Screen>
      <View style={{ padding: spacing.md, gap: spacing.md }}>
        <Text variant="title">{t('library.title')}</Text>
        <TextField label={t('common.search')} placeholder={t('library.searchPlaceholder')} value={search} onChangeText={setSearch} returnKeyType="search" autoCorrect={false} />
      </View>
      <ScrollView horizontal style={{ flexGrow: 0, flexShrink: 0 }} showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: spacing.md, gap: spacing.sm }}>
        <Chip label={t('library.allTypes')} selected={type === undefined} onPress={() => setType(undefined)} />
        {asList(filters.data?.types).map((x) => (
          <Chip key={x.id} label={x.name} selected={type === x.id} onPress={() => setType(x.id)} />
        ))}
      </ScrollView>
      <ScrollView horizontal style={{ flexGrow: 0, flexShrink: 0 }} showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: spacing.md, paddingVertical: spacing.sm, gap: spacing.sm }}>
        <Chip label={t('library.allShelves')} selected={shelf === undefined} onPress={() => setShelf(undefined)} />
        {topShelves.map((x) => (
          <Chip key={x.id} label={x.name} selected={shelf === x.id} onPress={() => setShelf(x.id)} />
        ))}
      </ScrollView>
      <ScrollView horizontal style={{ flexGrow: 0, flexShrink: 0 }} showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: spacing.sm, gap: spacing.sm }}>
        <Chip label={t('library.language')} selected={language === undefined} onPress={() => setLanguage(undefined)} />
        {asList(filters.data?.languages).map((x) => (
          <Chip key={x.id} label={x.name} selected={language === x.id} onPress={() => setLanguage(x.id)} />
        ))}
      </ScrollView>
      {list.isPending ? (
        <LoadingState />
      ) : list.isError && items.length === 0 ? (
        <ErrorState onRetry={() => list.refetch()} />
      ) : (
        <FlatList
          data={items}
          keyExtractor={(i) => String(i.id)}
          contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
          ListEmptyComponent={<Text muted style={{ textAlign: 'center' }}>{t('library.empty')}</Text>}
          onEndReached={() => list.hasNextPage && !list.isFetchingNextPage && list.fetchNextPage()}
          onEndReachedThreshold={0.5}
          renderItem={({ item }) => (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push({ pathname: '/library/[id]', params: { id: String(item.id) } })}
              style={{ flexDirection: 'row', gap: spacing.md, padding: spacing.md, minHeight: 72, alignItems: 'center', borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}
            >
              {item.image ? <Image source={{ uri: item.image }} style={{ width: 48, height: 64, borderRadius: 6 }} contentFit="cover" accessibilityIgnoresInvertColors /> : null}
              <View style={{ flex: 1, gap: 2 }}>
                <Text variant="bodyMedium" numberOfLines={3}>{decodeEntities(item.title)}</Text>
                {item.authors.length ? <Text variant="caption" muted numberOfLines={1}>{item.authors.join(', ')}</Text> : null}
                <Text variant="caption" style={{ color: colors.accent }}>{[item.type, item.language].filter(Boolean).join(' · ')}</Text>
              </View>
            </Pressable>
          )}
        />
      )}
    </Screen>
  );
}
