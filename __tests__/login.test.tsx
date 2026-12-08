import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import LoginScreen from '@/app/(auth)/login';
import { useAuth } from '@/stores/auth';
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from '../locales/en.json';

const mockRouter = { canGoBack: () => true, dismissAll: jest.fn(), replace: jest.fn(), push: jest.fn(), back: jest.fn() };
jest.mock('expo-router', () => ({ useRouter: () => mockRouter }));
jest.mock('expo-image', () => ({ Image: () => null }));
jest.mock('@tanstack/react-query', () => ({ useQueryClient: () => ({ invalidateQueries: jest.fn() }) }));
jest.mock('@/i18n', () => ({ currentLang: () => 'en' }));

beforeAll(async () => {
  await i18n.use(initReactI18next).init({ lng: 'en', resources: { en: { translation: en } } });
});

function res(status: number, body: unknown) {
  return { ok: status < 300, status, statusText: '', json: async () => body } as Response;
}

describe('LoginScreen', () => {
  beforeEach(() => {
    globalThis.fetch = jest.fn();
    useAuth.setState({ session: null });
  });

  it('shows required errors when empty', async () => {
    await render(<LoginScreen />);
    await fireEvent.press(screen.getAllByRole('button', { name: 'Sign in' })[0]);
    expect(screen.getAllByText('This field is required.').length).toBe(2);
  });

  it('stores the session after a successful login', async () => {
    (globalThis.fetch as jest.Mock).mockResolvedValueOnce(
      res(200, {
        access_token: 'a',
        refresh_token: 'r',
        user: { id: 7, name: 'Test', email: 't@t.t', avatar: null, roles: ['subscriber'], role: 'student' },
      }),
    );
    await render(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('Username or email'), 'test');
    await fireEvent.changeText(screen.getByLabelText('Password'), 'secret');
    await fireEvent.press(screen.getAllByRole('button', { name: 'Sign in' })[0]);
    await waitFor(() => expect(useAuth.getState().session?.user.id).toBe(7));
    expect(mockRouter.dismissAll).toHaveBeenCalled();
  });

  it('shows a translated message on invalid credentials', async () => {
    (globalThis.fetch as jest.Mock).mockResolvedValueOnce(res(401, { code: 'invalid_credentials', message: 'x' }));
    await render(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('Username or email'), 'test');
    await fireEvent.changeText(screen.getByLabelText('Password'), 'bad');
    await fireEvent.press(screen.getAllByRole('button', { name: 'Sign in' })[0]);
    expect(await screen.findByText('Incorrect username or password.')).toBeTruthy();
  });
});
