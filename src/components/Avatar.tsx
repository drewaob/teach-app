import { Image } from 'expo-image';
import { View } from 'react-native';

import { Text } from '@/components/ui';
import { useTheme } from '@/theme';

export function Avatar({ uri, name, size = 44 }: { uri: string | null; name: string; size?: number }) {
  const { colors } = useTheme();
  if (uri) return <Image source={{ uri }} style={{ width: size, height: size, borderRadius: size / 2 }} accessibilityIgnoresInvertColors />;
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' }}>
      <Text variant="bodyMedium" style={{ color: colors.primaryText }}>{(name.trim()[0] ?? '?').toUpperCase()}</Text>
    </View>
  );
}
