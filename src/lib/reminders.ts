import * as Notifications from 'expo-notifications';
import Storage from 'expo-sqlite/kv-store';

import type { LiveSession } from '@/api/types';

const KEY = 'teach.live.reminders';
const LEAD_MS = 15 * 60 * 1000;
const CHANNEL = 'live-classes';

export async function remindersEnabled(): Promise<boolean> {
  return (await Storage.getItem(KEY)) === '1';
}

export async function setRemindersEnabled(on: boolean): Promise<boolean> {
  if (on) {
    const perm = await Notifications.requestPermissionsAsync();
    if (!perm.granted) return false;
  }
  await Storage.setItem(KEY, on ? '1' : '0');
  return true;
}

/** Replaces all live-class reminders with one local notification (15 min before) per upcoming session. */
export async function syncReminders(sessions: LiveSession[], title: (s: LiveSession) => string, body: (s: LiveSession) => string): Promise<void> {
  const scheduled = await Notifications.getAllScheduledNotificationsAsync();
  await Promise.all(scheduled.filter((n) => n.content.data?.kind === 'live').map((n) => Notifications.cancelScheduledNotificationAsync(n.identifier)));
  if (!(await remindersEnabled())) return;
  const now = Date.now();
  const upcoming = sessions.filter((s) => new Date(s.start).getTime() - LEAD_MS > now).slice(0, 50); // iOS keeps at most 64 pending
  for (const s of upcoming) {
    await Notifications.scheduleNotificationAsync({
      content: { title: title(s), body: body(s), data: { kind: 'live', zoom: s.zoom_url } },
      trigger: { type: Notifications.SchedulableTriggerInputTypes.DATE, date: new Date(new Date(s.start).getTime() - LEAD_MS), channelId: CHANNEL },
    });
  }
}
