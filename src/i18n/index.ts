import i18n from 'i18next';
import { DevSettings, I18nManager } from 'react-native';
import { initReactI18next } from 'react-i18next';
import * as Localization from 'expo-localization';
import * as Updates from 'expo-updates';
import Storage from 'expo-sqlite/kv-store';

import en from '../../locales/en.json';
import fr from '../../locales/fr.json';
import ar from '../../locales/ar.json';

export const LANGUAGES = ['en', 'fr', 'ar'] as const;
export type Lang = (typeof LANGUAGES)[number];

const STORAGE_KEY = 'teach.language';

export function isLang(value: unknown): value is Lang {
  return typeof value === 'string' && (LANGUAGES as readonly string[]).includes(value);
}

export function isRtl(lang: Lang): boolean {
  return lang === 'ar';
}

export function detectDeviceLanguage(): Lang {
  const code = Localization.getLocales()[0]?.languageCode;
  return isLang(code) ? code : 'en';
}

export async function initI18n(): Promise<Lang> {
  const saved = await Storage.getItem(STORAGE_KEY);
  const lang: Lang = isLang(saved) ? saved : detectDeviceLanguage();

  if (!i18n.isInitialized) {
    await i18n.use(initReactI18next).init({
      resources: { en: { translation: en }, fr: { translation: fr }, ar: { translation: ar } },
      lng: lang,
      fallbackLng: 'en',
      interpolation: { escapeValue: false },
    });
  }
  // Keep the native layout direction in sync (takes effect after a restart).
  I18nManager.allowRTL(true);
  if (I18nManager.isRTL !== isRtl(lang)) {
    I18nManager.forceRTL(isRtl(lang));
  }
  return lang;
}

/** Changes the app language; restarts the JS bundle when the text direction flips. */
export async function setLanguage(lang: Lang): Promise<void> {
  await Storage.setItem(STORAGE_KEY, lang);
  await i18n.changeLanguage(lang);
  const needsRestart = I18nManager.isRTL !== isRtl(lang);
  I18nManager.allowRTL(true);
  I18nManager.forceRTL(isRtl(lang));
  if (needsRestart) {
    try {
      await Updates.reloadAsync();
    } catch {
      DevSettings.reload();
    }
  }
}

export function currentLang(): Lang {
  return isLang(i18n.language) ? i18n.language : 'en';
}

export default i18n;
