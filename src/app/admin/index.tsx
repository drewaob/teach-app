import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Screen, Text } from '@/components/ui';
import { radius, spacing, useTheme } from '@/theme';

export default function AdminHome() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const items = [
    ['videocam-outline', 'admin.live', 'admin.liveHint', '/admin/live'],
    ['calendar-outline', 'admin.event', 'admin.eventHint', '/admin/event'],
    ['megaphone-outline', 'admin.announce', 'admin.announceHint', '/admin/announce'],
    ['people-outline', 'admin.group', 'admin.groupHint', '/admin/group'],
  ] as const;
  return (
    <Screen>
      <ScrollView contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}>
        {items.map(([icon, title, hint, href]) => (
          <Pressable
            key={href}
            accessibilityRole="button"
            onPress={() => router.push(href)}
            style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, minHeight: 72, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}
          >
            <Ionicons name={icon} size={26} color={colors.accent} />
            <View style={{ flex: 1 }}>
              <Text variant="bodyMedium">{t(title)}</Text>
              <Text variant="caption" muted>{t(hint)}</Text>
            </View>
            <Ionicons name="chevron-forward" size={18} color={colors.muted} />
          </Pressable>
        ))}
      </ScrollView>
    </Screen>
  );
}
