import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { ScrollView, useWindowDimensions, View } from 'react-native';
import RenderHtml from 'react-native-render-html';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/client';
import { completeLesson, fetchLesson } from '@/api/lessons';
import { Button, ErrorState, ErrorText, LoadingState, Text } from '@/components/ui';
import { MediaBlocks } from '@/components/MediaBlocks';
import { fonts, spacing, useTheme } from '@/theme';

export default function LessonScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const lessonId = Number(id);
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const { width } = useWindowDimensions();
  const router = useRouter();
  const queryClient = useQueryClient();

  const query = useQuery({ queryKey: ['lesson', lessonId, i18n.language], queryFn: () => fetchLesson(lessonId) });
  const done = useMutation({
    mutationFn: () => completeLesson(lessonId),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['lesson', lessonId] });
      void queryClient.invalidateQueries({ queryKey: ['course'] });
      void queryClient.invalidateQueries({ queryKey: ['my-courses'] });
    },
  });

  if (query.isLoading) return <LoadingState />;
  if (query.error instanceof ApiError && query.error.status === 403) {
    return (
      <View style={{ flex: 1, padding: spacing.lg, justifyContent: 'center', gap: spacing.md, backgroundColor: colors.bg }}>
        <Stack.Screen options={{ title: '' }} />
        <Text variant="heading" style={{ textAlign: 'center' }}>
          {t('lesson.locked')}
        </Text>
      </View>
    );
  }
  if (query.error || !query.data) return <ErrorState onRetry={() => query.refetch()} />;
  const lesson = query.data;
  const go = (ref: { id: number; type: string }) =>
    router.replace(ref.type === 'quiz' ? { pathname: '/quiz/[id]', params: { id: String(ref.id) } } : { pathname: '/lesson/[id]', params: { id: String(ref.id) } });

  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.lg }}>
      <Stack.Screen options={{ title: lesson.title }} />
      <Text variant="title" accessibilityRole="header">
        {lesson.title}
      </Text>
      <MediaBlocks media={lesson.media} />
      {lesson.html ? (
        <RenderHtml
          contentWidth={width - spacing.lg * 2}
          source={{ html: lesson.html }}
          baseStyle={{ color: colors.text, fontFamily: fonts.body, fontSize: 16, lineHeight: 25 }}
          tagsStyles={{ a: { color: colors.link } }}
          enableExperimentalMarginCollapsing
        />
      ) : null}
      {lesson.can_complete ? (
        <Button
          label={lesson.completed ? t('lesson.completed') : t('lesson.complete')}
          disabled={lesson.completed}
          loading={done.isPending}
          onPress={() => done.mutate()}
        />
      ) : null}
      {done.error ? <ErrorText>{t('lesson.completeFailed')}</ErrorText> : null}
      <View style={{ flexDirection: 'row', gap: spacing.sm }}>
        <View style={{ flex: 1 }}>
          {lesson.prev ? <Button label={t('lesson.previous')} variant="outline" onPress={() => go(lesson.prev!)} /> : null}
        </View>
        <View style={{ flex: 1 }}>
          {lesson.next ? <Button label={t('lesson.next')} onPress={() => go(lesson.next!)} /> : null}
        </View>
      </View>
    </ScrollView>
  );
}
