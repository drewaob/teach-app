import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { login } from '@/api/auth';
import { AuthLayoutShell, authErrorMessage } from '@/components/AuthForm';
import { Button, ErrorText, Text, TextField } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing } from '@/theme';

export default function LoginScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [missing, setMissing] = useState(false);

  const submit = async () => {
    if (!username.trim() || !password) {
      setMissing(true);
      return;
    }
    setMissing(false);
    setBusy(true);
    setError(undefined);
    try {
      const session = await login(username.trim(), password);
      await useAuth.getState().setSession(session);
      await queryClient.invalidateQueries();
      router.canGoBack() ? router.dismissAll() : router.replace('/');
    } catch (e) {
      setError(authErrorMessage(e, t));
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthLayoutShell title={t('auth.login')}>
      <View style={{ gap: spacing.md }}>
        <TextField
          label={t('auth.username')}
          value={username}
          onChangeText={setUsername}
          autoCapitalize="none"
          autoCorrect={false}
          autoComplete="username"
          textContentType="username"
          error={missing && !username.trim() ? t('auth.required') : undefined}
        />
        <TextField
          label={t('auth.password')}
          value={password}
          onChangeText={setPassword}
          secureTextEntry
          autoComplete="current-password"
          textContentType="password"
          onSubmitEditing={submit}
          error={missing && !password ? t('auth.required') : undefined}
        />
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('auth.login')} variant="accent" onPress={submit} loading={busy} />
        <Button label={t('auth.forgot')} variant="link" onPress={() => router.push('/(auth)/forgot')} />
        <Button label={`${t('auth.noAccount')} ${t('auth.register')}`} variant="outline" onPress={() => router.replace('/(auth)/register')} />
      </View>
    </AuthLayoutShell>
  );
}
