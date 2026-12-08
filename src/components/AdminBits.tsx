import { useQuery } from '@tanstack/react-query';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchAdminCourses } from '@/api/admin';
import { Chip, LoadingState, Text } from '@/components/ui';
import { spacing } from '@/theme';

/** Course (+ optional enrolment year) selector used by the admin forms. */
export function CoursePicker({
  courseId, year, onChange, allowNone, noneLabel, withYear = true,
}: {
  courseId: number;
  year: number;
  onChange: (courseId: number, year: number) => void;
  allowNone?: boolean;
  noneLabel?: string;
  withYear?: boolean;
}) {
  const { t } = useTranslation();
  const q = useQuery({ queryKey: ['admin-courses'], queryFn: fetchAdminCourses });
  if (q.isPending) return <LoadingState />;
  const courses = q.data?.items ?? [];
  const current = courses.find((c) => c.id === courseId);
  return (
    <View style={{ gap: spacing.sm }}>
      <Text variant="caption" muted>{t('admin.course')}</Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
        {allowNone ? <Chip label={noneLabel ?? t('admin.everyone')} selected={courseId === 0} onPress={() => onChange(0, 0)} /> : null}
        {courses.map((c) => (
          <Chip key={c.id} label={c.title} selected={courseId === c.id} onPress={() => onChange(c.id, 0)} />
        ))}
      </View>
      {withYear && current && current.years.length ? (
        <>
          <Text variant="caption" muted>{t('admin.year')}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
            <Chip label={`${t('admin.allYears')} (${current.students})`} selected={year === 0} onPress={() => onChange(courseId, 0)} />
            {current.years.map((y) => (
              <Chip key={y.year} label={`${y.year} (${y.count})`} selected={year === y.year} onPress={() => onChange(courseId, y.year)} />
            ))}
          </View>
        </>
      ) : null}
    </View>
  );
}
