import { request } from './client';
import type { RegisterAs, Session, User } from './types';

interface TokenResponse {
  access_token: string;
  refresh_token: string;
  user: User;
}

function toSession(data: TokenResponse): Session {
  return { accessToken: data.access_token, refreshToken: data.refresh_token, user: data.user };
}

export async function login(username: string, password: string): Promise<Session> {
  return toSession(
    await request<TokenResponse>('/auth/signin', { method: 'POST', auth: false, body: { username, password } }),
  );
}

export async function register(name: string, email: string, password: string): Promise<Session> {
  return toSession(
    await request<TokenResponse>('/auth/register', {
      method: 'POST',
      auth: false,
      body: { name, email, password },
    }),
  );
}

export async function forgotPassword(email: string): Promise<void> {
  await request('/auth/forgot', { method: 'POST', auth: false, body: { email } });
}

export async function logout(refreshToken: string): Promise<void> {
  await request('/auth/logout', { method: 'POST', body: { refresh_token: refreshToken } });
}

export async function fetchMe(): Promise<User> {
  return request<User>('/me');
}

export type { RegisterAs };
