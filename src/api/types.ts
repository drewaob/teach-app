export type Role = 'administrator' | 'lp_teacher' | 'moderator' | 'student';

export interface User {
  id: number;
  name: string;
  email: string;
  avatar: string | null;
  /** Raw WordPress roles. */
  roles: string[];
  /** Simplified role used by the UI. */
  role: Role;
}

export interface Session {
  accessToken: string;
  refreshToken: string;
  user: User;
}

export type CourseAccess = 'administrator' | 'instructor' | 'moderator' | 'enrolled' | null;

export interface Category {
  id: number;
  name: string;
  slug: string;
  parent: number;
  count: number;
}

export interface Duration {
  value: number;
  unit: 'minute' | 'hour' | 'day' | 'week' | 'month' | 'year';
}

export interface CourseSummary {
  id: number;
  title: string;
  image: string | null;
  price: number;
  price_label: string;
  is_free: boolean;
  duration: Duration | null;
  instructor: { id: number; name: string; avatar: string | null } | null;
  categories: { id: number; name: string; slug: string }[];
  enrolled: boolean;
  /** Server-computed rights of the current user on this course. */
  can_read: boolean;
  can_edit: boolean;
  access: CourseAccess;
}

export interface CurriculumItem {
  id: number;
  type: 'lesson' | 'quiz' | 'assignment' | string;
  title: string;
  preview: boolean;
  duration: string | null;
}

export interface CurriculumSection {
  id: number;
  title: string;
  items: CurriculumItem[];
}

export interface CourseDetail extends CourseSummary {
  /** Presentation HTML, already translated for the requested language. */
  html: string;
  sections: CurriculumSection[];
  lessons_count: number;
  /** True only for free courses: enrollment can be completed in the app. */
  can_enroll_in_app: boolean;
}

export interface CoursesPage {
  items: CourseSummary[];
  total: number;
  pages: number;
}

export type RegisterAs = 'student' | 'visitor';
