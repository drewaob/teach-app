import { useMutation } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useState } from 'react';
import { ScrollView } from 'react-native';
import { useTranslation } from 'react-i18next';

import { changePassword } from '@/api/profile';
import { Button, ErrorText, Text, TextField } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing, useTheme } from '@/theme';

export default function PasswordScreen() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const m = useMutation({
    mutationFn: () => changePassword(current, next),
    onSuccess: async (session) => {
      await useAuth.getState().setSession(session); // other devices are signed out, this one stays signed in
      setCurrent('');
      setNext('');
    },
  });
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('account.changePassword') }} />
      <TextField label={t('account.currentPassword')} value={current} onChangeText={setCurrent} secureTextEntry autoCapitalize="none" />
      <TextField label={t('account.newPassword')} value={next} onChangeText={setNext} secureTextEntry autoCapitalize="none" />
      {m.isSuccess ? <Text style={{ color: colors.accent }}>{t('account.passwordChanged')}</Text> : null}
      {m.isError ? <ErrorText>{t('account.passwordFailed')}</ErrorText> : null}
      <Button label={t('account.save')} loading={m.isPending} disabled={current.length === 0 || next.length < 10} onPress={() => m.mutate()} />
    </ScrollView>
  );
}
