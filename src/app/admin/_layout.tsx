import { Stack } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { useTheme } from '@/theme';

export default function AdminLayout() {
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <Stack screenOptions={{ headerTintColor: colors.primary, headerStyle: { backgroundColor: colors.surface }, headerTitleStyle: { color: colors.text } }}>
      <Stack.Screen name="index" options={{ title: t('admin.title') }} />
      <Stack.Screen name="live" options={{ title: t('admin.live') }} />
      <Stack.Screen name="live-edit" options={{ title: t('admin.liveEdit') }} />
      <Stack.Screen name="event" options={{ title: t('admin.event') }} />
      <Stack.Screen name="announce" options={{ title: t('admin.announce') }} />
      <Stack.Screen name="group" options={{ title: t('admin.group') }} />
    </Stack>
  );
}
