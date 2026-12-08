import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/client';
import { Button, Screen, Text } from '@/components/ui';
import { spacing } from '@/theme';

/** Maps an API failure to a translated, user-facing message. */
export function authErrorMessage(err: unknown, t: (key: string) => string): string {
  if (err instanceof ApiError) {
    if (err.code === 'pending_approval') return t('auth.pending');
    if (err.code === 'rejected') return t('auth.rejected');
    if (err.code === 'username_exists') return t('apply.usernameTaken');
    if (err.status === 429) return t('auth.tooMany');
    if (err.status === 401 || err.status === 403) {
      return err.code === 'registration_disabled' ? t('auth.registerDisabled') : t('auth.invalid');
    }
    if (err.code === 'email_exists') return t('auth.emailTaken');
    if (err.code === 'weak_password') return t('auth.weakPassword');
    if (err.code === 'registration_disabled') return t('auth.registerDisabled');
  }
  return t('common.error');
}

export function AuthLayoutShell({ title, children }: { title: string; children: ReactNode }) {
  const { t } = useTranslation();
  const router = useRouter();
  return (
    <Screen edges={['top', 'bottom', 'left', 'right']}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{ padding: spacing.lg, gap: spacing.lg, flexGrow: 1, justifyContent: 'center' }}
        >
          <View style={{ alignItems: 'center', gap: spacing.sm }}>
            <Image
              source={require('../../assets/images/icon.png')}
              style={{ width: 96, height: 96, borderRadius: 20 }}
              accessibilityIgnoresInvertColors
            />
            <Text variant="caption" muted style={{ textAlign: 'center' }}>
              {t('app.tagline')}
            </Text>
          </View>
          <Text variant="title">{title}</Text>
          {children}
          <Button label={t('common.back')} variant="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} />
        </ScrollView>
      </KeyboardAvoidingView>
    </Screen>
  );
}
