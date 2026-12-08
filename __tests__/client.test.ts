import { ApiError, request } from '@/api/client';
import { useAuth } from '@/stores/auth';

jest.mock('@/i18n', () => ({ currentLang: () => 'fr' }));

const session = {
  accessToken: 'old',
  refreshToken: 'ref',
  user: { id: 1, name: 'T', email: 't@t.t', avatar: null, roles: ['subscriber'], role: 'student' as const },
};

function res(status: number, body: unknown) {
  return { ok: status >= 200 && status < 300, status, statusText: 'x', json: async () => body } as Response;
}

describe('api client', () => {
  beforeEach(async () => {
    await useAuth.getState().clear();
    globalThis.fetch = jest.fn();
  });

  it('adds the language and bearer token', async () => {
    await useAuth.getState().setSession(session);
    (globalThis.fetch as jest.Mock).mockResolvedValueOnce(res(200, { ok: 1 }));
    await request('/courses', { query: { page: 2 } });
    const [url, init] = (globalThis.fetch as jest.Mock).mock.calls[0];
    expect(url).toContain('/wp-json/teach-app/v1/courses?');
    expect(url).toContain('lang=fr');
    expect(url).toContain('page=2');
    expect(init.headers['X-Teach-Token']).toBe('old');
  });

  it('refreshes the token once on 401 and retries', async () => {
    await useAuth.getState().setSession(session);
    (globalThis.fetch as jest.Mock)
      .mockResolvedValueOnce(res(401, { code: 'expired' }))
      .mockResolvedValueOnce(res(200, { access_token: 'new', refresh_token: 'ref2' }))
      .mockResolvedValueOnce(res(200, { done: true }));
    const out = await request<{ done: boolean }>('/me');
    expect(out.done).toBe(true);
    expect(useAuth.getState().session?.accessToken).toBe('new');
    const last = (globalThis.fetch as jest.Mock).mock.calls[2][1];
    expect(last.headers['X-Teach-Token']).toBe('new');
  });

  it('clears the session when the refresh token is rejected', async () => {
    await useAuth.getState().setSession(session);
    (globalThis.fetch as jest.Mock)
      .mockResolvedValueOnce(res(401, { code: 'expired' }))
      .mockResolvedValueOnce(res(401, { code: 'bad_refresh' }));
    await expect(request('/me')).rejects.toBeInstanceOf(ApiError);
    expect(useAuth.getState().session).toBeNull();
  });

  it('throws ApiError with the server code', async () => {
    (globalThis.fetch as jest.Mock).mockResolvedValueOnce(res(429, { code: 'rate_limited', message: 'slow' }));
    await expect(request('/auth/login', { method: 'POST', auth: false, body: {} })).rejects.toMatchObject({
      status: 429,
      code: 'rate_limited',
    });
  });
});
