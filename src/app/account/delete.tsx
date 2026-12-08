import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Stack, useRouter } from 'expo-router';
import Storage from 'expo-sqlite/kv-store';
import { useState } from 'react';
import { ScrollView } from 'react-native';
import { useTranslation } from 'react-i18next';

import { deleteAccount } from '@/api/profile';
import { Button, ErrorText, Text, TextField } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing, useTheme } from '@/theme';

export default function DeleteAccount() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const [password, setPassword] = useState('');
  const m = useMutation({
    mutationFn: () => deleteAccount(password),
    onSuccess: async () => {
      await useAuth.getState().clear();
      qc.clear();
      await Storage.removeItem('teach.query-cache');
      router.replace('/');
    },
  });
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: t('account.deleteAccount') }} />
      <Text>{t('account.deleteWarning')}</Text>
      <TextField label={t('account.currentPassword')} value={password} onChangeText={setPassword} secureTextEntry autoCapitalize="none" />
      {m.isError ? <ErrorText>{t('account.deleteFailed')}</ErrorText> : null}
      <Button label={t('account.deleteConfirm')} variant="accent" loading={m.isPending} disabled={!password} onPress={() => m.mutate()} />
    </ScrollView>
  );
}
