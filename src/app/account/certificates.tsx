import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { Stack, useRouter } from 'expo-router';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchCertificates } from '@/api/profile';
import { Button, ErrorState, LoadingState, Text } from '@/components/ui';
import { decodeEntities } from '@/lib/text';
import { radius, spacing, useTheme } from '@/theme';

export default function CertificatesScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const q = useQuery({ queryKey: ['certificates'], queryFn: fetchCertificates });
  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('account.certificates') }} />
      {q.data.items.length === 0 ? <Text muted>{t('account.noCertificates')}</Text> : null}
      {q.data.items.map((c) => (
        <View key={c.course_id} style={{ padding: spacing.md, gap: spacing.sm, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
          <View style={{ flexDirection: 'row', gap: spacing.md, alignItems: 'center' }}>
            <Ionicons name="ribbon" size={28} color={colors.accent} />
            <Text variant="bodyMedium" style={{ flex: 1 }}>{decodeEntities(c.title)}</Text>
          </View>
          {c.url ? (
            <Button label={t('account.openCertificate')} variant="outline" onPress={() => router.push({ pathname: '/viewer', params: { url: c.url!, kind: 'pdf' } })} />
          ) : (
            <Text variant="caption" muted>{t('account.certificateOnSite')}</Text>
          )}
        </View>
      ))}
    </ScrollView>
  );
}
