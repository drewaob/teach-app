import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, Pressable, ScrollView } from 'react-native';
import { useTranslation } from 'react-i18next';

import { createEvent } from '@/api/admin';
import { Button, ErrorText, Screen, Text, TextField } from '@/components/ui';
import { spacing } from '@/theme';

export default function AdminEvent() {
  const { t } = useTranslation();
  const router = useRouter();
  const qc = useQueryClient();
  const [f, setF] = useState({ title: '', description: '', date: '', time: '19:00', endDate: '', endTime: '', url: '' });
  const [notify, setNotify] = useState(true);
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const m = useMutation({
    mutationFn: () => {
      const start = `${f.date}T${f.time}`;
      const end = f.endDate ? `${f.endDate}T${f.endTime || f.time}` : undefined;
      return createEvent({ title: f.title.trim(), description: f.description.trim(), start, end, url: f.url.trim() || undefined, notify });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['events'] });
      Alert.alert(t('admin.created'));
      router.back();
    },
    onError: () => setError(t('admin.invalid')),
  });
  return (
    <Screen>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}>
        <TextField label={t('admin.name')} value={f.title} onChangeText={set('title')} />
        <TextField label={t('admin.description')} value={f.description} onChangeText={set('description')} multiline style={{ minHeight: 96, textAlignVertical: 'top' }} />
        <TextField label={t('admin.date')} value={f.date} onChangeText={set('date')} placeholder="2026-09-14" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.time')} value={f.time} onChangeText={set('time')} placeholder="19:00" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.endDate')} value={f.endDate} onChangeText={set('endDate')} placeholder="2026-09-14" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.endTime')} value={f.endTime} onChangeText={set('endTime')} placeholder="21:00" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.link')} value={f.url} onChangeText={set('url')} autoCapitalize="none" keyboardType="url" placeholder="https://" />
        <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: notify }} onPress={() => setNotify((v) => !v)} style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center', minHeight: 44 }}>
          <Text style={{ fontSize: 22 }}>{notify ? '☑' : '☐'}</Text>
          <Text style={{ flex: 1 }}>{t('admin.notifyAll')}</Text>
        </Pressable>
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('admin.publish')} variant="accent" loading={m.isPending} onPress={() => { setError(undefined); m.mutate(); }} />
      </ScrollView>
    </Screen>
  );
}
