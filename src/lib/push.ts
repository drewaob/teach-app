import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';

import { registerPush } from '@/api/chat';

Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

let current: string | null = null;
export const currentPushToken = () => current;

/** Asks for permission and registers this device's Expo push token. Silent when unsupported (simulator, Expo Go on Android). */
export async function registerForPush(lang: string): Promise<void> {
  try {
    if (!Device.isDevice) return;
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', { name: 'default', importance: Notifications.AndroidImportance.HIGH });
      await Notifications.setNotificationChannelAsync('live-classes', { name: 'live-classes', importance: Notifications.AndroidImportance.HIGH });
    }
    const existing = await Notifications.getPermissionsAsync();
    const granted = existing.granted || (await Notifications.requestPermissionsAsync()).granted;
    if (!granted) return;
    const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId ?? Constants.easConfig?.projectId;
    if (!projectId) return;
    const token = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
    current = token;
    await registerPush(token, Platform.OS, Device.modelName ?? '', lang);
  } catch {
    // Push is optional: the app works without it.
  }
}
