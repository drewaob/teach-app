import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { FlatList, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchCategories, fetchCourses } from '@/api/courses';
import { CourseCard } from '@/components/CourseCard';
import { Chip, ErrorState, LoadingState, Screen, Text, TextField } from '@/components/ui';
import { spacing } from '@/theme';

function useDebounced<T>(value: T, ms: number): T {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), ms);
    return () => clearTimeout(id);
  }, [value, ms]);
  return v;
}

export default function CatalogScreen() {
  const { t, i18n } = useTranslation();
  const router = useRouter();
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState<number | undefined>();
  const debounced = useDebounced(search.trim(), 400);
  const lang = i18n.language;

  const categories = useQuery({ queryKey: ['categories', lang], queryFn: fetchCategories });
  const courses = useInfiniteQuery({
    queryKey: ['courses', lang, category, debounced],
    queryFn: ({ pageParam }) => fetchCourses({ category, search: debounced, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last, all) => (all.length < last.pages ? all.length + 1 : undefined),
  });

  const items = useMemo(() => courses.data?.pages.flatMap((p) => p.items) ?? [], [courses.data]);

  return (
    <Screen>
      <View style={{ padding: spacing.md, gap: spacing.md }}>
        <Text variant="title">{t('catalog.title')}</Text>
        <TextField
          label={t('common.search')}
          placeholder={t('catalog.searchPlaceholder')}
          value={search}
          onChangeText={setSearch}
          returnKeyType="search"
          autoCorrect={false}
        />
      </View>
      <View>
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={{ paddingHorizontal: spacing.md, gap: spacing.sm }}
          accessibilityLabel={t('catalog.category')}
        >
          <Chip label={t('catalog.allCategories')} selected={category === undefined} onPress={() => setCategory(undefined)} />
          {(categories.data ?? []).map((c) => (
            <Chip key={c.id} label={c.name} selected={category === c.id} onPress={() => setCategory(c.id)} />
          ))}
        </ScrollView>
      </View>
      {courses.isPending ? (
        <LoadingState />
      ) : courses.isError && items.length === 0 ? (
        <ErrorState onRetry={() => courses.refetch()} />
      ) : (
        <FlatList
          data={items}
          keyExtractor={(c) => String(c.id)}
          contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}
          renderItem={({ item }) => (
            <CourseCard course={item} onPress={() => router.push({ pathname: '/course/[id]', params: { id: String(item.id) } })} />
          )}
          ListEmptyComponent={<Text muted style={{ textAlign: 'center' }}>{t('catalog.empty')}</Text>}
          onEndReached={() => courses.hasNextPage && !courses.isFetchingNextPage && courses.fetchNextPage()}
          onEndReachedThreshold={0.5}
          refreshing={courses.isRefetching && !courses.isFetchingNextPage}
          onRefresh={() => courses.refetch()}
        />
      )}
    </Screen>
  );
}
