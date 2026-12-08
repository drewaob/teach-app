# TEACH — mobile app

Native app (Expo + TypeScript) for https://teach.eu.com, plus the WordPress plugin it talks to.

- `src/`, `locales/` — the app (EN / FR / AR, RTL)
- `wp-plugin/teach-app-api/` — WordPress plugin exposing `/wp-json/teach-app/v1/`

## Run the app
```bash
cp .env.example .env      # EXPO_PUBLIC_API_URL=https://teach.eu.com
npm install
npx expo start            # scan with Expo Go
```

## Checks
```bash
npm run typecheck
npm test
php wp-plugin/teach-app-api/tests/run.php
```

## Secrets
Nothing secret is committed. Test credentials go in `.env.local` (git-ignored). The plugin's JWT secret lives in `wp-config.php`.

## Notes
- Purchases are not available in the app (store rules): paid courses bought on the website unlock automatically.
- Step (a) needs the plugin installed on the site: copy `wp-plugin/teach-app-api` to `wp-content/plugins/`.
