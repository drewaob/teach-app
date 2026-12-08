import { request } from './client';
import type { CertificateItem, GradeCourse, ProfileData, Session, User } from './types';

export const fetchProfile = () => request<ProfileData>('/me/profile');
export const updateProfile = (body: Partial<ProfileData> & { current_password?: string }) =>
  request<{ profile: ProfileData; user: User }>('/me/profile', { method: 'POST', body });
export const uploadAvatar = (base64: string) => request<ProfileData>('/me/avatar', { method: 'POST', body: { image: base64 } });
export const removeAvatar = () => request<ProfileData>('/me/avatar', { method: 'DELETE' });
export const fetchGrades = () => request<{ items: GradeCourse[] }>('/me/grades');
export const fetchCertificates = () => request<{ items: CertificateItem[] }>('/me/certificates');
export const deleteAccount = (password: string) => request<{ deleted: boolean }>('/me/delete', { method: 'POST', body: { password } });

interface TokenResponse {
  access_token: string;
  refresh_token: string;
  user: User;
}
export async function changePassword(currentPassword: string, newPassword: string): Promise<Session> {
  const r = await request<TokenResponse>('/me/password', {
    method: 'POST',
    body: { current_password: currentPassword, new_password: newPassword },
  });
  return { accessToken: r.access_token, refreshToken: r.refresh_token, user: r.user };
}
