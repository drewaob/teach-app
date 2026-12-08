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
  completed?: boolean;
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
  progress?: Progress;
  resources?: MediaBlock[];
  intro_media?: MediaBlock[];
  /** True only for free courses: enrollment can be completed in the app. */
  can_enroll_in_app: boolean;
}

export interface CoursesPage {
  items: CourseSummary[];
  total: number;
  pages: number;
}

export type RegisterAs = 'student' | 'visitor';

export interface Progress {
  done: number;
  total: number;
  percent: number;
}

export type MediaType = 'youtube' | 'vimeo' | 'drive' | 'pdf' | 'audio' | 'video' | 'embed' | 'file' | 'link';

export interface MediaBlock {
  type: MediaType;
  url: string;
  id?: string;
  title: string;
  download_url?: string;
}

export interface LessonRef {
  id: number;
  type: string;
}

export interface Lesson {
  id: number;
  course_id: number;
  title: string;
  html: string;
  media: MediaBlock[];
  completed: boolean;
  can_complete: boolean;
  prev: LessonRef | null;
  next: LessonRef | null;
}

export interface QuizInfo {
  id: number;
  course_id: number;
  title: string;
  html: string;
  questions_count: number;
  /** Seconds, 0 = no time limit. */
  duration: number;
  passing: number;
  attempts_used: number;
  attempts_left: number | null;
  best_percent: number | null;
  passed: boolean;
  supported: boolean;
  can_attempt: boolean;
  availability: 'not_open' | 'closed' | 'restricted' | null;
  opens_at: string | null;
  closes_at: string | null;
}

export interface QuizQuestion {
  id: number;
  type: string;
  title: string;
  content: string;
  mark: number;
  multiple: boolean;
  answers: { id: number; title: string }[];
}

export interface QuizSession {
  quiz_id: number;
  duration: number;
  questions: QuizQuestion[];
}

export interface QuizResult {
  score: number;
  max: number;
  percent: number;
  passed: boolean;
  passing: number;
  recorded: boolean;
  review?: { question_id: number; correct: boolean; correct_answers: number[]; given: number[]; explanation: string }[];
}

export interface Term {
  id: number;
  name: string;
  slug: string;
  parent: number;
  count: number;
}

export interface LibraryFilters {
  shelves: Term[];
  languages: Term[];
  types: Term[];
  authors: Term[];
  subjects: Term[];
}

export interface LibraryItem {
  id: number;
  title: string;
  image: string | null;
  type: string | null;
  language: string | null;
  shelf: string | null;
  authors: string[];
}

export interface LibraryItemDetail extends LibraryItem {
  html: string;
  media: MediaBlock[];
}

export interface Page<T> {
  items: T[];
  total: number;
  pages: number;
}

export interface EventItem {
  id: number;
  title: string;
  image: string | null;
  start: string;
  end: string;
  all_day: boolean;
  timezone: string;
  venue: { name: string; address: string } | null;
  html?: string;
  url?: string | null;
}

export interface ProfileData {
  id: number;
  first_name: string;
  last_name: string;
  display_name: string;
  email: string;
  bio: string;
  avatar: string | null;
  has_avatar: boolean;
}

export interface GradeQuiz {
  id: number;
  title: string;
  attempts: number;
  best_percent: number | null;
  completed: boolean;
}

export interface GradeCourse {
  course_id: number;
  title: string;
  status: string;
  result: string;
  progress: Progress;
  started: string | null;
  finished: string | null;
  quizzes: GradeQuiz[];
}

export interface CertificateItem {
  course_id: number;
  title: string;
  finished: string | null;
  url: string | null;
}

export interface LiveSession {
  id: string;
  title: string;
  course: { id: number; title: string } | null;
  start: string;
  end: string;
  zoom_url: string | null;
  passcode: string | null;
  note: string | null;
}

export interface ChatUser {
  id: number;
  name: string;
  avatar: string | null;
  role: Role;
}

export interface ChatMember extends ChatUser {
  member_role: 'admin' | 'member';
  last_read_id: number;
}

export interface ChatMessage {
  id: number;
  thread_id: number;
  user_id: number;
  type: 'text' | 'image' | 'file' | 'audio';
  body: string;
  deleted: boolean;
  file: { name: string; mime: string; size: number } | null;
  created_at: string;
}

export interface ChatThread {
  id: number;
  type: 'direct' | 'group';
  title: string;
  members: ChatMember[];
  is_admin: boolean;
  unread: number;
  last: ChatMessage | null;
  updated_at: string;
}

export interface AppNotification {
  id: number;
  category: 'messages' | 'courses' | 'events' | 'announcements';
  title: string;
  body: string;
  data: { screen?: string; thread_id?: number; id?: number };
  created_at: string;
  read: boolean;
}

export interface NotifPrefs {
  messages: boolean;
  courses: boolean;
  events: boolean;
  announcements: boolean;
  directory: boolean;
}
