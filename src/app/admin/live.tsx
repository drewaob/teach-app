import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Alert, FlatList, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { deleteLive, fetchAdminLive } from '@/api/admin';
import { Button, ErrorState, LoadingState, Screen, Text } from '@/components/ui';
import { radius, spacing, useTheme } from '@/theme';

export default function AdminLive() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['admin-live'], queryFn: fetchAdminLive });
  const del = useMutation({
    mutationFn: deleteLive,
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['admin-live'] });
      void qc.invalidateQueries({ queryKey: ['live'] });
    },
  });
  if (q.isPending) return <LoadingState />;
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />;
  return (
    <Screen>
      <FlatList
        data={q.data.items}
        keyExtractor={(i) => String(i.id)}
        contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
        ListHeaderComponent={<Button label={t('admin.liveNew')} variant="accent" onPress={() => router.push('/admin/live-edit')} />}
        ListEmptyComponent={<Text muted style={{ textAlign: 'center', marginTop: spacing.lg }}>{t('admin.liveEmpty')}</Text>}
        renderItem={({ item }) => (
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/admin/live-edit', params: { id: String(item.id) } })}
            onLongPress={() => Alert.alert(t('admin.delete'), item.title, [{ text: t('common.cancel'), style: 'cancel' }, { text: t('admin.delete'), style: 'destructive', onPress: () => del.mutate(item.id) }])}
            style={{ padding: spacing.md, gap: 2, minHeight: 64, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}
          >
            <Text variant="bodyMedium">{item.title}</Text>
            <Text variant="caption" muted>{[item.course ?? t('admin.everyone'), item.start.replace('T', ' '), item.weekly ? t('admin.weekly') : null].filter(Boolean).join(' · ')}</Text>
          </Pressable>
        )}
        ListFooterComponent={<View style={{ height: spacing.md }} />}
      />
    </Screen>
  );
}
