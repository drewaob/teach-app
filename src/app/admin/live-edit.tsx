import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { deleteLive, fetchAdminLive, saveLive } from '@/api/admin';
import { CoursePicker } from '@/components/AdminBits';
import { Button, ErrorText, Screen, Text, TextField } from '@/components/ui';
import { spacing } from '@/theme';

export default function LiveEdit() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const { t } = useTranslation();
  const router = useRouter();
  const qc = useQueryClient();
  const existing = useQuery({ queryKey: ['admin-live'], queryFn: fetchAdminLive, enabled: !!id });
  const [f, setF] = useState({ title: '', date: '', time: '19:00', duration: '60', until: '', zoom: '', passcode: '', note: '' });
  const [courseId, setCourseId] = useState(0);
  const [weekly, setWeekly] = useState(false);
  const [notify, setNotify] = useState(true);
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));

  useEffect(() => {
    const it = existing.data?.items.find((i) => String(i.id) === id);
    if (!it) return;
    const [date, time] = it.start.split('T');
    setF({ title: it.title, date, time, duration: String(it.duration), until: it.until, zoom: it.zoom, passcode: it.passcode, note: it.note });
    setCourseId(it.course_id);
    setWeekly(it.weekly);
    setNotify(false);
  }, [existing.data, id]);

  const save = useMutation({
    mutationFn: () =>
      saveLive({
        id: id ? Number(id) : undefined,
        title: f.title.trim(),
        course_id: courseId,
        start: `${f.date}T${f.time}`,
        duration: Number(f.duration) || 60,
        weekly,
        until: f.until,
        zoom: f.zoom.trim(),
        passcode: f.passcode.trim(),
        note: f.note.trim(),
        notify,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['admin-live'] });
      void qc.invalidateQueries({ queryKey: ['live'] });
      router.back();
    },
    onError: () => setError(t('admin.invalid')),
  });
  const remove = useMutation({
    mutationFn: () => deleteLive(Number(id)),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['admin-live'] });
      void qc.invalidateQueries({ queryKey: ['live'] });
      router.back();
    },
  });

  return (
    <Screen>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}>
        <TextField label={t('admin.name')} value={f.title} onChangeText={set('title')} />
        <CoursePicker courseId={courseId} year={0} onChange={(c) => setCourseId(c)} allowNone noneLabel={t('admin.everyone')} withYear={false} />
        <TextField label={t('admin.date')} value={f.date} onChangeText={set('date')} placeholder="2026-09-14" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.time')} value={f.time} onChangeText={set('time')} placeholder="19:00" keyboardType="numbers-and-punctuation" />
        <TextField label={t('admin.duration')} value={f.duration} onChangeText={set('duration')} keyboardType="number-pad" />
        <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: weekly }} onPress={() => setWeekly((v) => !v)} style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center', minHeight: 44 }}>
          <Text style={{ fontSize: 22 }}>{weekly ? '☑' : '☐'}</Text>
          <Text>{t('admin.weeklyRepeat')}</Text>
        </Pressable>
        {weekly ? <TextField label={t('admin.until')} value={f.until} onChangeText={set('until')} placeholder="2027-06-30" keyboardType="numbers-and-punctuation" /> : null}
        <TextField label={t('admin.zoom')} value={f.zoom} onChangeText={set('zoom')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://" />
        <TextField label={t('admin.passcode')} value={f.passcode} onChangeText={set('passcode')} autoCapitalize="none" />
        <TextField label={t('admin.noteStudents')} value={f.note} onChangeText={set('note')} />
        <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: notify }} onPress={() => setNotify((v) => !v)} style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center', minHeight: 44 }}>
          <Text style={{ fontSize: 22 }}>{notify ? '☑' : '☐'}</Text>
          <Text style={{ flex: 1 }}>{t('admin.notifyStudents')}</Text>
        </Pressable>
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('admin.save')} variant="accent" loading={save.isPending} onPress={() => { setError(undefined); save.mutate(); }} />
        {id ? (
          <Button label={t('admin.delete')} variant="outline" onPress={() => Alert.alert(t('admin.delete'), f.title, [{ text: t('common.cancel'), style: 'cancel' }, { text: t('admin.delete'), style: 'destructive', onPress: () => remove.mutate() }])} />
        ) : null}
        <View style={{ height: spacing.lg }} />
      </ScrollView>
    </Screen>
  );
}
