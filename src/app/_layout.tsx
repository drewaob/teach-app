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
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import Storage from 'expo-sqlite/kv-store';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { initI18n } from '@/i18n';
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
  const { t } = useTranslation();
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
        <Stack.Screen name="course/[id]" options={{ title: '', headerBackTitle: t('common.back') }} />
      </Stack>
    </>
  );
}
