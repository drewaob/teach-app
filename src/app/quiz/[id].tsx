import { Stack } from 'expo-router';
import { View } from 'react-native';

import { Text } from '@/components/ui';

// Replaced by the full exam screen in the next step.
export default function QuizPlaceholder() {
  return (
    <View style={{ flex: 1, justifyContent: 'center', padding: 24 }}>
      <Stack.Screen options={{ title: '' }} />
      <Text>…</Text>
    </View>
  );
}
