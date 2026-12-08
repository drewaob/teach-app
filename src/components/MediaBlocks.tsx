import { Ionicons } from '@expo/vector-icons';
import { useVideoPlayer, VideoView } from 'expo-video';
import { Directory, File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import * as WebBrowser from 'expo-web-browser';
import { useState } from 'react';
import { useWindowDimensions, View } from 'react-native';
import { WebView } from 'react-native-webview';
import YoutubePlayer from 'react-native-youtube-iframe';
import { useTranslation } from 'react-i18next';

import type { MediaBlock } from '@/api/types';
import { Button, Card, ErrorText, Text } from '@/components/ui';
import { spacing, useTheme } from '@/theme';

function Video({ url }: { url: string }) {
  const { width } = useWindowDimensions();
  const player = useVideoPlayer(url);
  const w = width - spacing.lg * 2;
  return <VideoView player={player} style={{ width: w, height: (w * 9) / 16, borderRadius: 12 }} nativeControls allowsPictureInPicture />;
}

function Embed({ url }: { url: string }) {
  const { width } = useWindowDimensions();
  const w = width - spacing.lg * 2;
  return (
    <View style={{ width: w, height: (w * 9) / 16, borderRadius: 12, overflow: 'hidden' }}>
      <WebView source={{ uri: url }} allowsFullscreenVideo javaScriptEnabled originWhitelist={['https://*']} />
    </View>
  );
}

function FileCard({ media }: { media: MediaBlock }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const name = media.title || (media.type === 'audio' ? '♪' : 'PDF');

  async function download() {
    setBusy(true);
    setError(false);
    try {
      const dir = new Directory(Paths.cache, 'downloads');
      if (!dir.exists) dir.create();
      const file = await File.downloadFileAsync(media.download_url ?? media.url, dir, { idempotent: true });
      if (await Sharing.isAvailableAsync()) await Sharing.shareAsync(file.uri);
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card style={{ padding: spacing.md, gap: spacing.sm }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
        <Ionicons name={media.type === 'audio' ? 'musical-notes-outline' : 'document-text-outline'} size={24} color={colors.accent} />
        <Text variant="bodyMedium" style={{ flex: 1 }} numberOfLines={2}>
          {name}
        </Text>
      </View>
      <View style={{ flexDirection: 'row', gap: spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Button label={t('lesson.openFile')} onPress={() => WebBrowser.openBrowserAsync(media.url)} />
        </View>
        {media.type !== 'drive' || media.download_url ? (
          <View style={{ flex: 1 }}>
            <Button label={t('lesson.download')} variant="outline" loading={busy} onPress={download} />
          </View>
        ) : null}
      </View>
      {error ? <ErrorText>{t('lesson.downloadFailed')}</ErrorText> : null}
    </Card>
  );
}

export function MediaBlocks({ media }: { media: MediaBlock[] }) {
  const { width } = useWindowDimensions();
  return (
    <View style={{ gap: spacing.md }}>
      {media.map((m, i) => {
        const key = `${m.type}-${m.id ?? m.url}-${i}`;
        switch (m.type) {
          case 'youtube':
            return <YoutubePlayer key={key} height={((width - spacing.lg * 2) * 9) / 16} width={width - spacing.lg * 2} videoId={m.id ?? ''} />;
          case 'video':
            return <Video key={key} url={m.url} />;
          case 'vimeo':
          case 'embed':
            return <Embed key={key} url={m.url} />;
          default:
            return <FileCard key={key} media={m} />;
        }
      })}
    </View>
  );
}
