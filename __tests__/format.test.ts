import { formatDuration, primaryRole } from '@/lib/format';

describe('primaryRole', () => {
  it('picks the highest privilege', () => {
    expect(primaryRole(['subscriber', 'lp_teacher'])).toBe('lp_teacher');
    expect(primaryRole(['lp_teacher', 'administrator'])).toBe('administrator');
  });
  it('recognises the Course Moderator role in any spelling', () => {
    expect(primaryRole(['Course Moderator'])).toBe('moderator');
    expect(primaryRole(['course_moderator'])).toBe('moderator');
  });
  it('defaults to student for subscriber/customer', () => {
    expect(primaryRole(['customer'])).toBe('student');
    expect(primaryRole([])).toBe('student');
  });
});

describe('formatDuration', () => {
  it('returns an empty string when there is no duration', () => {
    expect(formatDuration(null, 'en')).toBe('');
  });
  it('includes the value', () => {
    expect(formatDuration({ value: 52, unit: 'week' }, 'en')).toContain('52');
  });
});
