import { request } from './client';
import type { AppNotification, ChatMessage, ChatThread, ChatUser, NotifPrefs } from './types';

export const fetchThreads = () => request<{ items: ChatThread[]; unread: number }>('/chat/threads');
export const fetchThread = (id: number) => request<ChatThread>(`/chat/threads/${id}`);
export const fetchMessages = (id: number, q: { after_id?: number; before_id?: number }) =>
  request<{ items: ChatMessage[]; others_last_read: number }>(`/chat/threads/${id}/messages`, { query: q });
export const sendMessage = (id: number, body: { body?: string; file?: string; file_name?: string; file_mime?: string }) =>
  request<ChatMessage>(`/chat/threads/${id}/messages`, { method: 'POST', body });
export const markRead = (id: number) => request(`/chat/threads/${id}/read`, { method: 'POST' });
export const createDirect = (userId: number) => request<ChatThread>('/chat/threads', { method: 'POST', body: { type: 'direct', user_id: userId } });
export const createGroup = (title: string, userIds: number[]) =>
  request<ChatThread>('/chat/threads', { method: 'POST', body: { type: 'group', title, user_ids: userIds } });
export const renameGroup = (id: number, title: string) => request<ChatThread>(`/chat/threads/${id}`, { method: 'POST', body: { title } });
export const addMembers = (id: number, userIds: number[]) => request<ChatThread>(`/chat/threads/${id}/members`, { method: 'POST', body: { user_ids: userIds } });
export const removeMember = (id: number, uid: number) => request<ChatThread>(`/chat/threads/${id}/members/${uid}`, { method: 'DELETE' });
export const leaveThread = (id: number) => request(`/chat/threads/${id}/leave`, { method: 'POST' });
export const deleteMessage = (id: number) => request(`/chat/messages/${id}`, { method: 'DELETE' });
export const fetchChatSettings = () => request<{ policy: string; can_group: boolean }>('/chat/settings');
export const fetchDirectory = (search: string, page: number) =>
  request<{ items: ChatUser[]; total: number }>('/users', { query: { search, page } });

export const fetchNotifications = () => request<{ items: AppNotification[]; unread: number }>('/notifications');
export const markNotificationsRead = (ids?: number[]) => request('/notifications/read', { method: 'POST', body: { ids } });
export const fetchPrefs = () => request<NotifPrefs>('/notifications/prefs');
export const savePrefs = (p: Partial<NotifPrefs>) => request<NotifPrefs>('/notifications/prefs', { method: 'POST', body: p });
export const registerPush = (token: string, platform: string, device: string, lang: string) =>
  request('/push/register', { method: 'POST', body: { token, platform, device, lang } });
export const unregisterPush = (token: string) => request('/push/unregister', { method: 'POST', body: { token } });
