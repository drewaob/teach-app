import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { createCourseGroup, fetchAdminStaff } from '@/api/admin';
import { CoursePicker } from '@/components/AdminBits';
import { Button, Chip, ErrorText, Screen, Text, TextField } from '@/components/ui';
import { spacing } from '@/theme';

export default function AdminGroup() {
  const { t } = useTranslation();
  const router = useRouter();
  const qc = useQueryClient();
  const [title, setTitle] = useState('');
  const [courseId, setCourseId] = useState(0);
  const [year, setYear] = useState(0);
  const [extra, setExtra] = useState<number[]>([]);
  const [error, setError] = useState<string>();
  const staff = useQuery({ queryKey: ['admin-staff'], queryFn: fetchAdminStaff });
  const m = useMutation({
    mutationFn: () => createCourseGroup({ title: title.trim(), course_id: courseId || undefined, year: year || undefined, user_ids: extra }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['threads'] });
      router.replace({ pathname: '/chat/[id]', params: { id: String(r.thread_id) } });
    },
    onError: () => setError(t('admin.invalid')),
  });
  const toggle = (id: number) => setExtra((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
  return (
    <Screen>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: spacing.md, gap: spacing.md }}>
        <TextField label={t('admin.groupName')} value={title} onChangeText={setTitle} />
        <CoursePicker courseId={courseId} year={year} onChange={(c, y) => { setCourseId(c); setYear(y); }} allowNone noneLabel={t('admin.noCourse')} />
        <Text variant="caption" muted>{t('admin.addStaff')}</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
          {(staff.data?.items ?? []).map((s) => (
            <Chip key={s.id} label={s.name} selected={extra.includes(s.id)} onPress={() => toggle(s.id)} />
          ))}
        </View>
        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('admin.createGroup')} variant="accent" loading={m.isPending} onPress={() => { setError(undefined); m.mutate(); }} />
      </ScrollView>
    </Screen>
  );
}
