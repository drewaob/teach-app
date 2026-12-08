import { request } from './client';
import type { EventItem, LibraryFilters, LibraryItem, LibraryItemDetail, Page } from './types';

export interface LibraryQuery {
  search?: string;
  shelf?: number;
  language?: number;
  type?: number;
  page?: number;
}

export const fetchLibraryFilters = () => request<LibraryFilters>('/library/filters', { auth: false });
export const fetchLibrary = (q: LibraryQuery) =>
  request<Page<LibraryItem>>('/library', { auth: false, query: { ...q, per_page: 20, page: q.page ?? 1 } });
export const fetchLibraryItem = (id: number) => request<LibraryItemDetail>(`/library/${id}`, { auth: false });

export const fetchEvents = (past: boolean, page: number) =>
  request<Page<EventItem>>('/events', { auth: false, query: { past: past ? 1 : 0, page, per_page: 20 } });
export const fetchEvent = (id: number) => request<EventItem>(`/events/${id}`, { auth: false });
