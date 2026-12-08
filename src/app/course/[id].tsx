import { Ionicons } from '@expo/vector-icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, useWindowDimensions, View } from 'react-native';
import RenderHtml from 'react-native-render-html';
import { useTranslation } from 'react-i18next';

import { enrollInCourse, fetchCourse } from '@/api/courses';
import type { RegisterAs } from '@/api/types';
import { Button, Card, Chip, ErrorState, ErrorText, LoadingState, Text } from '@/components/ui';
import { ApiError } from '@/api/client';
import { accessLabelKey } from '@/lib/access';
import { formatDuration } from '@/lib/format';
import { useAuth } from '@/stores/auth';
import { fonts, spacing, useTheme } from '@/theme';

export default function CourseScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const courseId = Number(id);
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const queryClient = useQueryClient();
  const session = useAuth((s) => s.session);
  const [registerAs, setRegisterAs] = useState<RegisterAs>('student');

  const query = useQuery({
    queryKey: ['course', courseId, i18n.language, session?.user.id ?? 0],
    queryFn: () => fetchCourse(courseId),
    enabled: Number.isFinite(courseId),
  });

  const enroll = useMutation({
    mutationFn: () => enrollInCourse(courseId, registerAs),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['course', courseId] }),
  });

  if (query.isPending) return <LoadingState />;
  if (query.isError || !query.data) {
    const notFound = query.error instanceof ApiError && query.error.status === 404;
    return <ErrorState message={notFound ? t('course.notFound') : undefined} onRetry={() => query.refetch()} />;
  }
  const course = query.data;
  const duration = formatDuration(course.duration, i18n.language);

  return (
    <ScrollView contentContainerStyle={{ paddingBottom: spacing.xl }}>
      <Stack.Screen options={{ title: course.title }} />
      {course.image ? (
        <Image
          source={{ uri: course.image }}
          style={{ width: '100%', aspectRatio: 16 / 9, backgroundColor: colors.border }}
          contentFit="cover"
          accessibilityIgnoresInvertColors
        />
      ) : null}

      <View style={{ padding: spacing.md, gap: spacing.md }}>
        <Text variant="title" accessibilityRole="header">
          {course.title}
        </Text>

        <Card style={{ padding: spacing.md, gap: spacing.sm }}>
          {course.instructor ? (
            <Row label={t('course.instructor')} value={course.instructor.name} />
          ) : null}
          {duration ? <Row label={t('course.duration')} value={duration} /> : null}
          <Row label={t('course.price')} value={course.is_free ? t('common.free') : course.price_label} />
          {course.categories[0] ? <Row label={t('catalog.category')} value={course.categories[0].name} /> : null}
        </Card>

        <EnrollBlock
          accessKey={accessLabelKey(course)}
          canEdit={course.can_edit}
          canEnrollInApp={course.can_enroll_in_app}
          loggedIn={!!session}
          registerAs={registerAs}
          onChangeAs={setRegisterAs}
          busy={enroll.isPending}
          failed={enroll.isError}
          onEnroll={() => (session ? enroll.mutate() : router.push('/(auth)/login'))}
        />

        {course.html ? (
          <View style={{ gap: spacing.sm }}>
            <Text variant="heading" accessibilityRole="header">
              {t('course.overview')}
            </Text>
            <RenderHtml
              contentWidth={width - spacing.md * 2}
              source={{ html: course.html }}
              baseStyle={{ color: colors.text, fontFamily: fonts.body, fontSize: 16, lineHeight: 25 }}
              tagsStyles={{ a: { color: colors.link }, h2: { fontFamily: fonts.headingMedium }, h3: { fontFamily: fonts.headingMedium } }}
              enableExperimentalMarginCollapsing
            />
          </View>
        ) : null}

        {course.progress ? (
          <Text muted>{t('lesson.progress', { done: course.progress.done, total: course.progress.total })}</Text>
        ) : null}
        <View style={{ gap: spacing.sm }}>
          <Text variant="heading" accessibilityRole="header">
            {t('course.curriculum')} · {t('course.lessons', { count: course.lessons_count })}
          </Text>
          {course.sections.map((section) => (
            <Card key={section.id} style={{ padding: spacing.md, gap: spacing.sm }}>
              <Text variant="bodyMedium">{section.title}</Text>
              {section.items.map((item) => {
                const open = course.can_read || item.preview;
                return (
                  <Pressable
                    key={item.id}
                    accessibilityRole="button"
                    accessibilityState={{ disabled: !open }}
                    disabled={!open}
                    onPress={() =>
                      router.push(
                        item.type === 'quiz'
                          ? { pathname: '/quiz/[id]', params: { id: String(item.id) } }
                          : { pathname: '/lesson/[id]', params: { id: String(item.id) } },
                      )
                    }
                    style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 44, opacity: open ? 1 : 0.6 }}
                  >
                    <Ionicons
                      name={item.completed ? 'checkmark-circle' : item.type === 'quiz' ? 'help-circle-outline' : 'document-text-outline'}
                      size={22}
                      color={item.completed ? colors.accent : colors.muted}
                    />
                    <Text style={{ flex: 1 }}>{item.title}</Text>
                    {item.preview && !course.can_read ? (
                      <Text variant="caption" style={{ color: colors.accent }}>
                        {t('course.preview')}
                      </Text>
                    ) : null}
                    {!open ? <Ionicons name="lock-closed-outline" size={18} color={colors.muted} /> : null}
                  </Pressable>
                );
              })}
            </Card>
          ))}
        </View>
      </View>
    </ScrollView>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.md }}>
      <Text muted>{label}</Text>
      <Text variant="bodyMedium" style={{ flexShrink: 1, textAlign: 'right' }}>
        {value}
      </Text>
    </View>
  );
}

function EnrollBlock(props: {
  accessKey: string | null;
  canEdit: boolean;
  canEnrollInApp: boolean;
  loggedIn: boolean;
  registerAs: RegisterAs;
  onChangeAs: (v: RegisterAs) => void;
  busy: boolean;
  failed: boolean;
  onEnroll: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  if (props.accessKey) {
    // The user can already open this course (enrolled, or by role): no enrollment prompt.
    return (
      <View style={{ gap: spacing.xs }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
          <Ionicons name="checkmark-circle" size={22} color={colors.primary} />
          <Text variant="bodyMedium">{t(props.accessKey)}</Text>
        </View>
        {props.canEdit ? <Text variant="caption" muted>{t('course.canEdit')}</Text> : null}
      </View>
    );
  }
  if (!props.canEnrollInApp) {
    // Paid course not purchased on the website: neutral mention, no link, no payment (store rules).
    return (
      <Card style={{ padding: spacing.md }}>
        <Text muted>{t('course.enrollOnWebsite')}</Text>
      </Card>
    );
  }
  return (
    <View style={{ gap: spacing.sm }}>
      <Text variant="caption" muted>
        {t('course.enrollAs')}
      </Text>
      <View style={{ flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' }}>
        <Chip label={t('course.asStudent')} selected={props.registerAs === 'student'} onPress={() => props.onChangeAs('student')} />
        <Chip label={t('course.asVisitor')} selected={props.registerAs === 'visitor'} onPress={() => props.onChangeAs('visitor')} />
      </View>
      {props.failed ? <ErrorText>{t('course.enrollFailed')}</ErrorText> : null}
      <Button label={props.loggedIn ? t('course.enroll') : t('auth.login')} variant="accent" onPress={props.onEnroll} loading={props.busy} />
    </View>
  );
}
