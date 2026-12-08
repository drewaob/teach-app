import { request } from './client';
import type { Lesson, Progress } from './types';

export function fetchLesson(id: number): Promise<Lesson> {
  return request<Lesson>(`/lessons/${id}`);
}

export function completeLesson(id: number): Promise<{ completed: boolean; progress: Progress }> {
  return request(`/lessons/${id}/complete`, { method: 'POST' });
}
