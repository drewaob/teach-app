import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams } from 'expo-router';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchLibraryItem } from '@/api/library';
import { HtmlContent } from '@/components/HtmlContent';
import { MediaBlocks } from '@/components/MediaBlocks';
import { ErrorState, LoadingState, Text } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { spacing, useTheme } from '@/theme';

export default function LibraryItemScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t } = useTranslation();
  const { colors } = useTheme();
  const q = useQuery({ queryKey: ['library-item', Number(id)], queryFn: () => fetchLibraryItem(Number(id)) });
  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  const item = q.data;
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.lg }}>
      <Stack.Screen options={{ title: '' }} />
      <View style={{ flexDirection: 'row', gap: spacing.md }}>
        {item.image ? <Image source={{ uri: item.image }} style={{ width: 96, height: 128, borderRadius: 8 }} contentFit="cover" accessibilityIgnoresInvertColors /> : null}
        <View style={{ flex: 1, gap: spacing.xs }}>
          <Text variant="title" accessibilityRole="header">{decodeEntities(item.title)}</Text>
          {item.authors.length ? <Text muted>{t('library.by', { authors: item.authors.join(', ') })}</Text> : null}
          <Text variant="caption" style={{ color: colors.accent }}>{[item.type, item.language, item.shelf].filter(Boolean).join(' · ')}</Text>
        </View>
      </View>
      {item.html ? <HtmlContent html={item.html} /> : null}
      <Text variant="heading">{t('library.files')}</Text>
      {item.media.length ? <MediaBlocks media={item.media} /> : <Text muted>{t('library.noFiles')}</Text>}
    </ScrollView>
  );
}
