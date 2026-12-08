import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import Storage from 'expo-sqlite/kv-store';
import { Ionicons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { logout } from '@/api/auth';
import { Button, Chip, Screen, Text } from '@/components/ui';
import { LANGUAGES, setLanguage, type Lang } from '@/i18n';
import { useAuth } from '@/stores/auth';
import { radius, spacing, useTheme } from '@/theme';

export default function ProfileScreen() {
  const { t, i18n } = useTranslation();
  const router = useRouter();
  const queryClient = useQueryClient();
  const session = useAuth((s) => s.session);
  const { colors } = useTheme();

  const onLogout = async () => {
    if (session) await logout(session.refreshToken).catch(() => {});
    await useAuth.getState().clear();
    queryClient.clear(); // never keep another account's data around
    await Storage.removeItem('teach.query-cache'); // ...including the offline copy on disk
  };

  return (
    <Screen>
      <ScrollView contentContainerStyle={{ padding: spacing.md, gap: spacing.lg }}>
        <Text variant="title">{t('profile.title')}</Text>

        {session ? (
          <View style={{ gap: spacing.md }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md }}>
              {session.user.avatar ? <Image source={{ uri: session.user.avatar }} style={{ width: 72, height: 72, borderRadius: 36 }} accessibilityIgnoresInvertColors /> : null}
              <View style={{ flex: 1 }}>
                <Text variant="heading">{session.user.name}</Text>
                <Text muted>{session.user.email}</Text>
                <Text variant="caption" style={{ color: colors.accent }}>{t(`roles.${session.user.role}`)}</Text>
              </View>
            </View>
            <View style={{ borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' }}>
              {([
                ...(session.user.role === 'administrator' ? [['construct-outline', 'admin.open', '/admin'] as const] : []),
                ['person-outline', 'account.editProfile', '/account/edit'],
                ['book-outline', 'account.myCourses', '/(tabs)/my-courses'],
                ['stats-chart-outline', 'account.grades', '/account/grades'],
                ['ribbon-outline', 'account.certificates', '/account/certificates'],
                ['notifications-outline', 'notif.title', '/notifications'],
                ['key-outline', 'account.changePassword', '/account/password'],
              ] as const).map(([icon, key, href], i) => (
                <Pressable
                  key={key}
                  accessibilityRole="button"
                  onPress={() => router.push(href)}
                  style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 52, paddingHorizontal: spacing.md, borderTopWidth: i ? 1 : 0, borderTopColor: colors.border }}
                >
                  <Ionicons name={icon} size={22} color={colors.accent} />
                  <Text style={{ flex: 1 }}>{t(key)}</Text>
                  <Ionicons name="chevron-forward" size={18} color={colors.muted} />
                </Pressable>
              ))}
            </View>
          </View>
        ) : (
          <View style={{ gap: spacing.sm }}>
            <Button label={t('auth.login')} onPress={() => router.push('/(auth)/login')} />
            <Button label={t('auth.register')} variant="outline" onPress={() => router.push('/(auth)/register')} />
          </View>
        )}

        <View style={{ gap: spacing.sm }}>
          <Text variant="heading">{t('profile.language')}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
            {LANGUAGES.map((l: Lang) => (
              <Chip key={l} label={t(`languages.${l}`)} selected={i18n.language === l} onPress={() => setLanguage(l)} />
            ))}
          </View>
          <Text variant="caption" muted>
            {t('profile.restartNote')}
          </Text>
        </View>

        {session ? (
          <View style={{ gap: spacing.sm }}>
            <Button label={t('auth.logout')} variant="outline" onPress={onLogout} />
            <Button label={t('account.deleteAccount')} variant="link" onPress={() => router.push('/account/delete')} />
          </View>
        ) : null}
      </ScrollView>
    </Screen>
  );
}
