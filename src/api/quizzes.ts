import { request } from './client';
import type { QuizInfo, QuizResult, QuizSession } from './types';

export const fetchQuiz = (id: number) => request<QuizInfo>(`/quizzes/${id}`);
export const startQuiz = (id: number) => request<QuizSession>(`/quizzes/${id}/start`, { method: 'POST' });
export const finishQuiz = (id: number, answers: Record<number, number[]>) =>
  request<QuizResult>(`/quizzes/${id}/finish`, { method: 'POST', body: { answers } });
