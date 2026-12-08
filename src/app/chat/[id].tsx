import { Ionicons } from '@expo/vector-icons';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { RecordingPresets, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder } from 'expo-audio';
import * as DocumentPicker from 'expo-document-picker';
import { Directory, File, Paths } from 'expo-file-system';
import { readAsStringAsync, EncodingType } from 'expo-file-system/legacy';
import { Image } from 'expo-image';
import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import * as Sharing from 'expo-sharing';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, FlatList, KeyboardAvoidingView, Platform, Pressable, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/client';
import { deleteMessage, fetchMessages, fetchThread, markRead, sendMessage } from '@/api/chat';
import type { ChatMessage } from '@/api/types';
import { API_BASE } from '@/config/env';
import { ErrorState, ErrorText, LoadingState, Text } from '@/components/ui';
import { currentLang } from '@/i18n';
import { decodeEntities } from '@/lib/text';
import { useAuth } from '@/stores/auth';
import { radius, spacing, useTheme } from '@/theme';

function Bubble({ m, mine, name, showName, onDelete, onOpenFile }: { m: ChatMessage; mine: boolean; name: string; showName: boolean; onDelete: () => void; onOpenFile: () => void }) {
  const { colors } = useTheme();
  const { t, i18n } = useTranslation();
  const bg = mine ? colors.primary : colors.surface;
  const fg = mine ? colors.primaryText : colors.text;
  return (
    <Pressable
      onLongPress={mine && !m.deleted ? onDelete : undefined}
      accessibilityHint={mine ? t('chat.deleteMessage') : undefined}
      style={{ alignSelf: mine ? 'flex-end' : 'flex-start', maxWidth: '82%', padding: spacing.sm + 2, borderRadius: radius.lg, backgroundColor: bg, borderWidth: mine ? 0 : 1, borderColor: colors.border, gap: 4 }}
    >
      {showName && !mine ? <Text variant="caption" style={{ color: colors.accent, fontWeight: '700' }}>{decodeEntities(name)}</Text> : null}
      {m.deleted ? (
        <Text variant="caption" style={{ color: fg, fontStyle: 'italic' }}>{t('chat.deleted')}</Text>
      ) : (
        <>
          {m.type !== 'text' && m.file ? (
            <Pressable accessibilityRole="button" accessibilityLabel={t('chat.openFile')} onPress={onOpenFile} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 36 }}>
              <Ionicons name={m.type === 'image' ? 'image-outline' : m.type === 'audio' ? 'mic-outline' : 'document-text-outline'} size={22} color={fg} />
              <Text style={{ color: fg, flexShrink: 1 }} numberOfLines={2}>{m.type === 'audio' ? t('chat.voice') : m.type === 'image' ? t('chat.photo') : m.file.name}</Text>
            </Pressable>
          ) : null}
          {m.body ? <Text style={{ color: fg }}>{m.body}</Text> : null}
        </>
      )}
      <Text variant="caption" style={{ color: fg, opacity: 0.65, alignSelf: 'flex-end' }}>
        {new Intl.DateTimeFormat(i18n.language, { hour: '2-digit', minute: '2-digit' }).format(new Date(m.created_at))}
      </Text>
    </Pressable>
  );
}

export default function ChatScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const threadId = Number(id);
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const me = useAuth((s) => s.session?.user.id ?? 0);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const [failed, setFailed] = useState(false);
  const [recording, setRecording] = useState(false);
  const [othersRead, setOthersRead] = useState(0);
  const lastId = useRef(0);
  const list = useRef<FlatList<ChatMessage>>(null);
  const recorder = useAudioRecorder(RecordingPresets.HIGH_QUALITY);

  const thread = useQuery({ queryKey: ['thread', threadId], queryFn: () => fetchThread(threadId) });
  const nameOf = useCallback((uid: number) => thread.data?.members.find((m) => m.id === uid)?.name ?? '', [thread.data]);

  const merge = useCallback((items: ChatMessage[]) => {
    if (!items.length) return;
    setMessages((prev) => {
      const map = new Map(prev.map((m) => [m.id, m]));
      items.forEach((m) => map.set(m.id, m));
      const next = [...map.values()].sort((a, b) => a.id - b.id);
      lastId.current = next[next.length - 1].id;
      return next;
    });
  }, []);

  const poll = useCallback(async () => {
    try {
      const r = await fetchMessages(threadId, lastId.current ? { after_id: lastId.current } : {});
      setOthersRead(r.others_last_read);
      if (r.items.length) {
        merge(r.items);
        void markRead(threadId).then(() => qc.invalidateQueries({ queryKey: ['threads'] }));
      }
    } catch {
      // Transient network errors are ignored: the next poll retries.
    }
  }, [threadId, merge, qc]);

  useEffect(() => {
    void poll();
    const idt = setInterval(poll, 4000);
    return () => clearInterval(idt);
  }, [poll]);
  useEffect(() => {
    void markRead(threadId).then(() => qc.invalidateQueries({ queryKey: ['threads'] })).catch(() => {});
  }, [threadId, qc]);

  async function send(payload: { body?: string; file?: string; file_name?: string; file_mime?: string }) {
    setSending(true);
    setFailed(false);
    try {
      const m = await sendMessage(threadId, payload);
      merge([m]);
      setText('');
      void qc.invalidateQueries({ queryKey: ['threads'] });
      setTimeout(() => list.current?.scrollToEnd({ animated: true }), 100);
    } catch {
      setFailed(true);
    } finally {
      setSending(false);
    }
  }

  async function pickImage() {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
    if (res.canceled) return;
    const small = await ImageManipulator.manipulateAsync(res.assets[0].uri, [{ resize: { width: 1280 } }], { compress: 0.75, format: ImageManipulator.SaveFormat.JPEG, base64: true });
    await send({ file: small.base64 ?? '', file_name: 'photo.jpg', file_mime: 'image/jpeg' });
  }
  async function pickPdf() {
    const res = await DocumentPicker.getDocumentAsync({ type: 'application/pdf', copyToCacheDirectory: true });
    if (res.canceled) return;
    const a = res.assets[0];
    if (a.size && a.size > 6 * 1024 * 1024) return setFailed(true);
    const b64 = await readAsStringAsync(a.uri, { encoding: EncodingType.Base64 });
    await send({ file: b64, file_name: a.name, file_mime: 'application/pdf' });
  }
  async function toggleRecord() {
    if (!recording) {
      const perm = await requestRecordingPermissionsAsync();
      if (!perm.granted) return;
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await recorder.prepareToRecordAsync();
      recorder.record();
      setRecording(true);
    } else {
      await recorder.stop();
      setRecording(false);
      await setAudioModeAsync({ allowsRecording: false });
      if (recorder.uri) {
        const b64 = await readAsStringAsync(recorder.uri, { encoding: EncodingType.Base64 });
        await send({ file: b64, file_name: 'voice.m4a', file_mime: 'audio/mp4' });
      }
    }
  }

  async function openFile(m: ChatMessage) {
    try {
      const token = useAuth.getState().session?.accessToken ?? '';
      const dir = new Directory(Paths.cache, 'chat');
      if (!dir.exists) dir.create();
      const f = await File.downloadFileAsync(`${API_BASE}/chat/messages/${m.id}/file?lang=${currentLang()}`, dir, { headers: { 'X-Teach-Token': token }, idempotent: true });
      if (m.type === 'image') router.push({ pathname: '/viewer', params: { url: f.uri, title: m.file?.name ?? '' } });
      else if (await Sharing.isAvailableAsync()) await Sharing.shareAsync(f.uri);
    } catch {
      setFailed(true);
    }
  }

  function remove(m: ChatMessage) {
    Alert.alert(t('chat.deleteMessage'), undefined, [
      { text: t('common.cancel'), style: 'cancel' },
      { text: t('chat.deleteMessage'), style: 'destructive', onPress: () => void deleteMessage(m.id).then(() => merge([{ ...m, deleted: true, body: '', file: null }])) },
    ]);
  }

  if (thread.isError && thread.error instanceof ApiError && thread.error.status === 404) return <ErrorState onRetry={() => router.back()} />;
  if (thread.isPending) return <LoadingState />;
  const th = thread.data;
  if (!th) return <ErrorState onRetry={() => thread.refetch()} />;
  const lastMine = [...messages].reverse().find((m) => m.user_id === me);

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: colors.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
      <Stack.Screen
        options={{
          title: decodeEntities(th.title),
          headerRight: () =>
            th.type === 'group' ? (
              <Pressable accessibilityRole="button" accessibilityLabel={t('chat.members')} onPress={() => router.push({ pathname: '/chat/info/[id]', params: { id: String(threadId) } })} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
                <Ionicons name="information-circle-outline" size={26} color={colors.primary} />
              </Pressable>
            ) : null,
        }}
      />
      <FlatList
        ref={list}
        data={messages}
        keyExtractor={(m) => String(m.id)}
        contentContainerStyle={{ padding: spacing.md, gap: spacing.sm }}
        onContentSizeChange={() => list.current?.scrollToEnd({ animated: false })}
        renderItem={({ item }) => (
          <View>
            <Bubble m={item} mine={item.user_id === me} name={nameOf(item.user_id)} showName={th.type === 'group'} onDelete={() => remove(item)} onOpenFile={() => void openFile(item)} />
            {item.id === lastMine?.id && th.type === 'direct' && othersRead >= item.id ? (
              <Text variant="caption" muted style={{ alignSelf: 'flex-end', marginTop: 2 }}>{t('chat.seen')}</Text>
            ) : null}
          </View>
        )}
      />
      {failed ? <View style={{ paddingHorizontal: spacing.md }}><ErrorText>{t('chat.sendFailed')}</ErrorText></View> : null}
      <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: spacing.xs, padding: spacing.sm, backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border }}>
        <IconBtn name="image-outline" label={t('chat.attachImage')} onPress={pickImage} />
        <IconBtn name="document-attach-outline" label={t('chat.attachFile')} onPress={pickPdf} />
        <TextInput
          value={text}
          onChangeText={setText}
          placeholder={t('chat.typeMessage')}
          placeholderTextColor={colors.muted}
          multiline
          maxLength={2000}
          accessibilityLabel={t('chat.typeMessage')}
          style={{ flex: 1, minHeight: 44, maxHeight: 120, paddingHorizontal: spacing.md, paddingVertical: 10, borderRadius: 22, borderWidth: 1, borderColor: colors.border, color: colors.text, backgroundColor: colors.bg, textAlign: 'auto' }}
        />
        {text.trim() ? (
          <IconBtn name="send" label={t('chat.send')} color={colors.accent} disabled={sending} onPress={() => send({ body: text.trim() })} />
        ) : (
          <IconBtn name={recording ? 'stop-circle' : 'mic-outline'} label={recording ? t('chat.stopRecord') : t('chat.record')} color={recording ? colors.error : colors.primary} onPress={toggleRecord} />
        )}
      </View>
    </KeyboardAvoidingView>
  );
}

function IconBtn({ name, label, onPress, color, disabled }: { name: keyof typeof Ionicons.glyphMap; label: string; onPress: () => void; color?: string; disabled?: boolean }) {
  const { colors } = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} disabled={disabled} onPress={onPress} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center', opacity: disabled ? 0.5 : 1 }}>
      <Ionicons name={name} size={26} color={color ?? colors.primary} />
    </Pressable>
  );
}
