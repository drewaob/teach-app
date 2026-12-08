import { Stack } from 'expo-router';

import { useTheme } from '@/theme';

export default function AccountLayout() {
  const { colors } = useTheme();
  return <Stack screenOptions={{ headerTintColor: colors.primary, headerStyle: { backgroundColor: colors.surface }, headerTitleStyle: { color: colors.text } }} />;
}
