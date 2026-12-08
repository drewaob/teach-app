import {
  LeagueSpartan_600SemiBold,
  LeagueSpartan_700Bold,
} from '@expo-google-fonts/league-spartan';
import {
  Poppins_400Regular,
  Poppins_500Medium,
  Poppins_600SemiBold,
  useFonts,
} from '@expo-google-fonts/poppins';
import { createAsyncStoragePersister } from '@tanstack/query-async-storage-persister';
import { QueryClient } from '@tanstack/react-query';
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import * as Notifications from 'expo-notifications';
import { Stack, useRouter, useSegments } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import Storage from '@/lib/kv';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { initI18n } from '@/i18n';
import { registerForPush } from '@/lib/push';
import { REQUIRE_LOGIN } from '@/config/env';
import { useAuth } from '@/stores/auth';
import { useTheme } from '@/theme';

SplashScreen.preventAutoHideAsync().catch(() => {});

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 60_000, gcTime: 24 * 60 * 60 * 1000, retry: 1 } },
});
// Offline cache: the last successful lists/details stay readable without network.
const persister = createAsyncStoragePersister({ storage: Storage, key: 'teach.query-cache' });

export default function RootLayout() {
  const [booted, setBooted] = useState(false);
  const [fontsLoaded] = useFonts({
    LeagueSpartan_600SemiBold,
    LeagueSpartan_700Bold,
    Poppins_400Regular,
    Poppins_500Medium,
    Poppins_600SemiBold,
  });

  useEffect(() => {
    (async () => {
      await initI18n();
      await useAuth.getState().hydrate();
      setBooted(true);
    })();
  }, []);

  useEffect(() => {
    if (booted && fontsLoaded) SplashScreen.hideAsync().catch(() => {});
  }, [booted, fontsLoaded]);

  if (!booted || !fontsLoaded) return null;
  return (
    <PersistQueryClientProvider client={queryClient} persistOptions={{ persister }}>
      <Navigator />
    </PersistQueryClientProvider>
  );
}

function Navigator() {
  const { colors, dark } = useTheme();
  const { t, i18n } = useTranslation();
  const router = useRouter();
  const userId = useAuth((s) => s.session?.user.id);
  const segments = useSegments();

  // Signed-out visitors only see the sign-in / registration screens.
  useEffect(() => {
    if (REQUIRE_LOGIN && !userId && segments[0] !== '(auth)') router.replace('/(auth)/login');
  }, [userId, segments, router]);

  // Register this device for push once signed in (and again when the language changes).
  useEffect(() => {
    if (userId) void registerForPush(i18n.language);
  }, [userId, i18n.language]);

  // Tapping a notification opens the right screen.
  useEffect(() => {
    const sub = Notifications.addNotificationResponseReceivedListener((resp) => {
      const d = resp.notification.request.content.data as { screen?: string; thread_id?: number; id?: number; zoom?: string; kind?: string };
      if (d.screen === 'chat' && d.thread_id) router.push({ pathname: '/chat/[id]', params: { id: String(d.thread_id) } });
      else if (d.screen === 'quiz' && d.id) router.push({ pathname: '/quiz/[id]', params: { id: String(d.id) } });
      else if (d.kind === 'live') router.push('/(tabs)/events');
      else router.push('/notifications');
    });
    return () => sub.remove();
  }, [router]);

  return (
    <>
      <StatusBar style={dark ? 'light' : 'dark'} />
      <Stack
        screenOptions={{
          headerStyle: { backgroundColor: colors.surface },
          headerTintColor: colors.text,
          contentStyle: { backgroundColor: colors.bg },
        }}
      >
        <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
        <Stack.Screen name="(auth)" options={{ headerShown: false, presentation: 'modal' }} />
        <Stack.Screen name="account" options={{ headerShown: false }} />
        <Stack.Screen name="admin" options={{ headerShown: false }} />
        <Stack.Screen name="course/[id]" options={{ title: '', headerBackTitle: t('common.back') }} />
      </Stack>
    </>
  );
}
