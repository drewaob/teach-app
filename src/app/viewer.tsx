import { Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Platform, View } from 'react-native';
import { WebView } from 'react-native-webview';
import { useTranslation } from 'react-i18next';

import { Button, ErrorState } from '@/components/ui';
import { useTheme } from '@/theme';

/** In-app viewer for PDFs and web pages. iOS renders PDFs natively; Android goes through the Google viewer. */
export default function Viewer() {
  const { url, title, kind } = useLocalSearchParams<{ url: string; title?: string; kind?: string }>();
  const { colors } = useTheme();
  const { t } = useTranslation();
  const [failed, setFailed] = useState(false);
  const [loading, setLoading] = useState(true);
  const target =
    kind === 'pdf' && Platform.OS === 'android'
      ? `https://docs.google.com/gview?embedded=1&url=${encodeURIComponent(String(url))}`
      : String(url);
  if (failed) return <ErrorState onRetry={() => setFailed(false)} />;
  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Stack.Screen options={{ title: title ?? '' }} />
      <WebView
        source={{ uri: target }}
        onLoadEnd={() => setLoading(false)}
        onError={() => setFailed(true)}
        onHttpError={() => setFailed(true)}
        allowsFullscreenVideo
        startInLoadingState
        renderLoading={() => <ActivityIndicator style={{ flex: 1 }} color={colors.primary} />}
      />
      {loading ? null : <View />}
    </View>
  );
}
