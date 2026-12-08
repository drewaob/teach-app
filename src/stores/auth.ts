import * as SecureStore from 'expo-secure-store';
import { create } from 'zustand';

import type { Session, User } from '@/api/types';

const KEY = 'teach.session';

interface AuthState {
  hydrated: boolean;
  session: Session | null;
  hydrate: () => Promise<void>;
  setSession: (session: Session) => Promise<void>;
  setTokens: (accessToken: string, refreshToken: string) => Promise<void>;
  setUser: (user: User) => Promise<void>;
  clear: () => Promise<void>;
}

async function persist(session: Session | null) {
  if (session) {
    await SecureStore.setItemAsync(KEY, JSON.stringify(session));
  } else {
    await SecureStore.deleteItemAsync(KEY);
  }
}

export const useAuth = create<AuthState>((set, get) => ({
  hydrated: false,
  session: null,
  hydrate: async () => {
    try {
      const raw = await SecureStore.getItemAsync(KEY);
      set({ session: raw ? (JSON.parse(raw) as Session) : null, hydrated: true });
    } catch {
      set({ session: null, hydrated: true });
    }
  },
  setSession: async (session) => {
    set({ session });
    await persist(session);
  },
  setTokens: async (accessToken, refreshToken) => {
    const current = get().session;
    if (!current) return;
    const next = { ...current, accessToken, refreshToken };
    set({ session: next });
    await persist(next);
  },
  setUser: async (user) => {
    const current = get().session;
    if (!current) return;
    const next = { ...current, user };
    set({ session: next });
    await persist(next);
  },
  clear: async () => {
    set({ session: null });
    await persist(null);
  },
}));
