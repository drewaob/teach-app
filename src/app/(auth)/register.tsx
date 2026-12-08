import * as DocumentPicker from 'expo-document-picker';
import { readAsStringAsync, EncodingType } from 'expo-file-system/legacy';
import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { Alert, FlatList, Modal, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { apply, type ApplyFile } from '@/api/auth';
import { ApiError } from '@/api/client';
import { AuthLayoutShell, authErrorMessage } from '@/components/AuthForm';
import { Button, Chip, ErrorText, Screen, Text, TextField } from '@/components/ui';
import { COUNTRY_CODES, COUNTRY_FALLBACK } from '@/data/countries';
import { currentLang } from '@/i18n';
import { spacing } from '@/theme';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const USER_RE = /^[A-Za-z0-9._-]{3,60}$/;
const DOB_RE = /^\d{4}-\d{2}-\d{2}$/;
const MAX_BYTES = 5 * 1024 * 1024;

// Values are sent exactly as the site's registration form stores them.
const GENDERS = [
  { value: 'Male', key: 'male' },
  { value: 'Female', key: 'female' },
  { value: 'Prefer not to say', key: 'noSay' },
];
const EMPLOYMENT = [
  { value: 'Employed', key: 'Employed' },
  { value: 'Undergraduate  Student', key: 'UG' },
  { value: 'Postgraduate  Student', key: 'PG' },
  { value: 'Unemployed', key: 'Unemployed' },
  { value: 'Retired', key: 'Retired' },
  { value: 'Self-Employed', key: 'Self-Employed' },
];

function validDob(v: string): boolean {
  if (!DOB_RE.test(v)) return false;
  const d = new Date(`${v}T00:00:00Z`);
  return !Number.isNaN(d.getTime()) && d.toISOString().slice(0, 10) === v && d.getTime() < Date.now();
}

export function countryName(code: string, lang: string): string {
  try {
    const n = new Intl.DisplayNames([lang], { type: 'region' }).of(code);
    if (n && n !== code) return n;
  } catch {
    /* fall through */
  }
  return COUNTRY_FALLBACK[code] ?? code;
}

function Section({ title }: { title: string }) {
  return (
    <Text variant="heading" style={{ marginTop: spacing.sm }}>
      {title}
    </Text>
  );
}

function FilePick({ label, file, error, onPick }: { label: string; file?: ApplyFile; error?: string; onPick: () => void }) {
  const { t } = useTranslation();
  return (
    <View style={{ gap: spacing.xs }}>
      <Text variant="caption" muted>
        {label}
      </Text>
      <Button label={file ? `${t('apply.chosen')} · ${file.name}` : t('apply.choose')} variant="outline" onPress={onPick} />
      <Text variant="caption" muted>
        {t('apply.fileHint')}
      </Text>
      {error ? <ErrorText>{error}</ErrorText> : null}
    </View>
  );
}

export default function RegisterScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const lang = currentLang();
  const [f, setF] = useState({
    username: '', email: '', password: '', password2: '', gender: '', first_name: '', last_name: '',
    dob: '', address: '', city: '', country: '', phone: '', employment: '',
  });
  const [idFile, setIdFile] = useState<ApplyFile>();
  const [degreeFile, setDegreeFile] = useState<ApplyFile>();
  const [terms, setTerms] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [done, setDone] = useState(false);
  const [pickingCountry, setPickingCountry] = useState(false);
  const [query, setQuery] = useState('');
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));

  const countries = useMemo(
    () => COUNTRY_CODES.map((c) => ({ code: c, name: countryName(c, lang) })).sort((a, b) => a.name.localeCompare(b.name, lang)),
    [lang],
  );
  const shown = useMemo(() => {
    const q = query.trim().toLowerCase();
    return q ? countries.filter((c) => c.name.toLowerCase().includes(q)) : countries;
  }, [countries, query]);

  const req = (v: string) => (submitted && !v.trim() ? t('auth.required') : undefined);
  const errs = {
    username: submitted && !USER_RE.test(f.username) ? t('apply.usernameInvalid') : undefined,
    email: submitted && !EMAIL_RE.test(f.email.trim()) ? t('apply.emailInvalid') : undefined,
    password: submitted && f.password.length < 10 ? t('apply.passwordShort') : undefined,
    password2: submitted && f.password2 !== f.password ? t('apply.passwordMismatch') : undefined,
    dob: submitted && !validDob(f.dob) ? t('apply.dobInvalid') : undefined,
  };
  const valid =
    USER_RE.test(f.username) && EMAIL_RE.test(f.email.trim()) && f.password.length >= 10 && f.password2 === f.password &&
    f.gender && f.employment && f.country && validDob(f.dob) && terms && !!idFile && !!degreeFile &&
    [f.first_name, f.last_name, f.address, f.city, f.phone].every((v) => v.trim());

  async function toFile(uri: string, name: string, size?: number): Promise<ApplyFile | undefined> {
    if (size && size > MAX_BYTES) return void Alert.alert(t('apply.fileInvalid'));
    const data = await readAsStringAsync(uri, { encoding: EncodingType.Base64 });
    if (data.length > MAX_BYTES * 1.37) return void Alert.alert(t('apply.fileInvalid'));
    return { name, data };
  }

  function pick(set: (f: ApplyFile) => void) {
    const fromPdf = async () => {
      const res = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'image/jpeg', 'image/png'], copyToCacheDirectory: true });
      if (res.canceled) return;
      const a = res.assets[0];
      const file = await toFile(a.uri, a.name, a.size);
      if (file) set(file);
    };
    const fromPhoto = async () => {
      const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
      if (res.canceled) return;
      const img = await ImageManipulator.manipulateAsync(res.assets[0].uri, [{ resize: { width: 1800 } }], { compress: 0.8, format: ImageManipulator.SaveFormat.JPEG, base64: true });
      const file = img.base64 ? { name: 'document.jpg', data: img.base64 } : undefined;
      if (file && file.data.length <= MAX_BYTES * 1.37) set(file);
      else Alert.alert(t('apply.fileInvalid'));
    };
    Alert.alert(t('apply.choose'), undefined, [
      { text: 'PDF / JPG / PNG', onPress: () => void fromPdf() },
      { text: t('chat.photo', { defaultValue: 'Photo' }), onPress: () => void fromPhoto() },
      { text: t('common.cancel', { defaultValue: 'Cancel' }), style: 'cancel' },
    ]);
  }

  async function submit() {
    setSubmitted(true);
    if (!valid || !idFile || !degreeFile) return;
    setBusy(true);
    setError(undefined);
    try {
      await apply({
        ...f,
        username: f.username.trim(),
        email: f.email.trim(),
        first_name: f.first_name.trim(),
        last_name: f.last_name.trim(),
        terms,
        id_file: idFile,
        degree_file: degreeFile,
      });
      setDone(true);
    } catch (e) {
      const fields = e instanceof ApiError ? e.data?.fields : undefined;
      setError(fields && (fields.id_file || fields.degree_file) ? t('apply.fileInvalid') : authErrorMessage(e, t));
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <AuthLayoutShell title={t('apply.sent')}>
        <Text>{t('apply.sentBody')}</Text>
        <Button label={t('apply.backToLogin')} onPress={() => router.replace('/(auth)/login')} />
      </AuthLayoutShell>
    );
  }

  return (
    <AuthLayoutShell title={t('apply.title')}>
      <View style={{ gap: spacing.md }}>
        <Text muted>{t('apply.intro')}</Text>

        <Section title={t('apply.account')} />
        <TextField label={t('apply.username')} value={f.username} onChangeText={set('username')} autoCapitalize="none" autoCorrect={false} autoComplete="username-new" error={errs.username} />
        <TextField label={t('apply.email')} value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" error={errs.email} />
        <TextField label={t('apply.password')} value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="new-password" textContentType="newPassword" error={errs.password} />
        <TextField label={t('apply.password2')} value={f.password2} onChangeText={set('password2')} secureTextEntry autoComplete="new-password" error={errs.password2} />

        <Section title={t('apply.personal')} />
        <TextField label={t('apply.firstName')} value={f.first_name} onChangeText={set('first_name')} autoComplete="given-name" error={req(f.first_name)} />
        <TextField label={t('apply.lastName')} value={f.last_name} onChangeText={set('last_name')} autoComplete="family-name" error={req(f.last_name)} />
        <Text variant="caption" muted>{t('apply.gender')}</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
          {GENDERS.map((g) => (
            <Chip key={g.value} label={t(`apply.${g.key}`)} selected={f.gender === g.value} onPress={() => set('gender')(g.value)} />
          ))}
        </View>
        {submitted && !f.gender ? <ErrorText>{t('auth.required')}</ErrorText> : null}
        <TextField label={t('apply.dob')} value={f.dob} onChangeText={set('dob')} keyboardType="numbers-and-punctuation" placeholder="1990-05-31" error={errs.dob} />
        <Text variant="caption" muted>{t('apply.employment')}</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
          {EMPLOYMENT.map((g) => (
            <Chip key={g.value} label={t(`apply.${g.key}`)} selected={f.employment === g.value} onPress={() => set('employment')(g.value)} />
          ))}
        </View>
        {submitted && !f.employment ? <ErrorText>{t('auth.required')}</ErrorText> : null}

        <Section title={t('apply.contact')} />
        <TextField label={t('apply.address')} value={f.address} onChangeText={set('address')} autoComplete="street-address" error={req(f.address)} />
        <TextField label={t('apply.city')} value={f.city} onChangeText={set('city')} error={req(f.city)} />
        <Text variant="caption" muted>{t('apply.country')}</Text>
        <Button label={f.country ? countryName(f.country, lang) : t('apply.pickCountry')} variant="outline" onPress={() => setPickingCountry(true)} />
        {submitted && !f.country ? <ErrorText>{t('auth.required')}</ErrorText> : null}
        <TextField label={t('apply.phone')} value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" autoComplete="tel" error={req(f.phone)} />

        <Section title={t('apply.documents')} />
        <FilePick label={t('apply.idFile')} file={idFile} onPick={() => pick(setIdFile)} error={submitted && !idFile ? t('auth.required') : undefined} />
        <FilePick label={t('apply.degreeFile')} file={degreeFile} onPick={() => pick(setDegreeFile)} error={submitted && !degreeFile ? t('auth.required') : undefined} />

        <Pressable
          accessibilityRole="checkbox"
          accessibilityState={{ checked: terms }}
          onPress={() => setTerms((v) => !v)}
          style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 44 }}
        >
          <Text style={{ fontSize: 22 }}>{terms ? '☑' : '☐'}</Text>
          <Text style={{ flex: 1 }}>{t('apply.terms')}</Text>
        </Pressable>
        {submitted && !terms ? <ErrorText>{t('auth.required')}</ErrorText> : null}

        {error ? <ErrorText>{error}</ErrorText> : null}
        <Button label={t('apply.submit')} variant="accent" onPress={submit} loading={busy} />
        <Button label={`${t('auth.haveAccount')} ${t('auth.login')}`} variant="outline" onPress={() => router.replace('/(auth)/login')} />
      </View>

      <Modal visible={pickingCountry} animationType="slide" onRequestClose={() => setPickingCountry(false)}>
        <Screen edges={['top', 'bottom', 'left', 'right']}>
          <View style={{ padding: spacing.md, gap: spacing.sm, flex: 1 }}>
            <TextField label={t('apply.search')} value={query} onChangeText={setQuery} autoCorrect={false} />
            <FlatList
              data={shown}
              keyExtractor={(c) => c.code}
              keyboardShouldPersistTaps="handled"
              renderItem={({ item }) => (
                <Pressable
                  accessibilityRole="button"
                  onPress={() => { set('country')(item.code); setPickingCountry(false); setQuery(''); }}
                  style={{ minHeight: 44, justifyContent: 'center' }}
                >
                  <Text style={{ fontWeight: item.code === f.country ? '700' : '400' }}>{item.name}</Text>
                </Pressable>
              )}
            />
            <Button label={t('common.back')} variant="outline" onPress={() => setPickingCountry(false)} />
          </View>
        </Screen>
      </Modal>
    </AuthLayoutShell>
  );
}
