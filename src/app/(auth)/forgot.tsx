import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { forgotPassword } from '@/api/auth';
import { AuthLayoutShell, authErrorMessage } from '@/components/AuthForm';
import { Button, ErrorText, Text, TextField } from '@/components/ui';
import { spacing } from '@/theme';

export default function ForgotScreen() {
  const { t } = useTranslation();
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string>();

  const submit = async () => {
    if (!email.trim()) return;
    setBusy(true);
    setError(undefined);
    try {
      await forgotPassword(email.trim());
      setSent(true);
    } catch (e) {
      setError(authErrorMessage(e, t));
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthLayoutShell title={t('auth.forgotTitle')}>
      <View style={{ gap: spacing.md }}>
        <Text muted>{t('auth.forgotHint')}</Text>
        <TextField
          label={t('auth.email')}
          value={email}
          onChangeText={setEmail}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType="email-address"
          autoComplete="email"
          textContentType="emailAddress"
        />
        {sent ? <Text accessibilityLiveRegion="polite">{t('auth.forgotSent')}</Text> : null}
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('auth.sendLink')} variant="accent" onPress={submit} loading={busy} disabled={sent} />
      </View>
    </AuthLayoutShell>
  );
}
