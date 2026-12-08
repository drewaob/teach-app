const raw = process.env.EXPO_PUBLIC_API_URL ?? 'https://teach.eu.com';

/** Site base URL without trailing slash (no secret: public config only). */
export const SITE_URL = raw.replace(/\/+$/, '');
export const API_BASE = `${SITE_URL}/wp-json/teach-app/v1`;
