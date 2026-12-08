# TEACH site audit (public pass)

Method: read-only public requests (REST index, public listings, public HTML of key pages). Nothing behind a login was
read: no account works from the build environment. Everything marked "to confirm" needs the Diagnostics export
(wp-admin > TEACH app > Diagnostics) or a screen recording of the logged-in site.

## How the site is built (confirmed)
- WordPress + Elementor theme, Cloudflare in front. Menu: About us (Our objectives, Academy structure, Instructors),
  All courses, Applicants (Guidance to studies, Certificate, Diploma, Panarion, High Diploma, Master Studies),
  Coptic Library, JCS, Contact, Donate, Login/Register.
- Plugins seen through REST namespaces: LearnPress 4.4.5 (+ add-ons: content drip, gradebook, certificates, zoom,
  google), WooCommerce (+ PayPal), BuddyPress (+ Better Messages: post type `bpbm-chat`), The Events Calendar,
  Quiz & Survey Master (QSM), WPML (EN/FR/AR), Yoast, Jetpack, WP Rocket, AAM (access manager), custom `teach/v1`.
- Content: 69 LearnPress courses (course_category taxonomy: Certificate, Diploma, High Diploma, Master, PhD...),
  141 published `lp_quiz` posts, 2,560 Coptic Library resources (`teach_resource`, taxonomies shelf / language /
  type / author / subject), 7 events (tribe_events), 36 pages. Lessons are not exposed in REST.
- Courses are bought through WooCommerce / PayPal (add-to-cart on the course page), tabs on a course: Overview,
  Curriculum, Instructor. Curriculum has "Preview" lessons. Course meta shown: duration (e.g. 52 weeks), level
  (Intermediate), lessons / quizzes / students counts.

## Registration is an admissions form (not name + email + password)
Fields (all required): username, email, password x2, gender, first name, last name, date of birth, postal address,
city, country, phone, employee status, **ID document (file upload, 1 file)**, **last degree obtained (file
upload)**, acceptance of terms. The user list in wp-admin shows an "approved" state: accounts are very likely
validated by an administrator before access. => The app's current 3-field sign-up does not match.

## Leaks found on the public site (not touched by the app)
- `/wp-json/wp/v2/users` lists 34 accounts (id, slug, name) to anyone: user enumeration. Restrict it.
- `/wp-json/learnpress/v1/courses` is public (acceptable: catalog) but exposes instructor ids.

## Gaps between the app and the site
| Area | Site | App today | Action |
|---|---|---|---|
| Sign-up | admissions form + 2 file uploads + approval | 3 fields | rebuild form; upload ID/degree; "pending approval" state; no access until approved |
| Purchase | WooCommerce / PayPal | none (neutral text, by decision) | keep; confirm wording with store rules |
| Exams | LearnPress quizzes (141 published) and/or QSM | LearnPress quizzes only | confirm which one real exams use (QSM needs its own module) |
| Restrictions | content drip, prerequisites, AAM rules | opening/closing window + LP decision, fail-open | read real rules from Diagnostics, mirror them |
| Profile | LearnPress profile tabs (courses, quizzes, orders, settings, certificates, gradebook) | edit, grades, certificates (link only if provided), my courses | add orders / wishlist? confirm tabs enabled |
| Roles | Administrator, Subscriber, instructor, moderator, "Webmaster", ... | admin / moderator / instructor / student | map every real role + AAM rules |
| Messaging | Better Messages (BuddyPress) | own chat tables | decided: own system; a web plugin can read the same tables later |
| Pages | About, Objectives, Structure, Rules, Instructors, Contact, Privacy | not in the app | add an "Academy" section rendering these pages |

## What is needed to finish the mirror
1. Install plugin 0.5.0, open **TEACH app > Diagnostics**, download the JSON, send it (no secrets inside).
2. Tell me which tool delivers real exams (LearnPress quiz or QSM) and a sample exam title.
3. Confirm the approval flow: who approves, which plugin, what a pending user sees.
4. Screen recording of the logged-in student profile and of a lesson / exam / certificate page.
