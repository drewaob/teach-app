import { Image } from 'expo-image';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import type { CourseSummary } from '@/api/types';
import { accessLabelKey } from '@/lib/access';
import { formatDuration } from '@/lib/format';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';
import { Card, Text } from './ui';

export function CourseCard({ course, onPress }: { course: CourseSummary; onPress: () => void }) {
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const duration = formatDuration(course.duration, i18n.language);
  const price = course.is_free ? t('common.free') : course.price_label;
  const accessKey = accessLabelKey(course);
  const badge = accessKey ? t(accessKey) : price;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${decodeEntities(course.title)}. ${badge}`}
      onPress={onPress}
      style={({ pressed }) => ({ opacity: pressed ? 0.9 : 1 })}
    >
      <Card style={{ overflow: 'hidden' }}>
        {course.image ? (
          <Image
            source={{ uri: course.image }}
            style={{ width: '100%', aspectRatio: 16 / 9, backgroundColor: colors.border }}
            contentFit="cover"
            accessibilityIgnoresInvertColors
          />
        ) : null}
        <View style={{ padding: spacing.md, gap: spacing.sm }}>
          {course.categories[0] ? (
            <Text variant="caption" style={{ color: colors.accent, fontWeight: '600' }}>
              {decodeEntities(course.categories[0].name)}
            </Text>
          ) : null}
          <Text variant="heading">{decodeEntities(course.title)}</Text>
          {course.instructor ? (
            <Text variant="caption" muted>
              {course.instructor.name}
            </Text>
          ) : null}
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Text variant="caption" muted>
              {duration}
            </Text>
            <View
              style={{
                backgroundColor: accessKey ? colors.primary : colors.bg,
                borderRadius: radius.sm,
                paddingHorizontal: spacing.sm,
                paddingVertical: spacing.xs,
              }}
            >
              <Text
                variant="caption"
                style={{ color: accessKey ? colors.primaryText : colors.text, fontWeight: '600' }}
              >
                {badge}
              </Text>
            </View>
          </View>
        </View>
      </Card>
    </Pressable>
  );
}
