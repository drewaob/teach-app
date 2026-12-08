# Security notes

## App
- Tokens (access + refresh) are stored in the OS keystore via expo-secure-store; nothing secret is bundled.
- API traffic is HTTPS only (release builds refuse an http:// API URL). Android backup is disabled.
- Logout clears the in-memory and on-disk query cache.
- Server HTML is rendered natively (no WebView, no script execution) after `wp_kses_post` sanitising.

## Plugin (teach-app-api)
- JWT HS256 (alg pinned, issuer + expiry checked), 2 h access / 30 d single-use refresh tokens stored hashed; password change revokes all sessions.
- Token accepted only on this plugin's routes; every route has an explicit permission_callback.
- Rate limits: login, registration, password reset, refresh. Cloudflare-aware client IP (CF-Connecting-IP trusted only from Cloudflare ranges).
- Responses are `Cache-Control: private, no-store`. Course endpoints never return lesson/quiz content.
- Known trade-off: registration answers 409 for an existing email (account enumeration), as the user needs the feedback.

## Site findings (outside this plugin, to fix by the site owner)
Checked 2026-12-08 with read-only GET requests.
1. `GET /?author=1` redirects to `/author/<admin login>/` and reveals the administrator login name.
2. `/wp-json/buddypress/v1/members` is public and returns `user_login` for members (100 returned).
3. `/wp-json/wp/v2/users` and `/wp-json/learnpress/v1/users` list users publicly (names, slugs, instructor data).
4. `/readme.html` and `/license.txt` disclose the WordPress version.
5. REST index and `/wp-json/mcp`, `/wp-json/duplicator/v1` list their routes publicly (the sensitive routes themselves answer 401).
Good: wp-login.php and xmlrpc.php sit behind Cloudflare, WooCommerce customers/orders answer 401, `.env`, `.git`, wp-config backups and uploads listing are blocked, no debug.log or Duplicator installer exposed, HSTS and nosniff are set.
