import { API_BASE } from '@/config/env';
import { currentLang } from '@/i18n';
import { useAuth } from '@/stores/auth';

export class ApiError extends Error {
  status: number;
  code: string;
  data?: { opens?: number; closes?: number; fields?: Record<string, string> };
  constructor(status: number, code: string, message: string, data?: { opens?: number; closes?: number; fields?: Record<string, string> }) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.data = data;
  }
}

type Query = Record<string, string | number | boolean | undefined | null>;

interface RequestOptions {
  method?: 'GET' | 'POST' | 'DELETE' | 'PUT';
  body?: unknown;
  query?: Query;
  /** Send the bearer token when a session exists (default true). */
  auth?: boolean;
}

function buildUrl(path: string, query?: Query): string {
  const params = new URLSearchParams();
  params.set('lang', currentLang());
  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  }
  return `${API_BASE}${path}?${params.toString()}`;
}

let refreshing: Promise<boolean> | null = null;

/** Exchanges the refresh token for new tokens. Returns false when the session is dead. */
async function refreshSession(): Promise<boolean> {
  const session = useAuth.getState().session;
  if (!session) return false;
  if (!refreshing) {
    refreshing = (async () => {
      try {
        const res = await fetch(buildUrl('/auth/refresh'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ refresh_token: session.refreshToken, user_id: session.user.id }),
        });
        if (!res.ok) {
          if (res.status === 401 || res.status === 403) await useAuth.getState().clear();
          return false;
        }
        const data = (await res.json()) as { access_token: string; refresh_token: string };
        await useAuth.getState().setTokens(data.access_token, data.refresh_token);
        return true;
      } catch {
        return false;
      } finally {
        refreshing = null;
      }
    })();
  }
  return refreshing;
}

export async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, auth = true } = options;

  const attempt = async (): Promise<Response> => {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const token = auth ? useAuth.getState().session?.accessToken : undefined;
    // Custom header: shared hosts often strip Authorization, and LearnPress's own JWT layer must not see it.
    if (token) headers['X-Teach-Token'] = token;
    return fetch(buildUrl(path, query), {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  };

  let res = await attempt();
  if (res.status === 401 && auth && useAuth.getState().session) {
    if (await refreshSession()) res = await attempt();
  }

  let data: unknown = null;
  try {
    data = await res.json();
  } catch {
    data = null;
  }
  if (!res.ok) {
    const err = (data ?? {}) as { code?: string; message?: string; data?: { opens?: number; closes?: number } };
    throw new ApiError(res.status, err.code ?? 'http_error', err.message ?? res.statusText, err.data);
  }
  return data as T;
}
