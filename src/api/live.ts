import { request } from './client';
import type { LiveSession } from './types';

export const fetchLive = (days = 30) => request<{ items: LiveSession[] }>('/live', { query: { days } });
