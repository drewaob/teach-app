import { Ionicons } from '@expo/vector-icons';
import { useVideoPlayer, VideoView } from 'expo-video';
import { Directory, File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import * as WebBrowser from 'expo-web-browser';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, useWindowDimensions, View } from 'react-native';
import { WebView } from 'react-native-webview';
import YoutubePlayer from 'react-native-youtube-iframe';
import { useTranslation } from 'react-i18next';

import type { MediaBlock } from '@/api/types';
import { AudioPlayer } from '@/components/AudioPlayer';
import { ErrorText, Text } from '@/components/ui';
import { spacing, useTheme } from '@/theme';

function Video({ url }: { url: string }) {
  const { width } = useWindowDimensions();
  const player = useVideoPlayer(url);
  const w = width - spacing.lg * 2;
  return <VideoView player={player} style={{ width: w, height: (w * 9) / 16, borderRadius: 12 }} nativeControls allowsPictureInPicture />;
}

function Vimeo({ url }: { url: string }) {
  const { width } = useWindowDimensions();
  const w = width - spacing.lg * 2;
  return (
    <View style={{ width: w, height: (w * 9) / 16, borderRadius: 12, overflow: 'hidden' }}>
      <WebView source={{ uri: url }} allowsFullscreenVideo javaScriptEnabled originWhitelist={['https://*']} />
    </View>
  );
}

const ICONS: Record<string, keyof typeof Ionicons.glyphMap> = {
  pdf: 'document-text',
  drive: 'logo-google',
  audio: 'musical-notes',
  file: 'document-attach',
  link: 'link',
  embed: 'globe-outline',
};

function ResourceRow({ media }: { media: MediaBlock }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);
  const fallback = media.type === 'pdf' ? 'PDF' : media.url.replace(/^https?:\/\/(www\.)?/, '').slice(0, 40);
  const name = media.title || fallback;
  const downloadable = media.type === 'pdf' || media.type === 'audio' || media.type === 'file' || !!media.download_url;

  function open() {
    if (media.type === 'pdf') router.push({ pathname: '/viewer', params: { url: media.url, title: name, kind: 'pdf' } });
    else if (media.type === 'audio' || media.type === 'file') void WebBrowser.openBrowserAsync(media.url);
    else router.push({ pathname: '/viewer', params: { url: media.url, title: name } });
  }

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
    <View style={{ backgroundColor: colors.surface, borderRadius: 14, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' }}>
      <Pressable accessibilityRole="button" accessibilityLabel={`${t('lesson.openFile')}: ${name}`} onPress={open} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, minHeight: 56 }}>
        <View style={{ width: 40, height: 40, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg }}>
          <Ionicons name={ICONS[media.type] ?? 'link'} size={22} color={colors.accent} />
        </View>
        <Text variant="bodyMedium" style={{ flex: 1 }} numberOfLines={3}>
          {name}
        </Text>
        <Ionicons name="chevron-forward" size={18} color={colors.muted} />
      </Pressable>
      {downloadable ? (
        <Pressable accessibilityRole="button" onPress={download} disabled={busy} style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'center', justifyContent: 'center', minHeight: 44, borderTopWidth: 1, borderTopColor: colors.border }}>
          <Ionicons name="download-outline" size={18} color={colors.primary} />
          <Text variant="caption" style={{ color: colors.primary, fontWeight: '600' }}>
            {busy ? '…' : t('lesson.download')}
          </Text>
        </Pressable>
      ) : null}
      {error ? <View style={{ padding: spacing.sm }}><ErrorText>{t('lesson.downloadFailed')}</ErrorText></View> : null}
    </View>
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
          case 'audio':
            return <AudioPlayer key={key} url={m.url} title={m.title || 'Audio'} />;
          case 'vimeo':
            return <Vimeo key={key} url={m.url} />;
          default:
            return <ResourceRow key={key} media={m} />;
        }
      })}
    </View>
  );
}
