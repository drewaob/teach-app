import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import Storage from 'expo-sqlite/kv-store';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { logout } from '@/api/auth';
import { Button, Card, Chip, Screen, Text } from '@/components/ui';
import { LANGUAGES, setLanguage, type Lang } from '@/i18n';
import { useAuth } from '@/stores/auth';
import { spacing } from '@/theme';

export default function ProfileScreen() {
  const { t, i18n } = useTranslation();
  const router = useRouter();
  const queryClient = useQueryClient();
  const session = useAuth((s) => s.session);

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
          <Card style={{ padding: spacing.md, gap: spacing.xs }}>
            <Text variant="heading">{session.user.name}</Text>
            <Text muted>{session.user.email}</Text>
            <Text variant="caption" muted>
              {t('profile.role')}: {t(`roles.${session.user.role}`)}
            </Text>
            <Text variant="caption" muted>
              {t(`profile.permissions.${session.user.role}`)}
            </Text>
          </Card>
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

        {session ? <Button label={t('auth.logout')} variant="outline" onPress={onLogout} /> : null}
      </ScrollView>
    </Screen>
  );
}
