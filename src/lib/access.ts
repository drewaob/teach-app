import type { CourseAccess, CourseSummary } from '@/api/types';

/** Translation key describing why the user can open a course (null when they cannot). */
export function accessLabelKey(course: Pick<CourseSummary, 'can_read' | 'access'>): string | null {
  if (!course.can_read || !course.access) return null;
  return course.access === 'enrolled' ? 'course.enrolled' : `course.access.${course.access}`;
}

/** Which roles manage courses (used to show the teacher area later). */
export function isStaffRole(role: string): boolean {
  return role === 'administrator' || role === 'lp_teacher' || role === 'moderator';
}

export type { CourseAccess };
