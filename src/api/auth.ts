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

export interface ApplyFile {
  name: string;
  data: string; // base64
}

export interface Application {
  username: string;
  email: string;
  password: string;
  password2: string;
  gender: string;
  first_name: string;
  last_name: string;
  dob: string;
  address: string;
  city: string;
  country: string;
  phone: string;
  employment: string;
  terms: boolean;
  id_file: ApplyFile;
  degree_file: ApplyFile;
}

/** Submits an admission application. The account stays pending until an administrator approves it. */
export async function apply(app: Application): Promise<void> {
  await request('/auth/apply', { method: 'POST', auth: false, body: app });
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
