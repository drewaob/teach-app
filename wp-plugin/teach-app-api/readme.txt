=== TEACH App API ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later

REST API for the TEACH mobile app. Namespace: /wp-json/teach-app/v1/

== Install ==
1. Upload the teach-app-api folder to wp-content/plugins/ and activate it.
2. Recommended: add to wp-config.php  define( 'TEACH_APP_JWT_SECRET', '<64+ random characters>' );
3. Settings > TEACH App API shows the status checks.

== Authentication ==
The app sends its access token in the X-Teach-Token header (Authorization headers are often stripped by shared hosting).
The token only authenticates requests to this plugin's namespace, never other plugins' routes.
Access token: 2 hours. Refresh token: 30 days, single use, stored hashed. A password change revokes all sessions.

== Endpoints (step a) ==
POST /auth/signin (alias: /auth/login), /auth/register, /auth/refresh, /auth/forgot, /auth/logout
GET  /me
GET  /me/courses   (courses the user can read, by role)
GET  /categories?lang=
GET  /courses?lang=&category=&search=&page=&per_page=
GET  /courses/{id}?lang=
POST /courses/{id}/enroll   (free courses only)

== Security ==
Login, registration, password reset and refresh are rate limited. Login failures never reveal whether the account exists.
Lesson and quiz content is never returned by the course endpoints.

== Access model ==
administrator: reads and edits every live course, no enrollment needed.
moderator: reads and edits only the courses an administrator ticks in the course edit screen (App access: moderators).
instructor (lp_teacher): reads and edits only their own courses (author or co-instructor).
student: reads only the courses they are enrolled in.
Only published, non password-protected courses and the categories that contain at least one of them are ever listed.
