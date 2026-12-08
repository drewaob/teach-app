import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { FlatList, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchMyCourses } from '@/api/courses';
import { CourseCard } from '@/components/CourseCard';
import { Button, ErrorState, LoadingState, Screen, Text } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing } from '@/theme';

export default function MyCoursesScreen() {
  const { t, i18n } = useTranslation();
  const router = useRouter();
  const session = useAuth((s) => s.session);
  const query = useQuery({
    queryKey: ['my-courses', i18n.language, session?.user.id ?? 0],
    queryFn: () => fetchMyCourses(),
    enabled: !!session,
  });

  if (!session) {
    return (
      <Screen>
        <View style={{ padding: spacing.lg, gap: spacing.md }}>
          <Text variant="title">{t('myCourses.title')}</Text>
          <Text muted>{t('myCourses.loginPrompt')}</Text>
          <Button label={t('auth.login')} onPress={() => router.push('/(auth)/login')} />
        </View>
      </Screen>
    );
  }
  return (
    <Screen>
      <View style={{ padding: spacing.md }}>
        <Text variant="title">{t('myCourses.title')}</Text>
      </View>
      {query.isPending ? (
        <LoadingState />
      ) : query.isError && !query.data ? (
        <ErrorState onRetry={() => query.refetch()} />
      ) : (
        <FlatList
          data={query.data?.items ?? []}
          keyExtractor={(c) => String(c.id)}
          contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}
          renderItem={({ item }) => (
            <CourseCard course={item} onPress={() => router.push({ pathname: '/course/[id]', params: { id: String(item.id) } })} />
          )}
          ListEmptyComponent={<Text muted style={{ textAlign: 'center' }}>{t('myCourses.empty')}</Text>}
          refreshing={query.isRefetching}
          onRefresh={() => query.refetch()}
        />
      )}
    </Screen>
  );
}
