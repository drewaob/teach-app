import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Stack } from 'expo-router';
import { useEffect, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { fetchProfile, removeAvatar, updateProfile, uploadAvatar } from '@/api/profile';
import { Button, ErrorState, ErrorText, LoadingState, Text, TextField } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { spacing, useTheme } from '@/theme';

export default function EditProfile() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const qc = useQueryClient();
  const setUser = useAuth((s) => s.setUser);
  const q = useQuery({ queryKey: ['profile'], queryFn: fetchProfile });
  const [form, setForm] = useState({ first_name: '', last_name: '', display_name: '', email: '', bio: '', current_password: '' });
  const [msg, setMsg] = useState<'saved' | 'failed' | 'password' | null>(null);

  useEffect(() => {
    if (q.data) {
      setForm((f) => ({ ...f, first_name: q.data.first_name, last_name: q.data.last_name, display_name: q.data.display_name, email: q.data.email, bio: q.data.bio }));
    }
  }, [q.data]);

  const save = useMutation({
    mutationFn: () => updateProfile({ ...form, current_password: form.current_password || undefined }),
    onSuccess: async (r) => {
      await setUser(r.user);
      void qc.invalidateQueries({ queryKey: ['profile'] });
      setForm((f) => ({ ...f, current_password: '' }));
      setMsg('saved');
    },
    onError: (e: Error & { code?: string }) => setMsg(e.code === 'bad_password' ? 'password' : 'failed'),
  });
  const photo = useMutation({
    mutationFn: async () => {
      const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: 1 });
      if (res.canceled) return null;
      const small = await ImageManipulator.manipulateAsync(res.assets[0].uri, [{ resize: { width: 512 } }], { compress: 0.8, format: ImageManipulator.SaveFormat.JPEG, base64: true });
      return uploadAvatar(small.base64 ?? '');
    },
    onSuccess: async (p) => {
      if (!p) return;
      const s = useAuth.getState().session;
      if (s) await setUser({ ...s.user, avatar: p.avatar });
      void qc.invalidateQueries({ queryKey: ['profile'] });
    },
    onError: () => setMsg('failed'),
  });
  const clearPhoto = useMutation({
    mutationFn: removeAvatar,
    onSuccess: async (p) => {
      const s = useAuth.getState().session;
      if (s) await setUser({ ...s.user, avatar: p.avatar });
      void qc.invalidateQueries({ queryKey: ['profile'] });
    },
  });

  if (q.isPending) return <LoadingState />;
  if (q.isError || !q.data) return <ErrorState onRetry={() => q.refetch()} />;
  const set = (k: keyof typeof form) => (v: string) => setForm((f) => ({ ...f, [k]: v }));
  const emailChanged = form.email.trim().toLowerCase() !== q.data.email.toLowerCase();

  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }} keyboardShouldPersistTaps="handled">
      <Stack.Screen options={{ title: t('account.editProfile') }} />
      <View style={{ alignItems: 'center', gap: spacing.sm }}>
        {q.data.avatar ? (
          <Image source={{ uri: q.data.avatar }} style={{ width: 96, height: 96, borderRadius: 48 }} accessibilityIgnoresInvertColors />
        ) : null}
        <Button label={t('account.changePhoto')} variant="outline" loading={photo.isPending} onPress={() => photo.mutate()} />
        {q.data.has_avatar ? <Button label={t('account.removePhoto')} variant="link" onPress={() => clearPhoto.mutate()} /> : null}
      </View>
      <TextField label={t('account.firstName')} value={form.first_name} onChangeText={set('first_name')} />
      <TextField label={t('account.lastName')} value={form.last_name} onChangeText={set('last_name')} />
      <TextField label={t('account.displayName')} value={form.display_name} onChangeText={set('display_name')} />
      <TextField label={t('account.email')} value={form.email} onChangeText={set('email')} autoCapitalize="none" keyboardType="email-address" />
      {emailChanged ? (
        <>
          <Text variant="caption" muted>{t('account.emailNeedsPassword')}</Text>
          <TextField label={t('account.currentPassword')} value={form.current_password} onChangeText={set('current_password')} secureTextEntry autoCapitalize="none" />
        </>
      ) : null}
      <TextField label={t('account.bio')} value={form.bio} onChangeText={set('bio')} multiline style={{ minHeight: 100, textAlignVertical: 'top' }} />
      {msg === 'saved' ? <Text style={{ color: colors.accent }}>{t('account.saved')}</Text> : null}
      {msg === 'failed' ? <ErrorText>{t('account.saveFailed')}</ErrorText> : null}
      {msg === 'password' ? <ErrorText>{t('account.passwordFailed')}</ErrorText> : null}
      <Button label={t('account.save')} loading={save.isPending} onPress={() => { setMsg(null); save.mutate(); }} />
    </ScrollView>
  );
}
