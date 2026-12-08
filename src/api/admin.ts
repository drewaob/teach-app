import { request } from './client';

export interface AdminCourse {
  id: number;
  title: string;
  students: number;
  years: { year: number; count: number }[];
}
export interface AdminStaff {
  id: number;
  name: string;
  role: 'admin' | 'staff';
}
export interface AdminLive {
  id: number;
  title: string;
  course_id: number;
  course: string | null;
  start: string;
  duration: number;
  weekly: boolean;
  until: string;
  zoom: string;
  passcode: string;
  note: string;
}
export interface LiveInput {
  id?: number;
  title: string;
  course_id: number;
  start: string;
  duration: number;
  weekly: boolean;
  until?: string;
  zoom?: string;
  passcode?: string;
  note?: string;
  notify?: boolean;
}

export const fetchAdminCourses = () => request<{ items: AdminCourse[] }>('/admin/courses');
export const fetchAdminStaff = () => request<{ items: AdminStaff[] }>('/admin/staff');
export const fetchAdminLive = () => request<{ items: AdminLive[] }>('/admin/live');
export const saveLive = (b: LiveInput) => request<{ id: number }>('/admin/live', { method: 'POST', body: b });
export const deleteLive = (id: number) => request(`/admin/live/${id}`, { method: 'DELETE' });
export const createEvent = (b: { title: string; description?: string; start: string; end?: string; url?: string; notify?: boolean }) =>
  request<{ id: number }>('/admin/events', { method: 'POST', body: b });
export const announce = (b: { title: string; body: string; title_fr?: string; body_fr?: string; title_ar?: string; body_ar?: string; audience: string }) =>
  request<{ recipients: number }>('/admin/announce', { method: 'POST', body: b });
export const createCourseGroup = (b: { title: string; course_id?: number; year?: number; user_ids?: number[] }) =>
  request<{ thread_id: number; members: number }>('/admin/groups', { method: 'POST', body: b });
