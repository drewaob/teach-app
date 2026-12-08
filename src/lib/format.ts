import type { Duration } from '@/api/types';

/** Formats a course duration in the given language, e.g. "52 weeks" / "52 semaines". */
export function formatDuration(duration: Duration | null, lang: string): string {
  if (!duration) return '';
  try {
    return new Intl.NumberFormat(lang, {
      style: 'unit',
      unit: duration.unit,
      unitDisplay: 'long',
    }).format(duration.value);
  } catch {
    return `${duration.value} ${duration.unit}`;
  }
}

/** Reduces WordPress roles to the single role the UI cares about (highest privilege first). */
export function primaryRole(roles: string[]): 'administrator' | 'lp_teacher' | 'moderator' | 'student' {
  if (roles.includes('administrator')) return 'administrator';
  if (roles.includes('lp_teacher')) return 'lp_teacher';
  if (roles.some((r) => r.toLowerCase().replace(/[\s_-]/g, '') === 'coursemoderator')) return 'moderator';
  return 'student';
}
