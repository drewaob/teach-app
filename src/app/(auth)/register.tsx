import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { register } from '@/api/auth';
import { AuthLayoutShell, authErrorMessage } from '@/components/AuthForm';
import { Button, ErrorText, Text, TextField } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing } from '@/theme';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default function RegisterScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [submitted, setSubmitted] = useState(false);

  const nameErr = submitted && !name.trim() ? t('auth.required') : undefined;
  const emailErr = submitted && !EMAIL_RE.test(email.trim()) ? t('auth.required') : undefined;
  const passErr = submitted && password.length < 8 ? t('auth.weakPassword') : undefined;

  const submit = async () => {
    setSubmitted(true);
    if (!name.trim() || !EMAIL_RE.test(email.trim()) || password.length < 8) return;
    setBusy(true);
    setError(undefined);
    try {
      const session = await register(name.trim(), email.trim(), password);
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
    <AuthLayoutShell title={t('auth.register')}>
      <View style={{ gap: spacing.md }}>
        <TextField label={t('auth.name')} value={name} onChangeText={setName} autoComplete="name" textContentType="name" error={nameErr} />
        <TextField
          label={t('auth.email')}
          value={email}
          onChangeText={setEmail}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType="email-address"
          autoComplete="email"
          textContentType="emailAddress"
          error={emailErr}
        />
        <TextField
          label={t('auth.password')}
          value={password}
          onChangeText={setPassword}
          secureTextEntry
          autoComplete="new-password"
          textContentType="newPassword"
          onSubmitEditing={submit}
          error={passErr}
        />
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('auth.register')} variant="accent" onPress={submit} loading={busy} />
        <Button label={`${t('auth.haveAccount')} ${t('auth.login')}`} variant="outline" onPress={() => router.replace('/(auth)/login')} />
      </View>
    </AuthLayoutShell>
  );
}
