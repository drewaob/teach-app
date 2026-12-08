import { useMutation } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Alert, ScrollView } from 'react-native';
import { useTranslation } from 'react-i18next';

import { announce } from '@/api/admin';
import { CoursePicker } from '@/components/AdminBits';
import { Button, ErrorText, Screen, TextField } from '@/components/ui';
import { spacing } from '@/theme';

export default function AdminAnnounce() {
  const { t } = useTranslation();
  const router = useRouter();
  const [f, setF] = useState({ title: '', body: '', title_fr: '', body_fr: '', title_ar: '', body_ar: '' });
  const [courseId, setCourseId] = useState(0);
  const [year, setYear] = useState(0);
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const audience = courseId ? `course:${courseId}${year ? `:${year}` : ''}` : 'all';
  const m = useMutation({
    mutationFn: () => announce({ ...f, audience }),
    onSuccess: (r) => {
      Alert.alert(t('admin.sent', { count: r.recipients }));
      router.back();
    },
    onError: () => setError(t('admin.invalid')),
  });
  const multi = { multiline: true, style: { minHeight: 88, textAlignVertical: 'top' as const } };
  return (
    <Screen>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}>
        <CoursePicker courseId={courseId} year={year} onChange={(c, y) => { setCourseId(c); setYear(y); }} allowNone noneLabel={t('admin.everyone')} />
        <TextField label={`${t('admin.titleField')} (EN)`} value={f.title} onChangeText={set('title')} />
        <TextField label={`${t('admin.message')} (EN)`} value={f.body} onChangeText={set('body')} {...multi} />
        <TextField label={`${t('admin.titleField')} (FR)`} value={f.title_fr} onChangeText={set('title_fr')} />
        <TextField label={`${t('admin.message')} (FR)`} value={f.body_fr} onChangeText={set('body_fr')} {...multi} />
        <TextField label={`${t('admin.titleField')} (AR)`} value={f.title_ar} onChangeText={set('title_ar')} />
        <TextField label={`${t('admin.message')} (AR)`} value={f.body_ar} onChangeText={set('body_ar')} {...multi} />
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button
          label={t('admin.send')}
          variant="accent"
          loading={m.isPending}
          onPress={() => Alert.alert(t('admin.send'), t('admin.confirmSend'), [{ text: t('common.cancel'), style: 'cancel' }, { text: t('admin.send'), onPress: () => { setError(undefined); m.mutate(); } }])}
        />
      </ScrollView>
    </Screen>
  );
}
