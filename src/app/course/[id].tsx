import { Ionicons } from '@expo/vector-icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/client';
import { enrollInCourse, fetchCourse } from '@/api/courses';
import type { CourseDetail, RegisterAs } from '@/api/types';
import { MediaBlocks } from '@/components/MediaBlocks';
import { HtmlContent } from '@/components/HtmlContent';
import { Button, Chip, ErrorState, ErrorText, LoadingState, Text } from '@/components/ui';
import { accessLabelKey } from '@/lib/access';
import { formatDuration } from '@/lib/format';
import { decodeEntities } from '@/lib/text';
import { useAuth } from '@/stores/auth';
import { radius, spacing, useTheme } from '@/theme';

type Tab = 'overview' | 'curriculum';

export default function CourseScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const courseId = Number(id);
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const queryClient = useQueryClient();
  const session = useAuth((s) => s.session);
  const [registerAs, setRegisterAs] = useState<RegisterAs>('student');
  const [tab, setTab] = useState<Tab>('overview');
  const [closed, setClosed] = useState<Record<number, boolean>>({});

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
  const title = decodeEntities(course.title);
  const duration = formatDuration(course.duration, i18n.language);
  const accessKey = accessLabelKey(course);
  const items = course.sections.flatMap((s) => s.items);
  const nextItem = items.find((i) => !i.completed) ?? items[0];

  const openItem = (item: { id: number; type: string }) =>
    router.push(
      item.type === 'quiz'
        ? { pathname: '/quiz/[id]', params: { id: String(item.id) } }
        : { pathname: '/lesson/[id]', params: { id: String(item.id) } },
    );

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Stack.Screen options={{ title: '' }} />
      <ScrollView contentContainerStyle={{ paddingBottom: 120 }}>
        <View>
          {course.image ? (
            <Image source={{ uri: course.image }} style={{ width: '100%', aspectRatio: 16 / 10 }} contentFit="cover" accessibilityIgnoresInvertColors />
          ) : (
            <View style={{ width: '100%', aspectRatio: 16 / 10, backgroundColor: colors.primary }} />
          )}
          <LinearGradient colors={['transparent', 'rgba(15,20,91,0.92)']} style={{ position: 'absolute', left: 0, right: 0, bottom: 0, height: '70%' }} />
          <View style={{ position: 'absolute', left: spacing.lg, right: spacing.lg, bottom: spacing.md, gap: spacing.xs }}>
            {course.categories[0] ? (
              <Text variant="caption" style={{ color: '#FFFFFF', opacity: 0.85, fontWeight: '600' }}>
                {decodeEntities(course.categories[0].name)}
              </Text>
            ) : null}
            <Text variant="title" accessibilityRole="header" style={{ color: '#FFFFFF' }}>
              {title}
            </Text>
          </View>
        </View>

        <View style={{ padding: spacing.lg, gap: spacing.lg }}>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
            {duration ? <Pill icon="time-outline" label={duration} /> : null}
            <Pill icon="layers-outline" label={t('course.lessonsShort', { count: course.lessons_count })} />
            <Pill icon="pricetag-outline" label={course.is_free ? t('common.free') : course.price_label} />
            {course.instructor ? <Pill icon="person-outline" label={decodeEntities(course.instructor.name)} /> : null}
          </View>

          {accessKey ? (
            <View style={{ gap: spacing.xs }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
                <Ionicons name="checkmark-circle" size={20} color={colors.accent} />
                <Text variant="bodyMedium">{t(accessKey)}</Text>
              </View>
              {course.can_edit ? <Text variant="caption" muted>{t('course.canEdit')}</Text> : null}
              {course.progress ? (
                <View style={{ gap: 6, marginTop: spacing.xs }}>
                  <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.border, overflow: 'hidden' }}>
                    <View style={{ width: `${course.progress.percent}%`, height: 8, backgroundColor: colors.accent }} />
                  </View>
                  <Text variant="caption" muted>
                    {t('lesson.progress', { done: course.progress.done, total: course.progress.total })}
                  </Text>
                </View>
              ) : null}
            </View>
          ) : null}

          {!accessKey && !course.can_enroll_in_app ? (
            <View style={{ padding: spacing.md, borderRadius: radius.md, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
              <Text muted>{t('course.enrollOnWebsite')}</Text>
            </View>
          ) : null}
          {!accessKey && course.can_enroll_in_app ? (
            <View style={{ gap: spacing.sm }}>
              <Text variant="caption" muted>{t('course.enrollAs')}</Text>
              <View style={{ flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' }}>
                <Chip label={t('course.asStudent')} selected={registerAs === 'student'} onPress={() => setRegisterAs('student')} />
                <Chip label={t('course.asVisitor')} selected={registerAs === 'visitor'} onPress={() => setRegisterAs('visitor')} />
              </View>
              {enroll.isError ? <ErrorText>{t('course.enrollFailed')}</ErrorText> : null}
              <Button label={session ? t('course.enroll') : t('auth.login')} variant="accent" loading={enroll.isPending} onPress={() => (session ? enroll.mutate() : router.push('/(auth)/login'))} />
            </View>
          ) : null}

          <View style={{ flexDirection: 'row', backgroundColor: colors.surface, borderRadius: radius.md, padding: 4, borderWidth: 1, borderColor: colors.border }}>
            {(['overview', 'curriculum'] as Tab[]).map((k) => (
              <Pressable
                key={k}
                accessibilityRole="tab"
                accessibilityState={{ selected: tab === k }}
                onPress={() => setTab(k)}
                style={{ flex: 1, minHeight: 44, alignItems: 'center', justifyContent: 'center', borderRadius: radius.sm, backgroundColor: tab === k ? colors.primary : 'transparent' }}
              >
                <Text variant="bodyMedium" style={{ color: tab === k ? colors.primaryText : colors.text }}>
                  {k === 'overview' ? t('course.overviewTab') : t('course.curriculumTab')}
                </Text>
              </Pressable>
            ))}
          </View>

          {tab === 'overview' ? (
            <View style={{ padding: spacing.md, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
              {course.html ? <HtmlContent html={course.html} padding={spacing.lg + spacing.md} /> : !course.resources?.length ? <Text muted>{t('course.noOverview')}</Text> : null}
              {course.intro_media?.length ? <View style={{ marginTop: spacing.md }}><MediaBlocks media={course.intro_media} /></View> : null}
              {course.resources?.length ? <View style={{ marginTop: spacing.md }}><MediaBlocks media={course.resources} /></View> : null}
            </View>
          ) : (
            <Curriculum course={course} closed={closed} onToggle={(sid) => setClosed((c) => ({ ...c, [sid]: !c[sid] }))} onOpen={openItem} />
          )}
        </View>
      </ScrollView>

      {course.can_read && nextItem ? (
        <View style={{ position: 'absolute', left: 0, right: 0, bottom: 0, padding: spacing.md, backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border }}>
          <Button label={course.progress && course.progress.done > 0 ? t('course.continue') : t('course.start')} onPress={() => openItem(nextItem)} />
        </View>
      ) : null}
    </View>
  );
}

function Pill({ icon, label }: { icon: keyof typeof Ionicons.glyphMap; label: string }) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 12, minHeight: 32, borderRadius: 16, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
      <Ionicons name={icon} size={16} color={colors.accent} />
      <Text variant="caption">{label}</Text>
    </View>
  );
}

function Curriculum({
  course,
  closed,
  onToggle,
  onOpen,
}: {
  course: CourseDetail;
  closed: Record<number, boolean>;
  onToggle: (sectionId: number) => void;
  onOpen: (item: { id: number; type: string }) => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <View style={{ gap: spacing.md }}>
      {course.sections.map((section, idx) => {
        const collapsed = !!closed[section.id];
        return (
          <View key={section.id} style={{ borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' }}>
            <Pressable
              accessibilityRole="button"
              accessibilityState={{ expanded: !collapsed }}
              onPress={() => onToggle(section.id)}
              style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, minHeight: 56 }}
            >
              <View style={{ width: 32, height: 32, borderRadius: 16, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' }}>
                <Text variant="caption" style={{ color: colors.primaryText, fontWeight: '700' }}>{idx + 1}</Text>
              </View>
              <View style={{ flex: 1 }}>
                <Text variant="bodyMedium">{decodeEntities(section.title)}</Text>
                <Text variant="caption" muted>{t('course.sectionCount', { count: section.items.length })}</Text>
              </View>
              <Ionicons name={collapsed ? 'chevron-down' : 'chevron-up'} size={20} color={colors.muted} />
            </Pressable>
            {collapsed
              ? null
              : section.items.map((item) => {
                  const open = course.can_read || item.preview;
                  return (
                    <Pressable
                      key={item.id}
                      accessibilityRole="button"
                      accessibilityState={{ disabled: !open }}
                      disabled={!open}
                      onPress={() => onOpen(item)}
                      style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingHorizontal: spacing.md, minHeight: 52, borderTopWidth: 1, borderTopColor: colors.border, opacity: open ? 1 : 0.55 }}
                    >
                      <Ionicons
                        name={item.completed ? 'checkmark-circle' : item.type === 'quiz' ? 'help-circle-outline' : 'play-circle-outline'}
                        size={24}
                        color={item.completed ? colors.accent : colors.muted}
                      />
                      <Text style={{ flex: 1 }} numberOfLines={3}>{decodeEntities(item.title)}</Text>
                      {item.preview && !course.can_read ? <Text variant="caption" style={{ color: colors.accent }}>{t('course.preview')}</Text> : null}
                      {!open ? <Ionicons name="lock-closed-outline" size={18} color={colors.muted} /> : null}
                    </Pressable>
                  );
                })}
          </View>
        );
      })}
    </View>
  );
}
