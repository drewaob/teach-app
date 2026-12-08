import { Ionicons } from '@expo/vector-icons';
import { setAudioModeAsync, useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import { useEffect } from 'react';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Text } from '@/components/ui';
import { radius, spacing, useTheme } from '@/theme';

function fmt(s: number) {
  const t = Math.max(0, Math.floor(s));
  return `${Math.floor(t / 60)}:${String(t % 60).padStart(2, '0')}`;
}

/** Audio player that keeps playing in the background and with the screen locked. */
export function AudioPlayer({ url, title }: { url: string; title: string }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const player = useAudioPlayer(url);
  const status = useAudioPlayerStatus(player);
  useEffect(() => {
    void setAudioModeAsync({ playsInSilentMode: true, shouldPlayInBackground: true });
  }, []);
  const pct = status.duration > 0 ? (status.currentTime / status.duration) * 100 : 0;
  return (
    <View style={{ padding: spacing.md, gap: spacing.sm, borderRadius: radius.lg, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border }}>
      <Text variant="bodyMedium" numberOfLines={2}>{title}</Text>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md }}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={status.playing ? t('library.pause') : t('library.play')}
          onPress={() => (status.playing ? player.pause() : player.play())}
          style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' }}
        >
          <Ionicons name={status.playing ? 'pause' : 'play'} size={24} color={colors.primaryText} />
        </Pressable>
        <View style={{ flex: 1, gap: 4 }}>
          <View style={{ height: 6, borderRadius: 3, backgroundColor: colors.border, overflow: 'hidden' }}>
            <View style={{ width: `${pct}%`, height: 6, backgroundColor: colors.accent }} />
          </View>
          <Text variant="caption" muted>{fmt(status.currentTime)} / {fmt(status.duration)}</Text>
        </View>
      </View>
    </View>
  );
}
