const raw = process.env.EXPO_PUBLIC_API_URL ?? 'https://teach.eu.com';

/** Site base URL without trailing slash (no secret: public config only). */
export const SITE_URL = raw.replace(/\/+$/, '');

// Never talk to the API over plain HTTP in a release build (tokens would travel in clear text).
if (!__DEV__ && !SITE_URL.startsWith('https://')) {
  throw new Error('EXPO_PUBLIC_API_URL must use https:// in production builds');
}

export const API_BASE = `${SITE_URL}/wp-json/teach-app/v1`;

/** The app opens on the sign-in screen unless EXPO_PUBLIC_REQUIRE_LOGIN=false (public browsing). */
export const REQUIRE_LOGIN = process.env.EXPO_PUBLIC_REQUIRE_LOGIN !== 'false';
