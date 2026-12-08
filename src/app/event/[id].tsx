import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchEvent } from '@/api/library';
import { HtmlContent } from '@/components/HtmlContent';
import { Button, ErrorState, LoadingState, Text } from '@/components/ui';
import { eventDateParts } from '@/lib/format';
import { decodeEntities } from '@/lib/text';
import { spacing, useTheme } from '@/theme';

export default function EventScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const q = useQuery({ queryKey: ['event', Number(id)], queryFn: () => fetchEvent(Number(id)) });
  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  const e = q.data;
  const s = eventDateParts(e.start, i18n.language);
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ paddingBottom: spacing.xl }}>
      <Stack.Screen options={{ title: '' }} />
      {e.image ? <Image source={{ uri: e.image }} style={{ width: '100%', aspectRatio: 16 / 9 }} contentFit="cover" accessibilityIgnoresInvertColors /> : null}
      <View style={{ padding: spacing.lg, gap: spacing.md }}>
        <Text variant="title" accessibilityRole="header">{decodeEntities(e.title)}</Text>
        <View style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center' }}>
          <Ionicons name="calendar-outline" size={20} color={colors.accent} />
          <Text>{s.full}{e.all_day ? ` · ${t('events.allDay')}` : ''}</Text>
        </View>
        {e.venue ? (
          <View style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'flex-start' }}>
            <Ionicons name="location-outline" size={20} color={colors.accent} />
            <View style={{ flex: 1 }}>
              <Text variant="bodyMedium">{decodeEntities(e.venue.name)}</Text>
              {e.venue.address ? <Text muted>{e.venue.address}</Text> : null}
            </View>
          </View>
        ) : null}
        {e.html ? <HtmlContent html={e.html} /> : null}
        {e.url ? <Button label={t('events.moreInfo')} variant="outline" onPress={() => router.push({ pathname: '/viewer', params: { url: e.url!, kind: 'web' } })} /> : null}
      </View>
    </ScrollView>
  );
}
