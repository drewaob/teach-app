import { request } from './client';
import type { Category, CourseDetail, CoursesPage, RegisterAs } from './types';

export interface CourseFilters {
  category?: number;
  search?: string;
  page?: number;
}

export function fetchCategories(): Promise<Category[]> {
  return request<Category[]>('/categories', { auth: false });
}

export function fetchCourses(filters: CourseFilters): Promise<CoursesPage> {
  return request<CoursesPage>('/courses', {
    query: { category: filters.category, search: filters.search, page: filters.page ?? 1, per_page: 20 },
  });
}

export function fetchCourse(id: number): Promise<CourseDetail> {
  return request<CourseDetail>(`/courses/${id}`);
}

export function enrollInCourse(id: number, registerAs: RegisterAs): Promise<{ enrolled: boolean }> {
  return request<{ enrolled: boolean }>(`/courses/${id}/enroll`, {
    method: 'POST',
    body: { register_as: registerAs },
  });
}

export function fetchMyCourses(page = 1): Promise<CoursesPage> {
  return request<CoursesPage>('/me/courses', { query: { page, per_page: 50 } });
}
