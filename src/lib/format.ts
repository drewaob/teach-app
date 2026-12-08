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

/** Parses a WordPress local datetime ("2026-12-08 19:30:00") and formats its parts for the UI language. */
export function eventDateParts(value: string, lang: string): { day: string; month: string; time: string; full: string } {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value);
  const d = m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4]), Number(m[5])) : new Date(value);
  if (Number.isNaN(d.getTime())) return { day: '', month: '', time: '', full: value };
  return {
    day: new Intl.DateTimeFormat(lang, { day: 'numeric' }).format(d),
    month: new Intl.DateTimeFormat(lang, { month: 'short' }).format(d),
    time: new Intl.DateTimeFormat(lang, { hour: '2-digit', minute: '2-digit' }).format(d),
    full: new Intl.DateTimeFormat(lang, { dateStyle: 'full', timeStyle: 'short' }).format(d),
  };
}
