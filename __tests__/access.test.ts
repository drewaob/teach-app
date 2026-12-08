import { accessLabelKey, isStaffRole } from '@/lib/access';

describe('accessLabelKey', () => {
  it('is null when the user cannot read the course', () => {
    expect(accessLabelKey({ can_read: false, access: null })).toBeNull();
  });
  it('uses the enrolled label for students', () => {
    expect(accessLabelKey({ can_read: true, access: 'enrolled' })).toBe('course.enrolled');
  });
  it('uses a role-specific label for staff access', () => {
    expect(accessLabelKey({ can_read: true, access: 'administrator' })).toBe('course.access.administrator');
    expect(accessLabelKey({ can_read: true, access: 'moderator' })).toBe('course.access.moderator');
    expect(accessLabelKey({ can_read: true, access: 'instructor' })).toBe('course.access.instructor');
  });
});

describe('isStaffRole', () => {
  it('flags administrator, instructor and moderator only', () => {
    expect(isStaffRole('administrator')).toBe(true);
    expect(isStaffRole('lp_teacher')).toBe(true);
    expect(isStaffRole('moderator')).toBe(true);
    expect(isStaffRole('student')).toBe(false);
  });
});
