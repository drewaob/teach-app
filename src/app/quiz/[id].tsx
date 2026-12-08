import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/client';
import { fetchQuiz, finishQuiz, startQuiz } from '@/api/quizzes';
import type { QuizResult, QuizSession } from '@/api/types';
import { Button, Card, ErrorState, ErrorText, LoadingState, Text } from '@/components/ui';
import { useAuth } from '@/stores/auth';
import { decodeEntities } from '@/lib/text';
import { spacing, useTheme } from '@/theme';

function fmt(seconds: number) {
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return `${m}:${String(s).padStart(2, '0')}`;
}

export default function QuizScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const quizId = Number(id);
  const { t, i18n } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const queryClient = useQueryClient();
  const session = useAuth((s) => s.session);

  const info = useQuery({ queryKey: ['quiz', quizId, i18n.language], queryFn: () => fetchQuiz(quizId) });
  const [run, setRun] = useState<QuizSession | null>(null);
  const [index, setIndex] = useState(0);
  const [answers, setAnswers] = useState<Record<number, number[]>>({});
  const [left, setLeft] = useState<number | null>(null);
  const [result, setResult] = useState<QuizResult | null>(null);
  const [timedOut, setTimedOut] = useState(false);
  const submitted = useRef(false);

  const start = useMutation({
    mutationFn: () => startQuiz(quizId),
    onSuccess: (data) => {
      submitted.current = false;
      setRun(data);
      setIndex(0);
      setAnswers({});
      setLeft(data.duration > 0 ? data.duration : null);
    },
  });
  const finish = useMutation({
    mutationFn: (a: Record<number, number[]>) => finishQuiz(quizId, a),
    onSuccess: (data) => {
      setResult(data);
      setRun(null);
      void queryClient.invalidateQueries({ queryKey: ['quiz', quizId] });
      void queryClient.invalidateQueries({ queryKey: ['course'] });
    },
    onError: (e) => {
      if (e instanceof ApiError && e.code === 'time_over') setTimedOut(true);
      setRun(null);
    },
  });

  const submit = useCallback(
    (a: Record<number, number[]>) => {
      if (submitted.current) return;
      submitted.current = true;
      finish.mutate(a);
    },
    [finish],
  );

  const answersRef = useRef(answers);
  answersRef.current = answers;
  useEffect(() => {
    if (!run || left === null) return;
    if (left <= 0) {
      submit(answersRef.current);
      return;
    }
    const timer = setTimeout(() => setLeft((v) => (v === null ? v : v - 1)), 1000);
    return () => clearTimeout(timer);
  }, [run, left, submit]);

  if (info.isLoading) return <LoadingState />;
  if (info.error || !info.data) {
    return info.error instanceof ApiError && info.error.status === 403 ? (
      <Centered>
        <Text variant="heading">{t('lesson.locked')}</Text>
      </Centered>
    ) : (
      <ErrorState onRetry={() => info.refetch()} />
    );
  }
  const quiz = info.data;

  if (result) {
    return (
      <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
        <Stack.Screen options={{ title: decodeEntities(quiz.title) }} />
        <Ionicons name={result.passed ? 'checkmark-circle' : 'close-circle'} size={64} color={result.passed ? colors.accent : colors.error} style={{ alignSelf: 'center' }} />
        <Text variant="title" style={{ textAlign: 'center' }}>
          {result.passed ? t('quiz.passed') : t('quiz.failed')}
        </Text>
        <Text variant="heading" style={{ textAlign: 'center' }}>
          {t('quiz.yourScore', { percent: result.percent })}
        </Text>
        <Text muted style={{ textAlign: 'center' }}>
          {t('quiz.passing', { percent: result.passing })}
        </Text>
        {!result.recorded ? <Text muted style={{ textAlign: 'center' }}>{t('quiz.notRecorded')}</Text> : null}
        <Button label={t('quiz.retry')} onPress={() => router.back()} />
      </ScrollView>
    );
  }

  if (run) {
    const q = run.questions[index];
    const chosen = answers[q.id] ?? [];
    const last = index === run.questions.length - 1;
    const toggle = (aid: number) =>
      setAnswers((prev) => {
        const cur = prev[q.id] ?? [];
        if (!q.multiple) return { ...prev, [q.id]: [aid] };
        return { ...prev, [q.id]: cur.includes(aid) ? cur.filter((x) => x !== aid) : [...cur, aid] };
      });
    return (
      <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
        <Stack.Screen options={{ title: decodeEntities(quiz.title), gestureEnabled: false, headerBackVisible: false }} />
        <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
          <Text muted>{t('quiz.question', { current: index + 1, total: run.questions.length })}</Text>
          {left !== null ? (
            <Text variant="bodyMedium" accessibilityLabel={`${t('quiz.timeLeft')} ${fmt(left)}`} style={{ color: left < 60 ? colors.error : colors.text }}>
              {fmt(left)}
            </Text>
          ) : null}
        </View>
        <Text variant="heading" accessibilityRole="header">
          {q.title}
        </Text>
        {q.multiple ? <Text muted>{t('quiz.multiHint')}</Text> : null}
        {q.answers.map((a) => {
          const on = chosen.includes(a.id);
          return (
            <Pressable
              key={a.id}
              accessibilityRole={q.multiple ? 'checkbox' : 'radio'}
              accessibilityState={{ checked: on }}
              onPress={() => toggle(a.id)}
              style={{
                minHeight: 48,
                flexDirection: 'row',
                alignItems: 'center',
                gap: spacing.sm,
                padding: spacing.md,
                borderRadius: 12,
                borderWidth: 2,
                borderColor: on ? colors.accent : colors.border,
                backgroundColor: colors.surface,
              }}
            >
              <Ionicons name={on ? (q.multiple ? 'checkbox' : 'radio-button-on') : q.multiple ? 'square-outline' : 'radio-button-off'} size={22} color={on ? colors.accent : colors.muted} />
              <Text style={{ flex: 1 }}>{a.title}</Text>
            </Pressable>
          );
        })}
        {finish.isPending ? <LoadingState /> : (
          <Button label={last ? t('quiz.submit') : t('quiz.next')} onPress={() => (last ? submit(answers) : setIndex(index + 1))} />
        )}
      </ScrollView>
    );
  }

  const minutes = Math.round(quiz.duration / 60);
  const fmtD = (iso: string | null) => (iso ? new Date(iso).toLocaleString(i18n.language) : '');
  const blocked = quiz.availability === 'not_open' ? t('quiz.notOpen', { date: fmtD(quiz.opens_at) }) : quiz.availability === 'closed' ? t('quiz.closedOn', { date: fmtD(quiz.closes_at) }) : quiz.availability === 'restricted' ? t('quiz.restricted') : !session ? t('quiz.signIn') : !quiz.supported ? t('quiz.onWebsite') : !quiz.can_attempt ? t('quiz.noAttempts') : null;
  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing.lg, gap: spacing.md }}>
      <Stack.Screen options={{ title: decodeEntities(quiz.title) }} />
      <Text variant="title" accessibilityRole="header">{decodeEntities(quiz.title)}</Text>
      <Card style={{ padding: spacing.md, gap: spacing.xs }}>
        <Text>{t('quiz.questions', { count: quiz.questions_count })}</Text>
        <Text>{quiz.duration > 0 ? t('quiz.timeLimit', { minutes }) : t('quiz.noLimit')}</Text>
        <Text>{t('quiz.passing', { percent: quiz.passing })}</Text>
        {quiz.attempts_left !== null ? <Text>{t('quiz.attemptsLeft', { count: quiz.attempts_left })}</Text> : null}
        {quiz.opens_at ? <Text>{t('quiz.opensAt', { date: fmtD(quiz.opens_at) })}</Text> : null}
        {quiz.closes_at ? <Text>{t('quiz.closesAt', { date: fmtD(quiz.closes_at) })}</Text> : null}
        {quiz.best_percent !== null ? <Text>{t('quiz.best', { percent: quiz.best_percent })}</Text> : null}
      </Card>
      {timedOut ? <ErrorText>{t('quiz.timeOver')}</ErrorText> : null}
      {start.error || finish.error ? <ErrorText>{t('quiz.error')}</ErrorText> : null}
      {blocked ? <Text muted>{blocked}</Text> : <Button label={t('quiz.start')} loading={start.isPending} onPress={() => start.mutate()} />}
    </ScrollView>
  );
}

function Centered({ children }: { children: React.ReactNode }) {
  const { colors } = useTheme();
  return <View style={{ flex: 1, justifyContent: 'center', padding: spacing.lg, backgroundColor: colors.bg }}>{children}</View>;
}
