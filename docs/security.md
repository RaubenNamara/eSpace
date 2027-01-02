# Tusome security

What protects Tusome today, what changed on 28 Dec 2026, and what is still to do. Each area says how it was checked. Re-run those checks after big changes.

Key: **✓** in place · **New** changed on 28 Dec 2026 · **To do** needs someone to act (steps given)

---

## 1. Encryption

### In transit
- ✓ **HTTPS only.** `http://` and the old `espace.stmark.sc.ug` address redirect to `https://tusome.ug` (frontend/public/.htaccess).
- ✓ **HSTS** for one year, so browsers never try plain http again.
- ✓ **Cloudflare** serves both `tusome.ug` and `ai.tusome.ug`. The origin server also has a valid certificate (checked: verify result 0).
- ✓ The AI work (marking, drafting, simple English, explanations) is done by our own Tusome AI, over https, signed with `TUSOME_AI_SSO_SECRET`. Learners' photos are only ever read there, never by another company.
- ✓ ElevenLabs, Tusome AI and BigBlueButton are all called over https. Mail uses TLS (`MAIL_ENCRYPTION=tls`). The database is on the same machine (`localhost`), so its traffic never crosses a network.
- **To do:** in Cloudflare → SSL/TLS, check the mode is **Full (strict)**, not "Flexible". Flexible would send traffic between Cloudflare and the server unencrypted.
- **Later:** HSTS `includeSubDomains; preload`. Only once every `*.tusome.ug` name (mail, cPanel, ai, …) works on https, because preload is hard to undo.

### At rest
- ✓ Passwords are hashed, never stored (see below).
- ✓ The live `backend/.env` is readable only by its owner (permissions `600`, checked).
- ✓ Uploaded files are outside the public folder. They are served by `file.php` only to signed-in users or through a signed link.
- Shared cPanel hosting offers no database or disk encryption we can switch on. That is the host's side.
- **To do: backups.** The nightly dumps (`~/db_backups/nightly`) are copied to a laptop by `ops/pull-backups.ps1`. Those dumps hold every learner's data, so that laptop must have its disk encrypted. On Windows 11: Settings → Privacy & security → **Device encryption** → On (Pro editions: BitLocker). Keep the recovery key somewhere other than the laptop.
- **Later:** if we ever store national ID numbers or medical notes, encrypt those columns in the app (libsodium, key in `.env`) rather than relying on the disk.

### Password hashing
- ✓ New and changed passwords use **Argon2id** (64 MB memory, 4 passes): `Service::hashPassword`.
- **New:** older accounts still hashed with **bcrypt** (some at cost 8 from bulk imports) are re-hashed as Argon2id the next time the person signs in. That's the only moment we have the password: `AuthService::upgradeHash`.
- ✓ Sign-in takes the same time whether or not an account exists (a dummy Argon2id check runs), so attackers can't fish for usernames.
- **To do (decision): student first passwords.** A new learner's password is their **admission number**, and classmates know each other's numbers. Teachers are forced to change a temporary password; learners are not. Options:
  1. force learners to choose a password at first sign-in (as teachers do), or
  2. print a random first password on the login slip.

  Option 1 is the smaller change.

---

## 2. Authentication

### Sessions and cookies
- ✓ PHP sessions. The cookie is `HttpOnly` (scripts can't read it), `Secure` (https only) and `SameSite=Strict` on live (checked on the live response). Strict mode refuses made-up session ids.
- ✓ A new session id is issued at sign-in, devportal sign-in and impersonation, so a planted id is worthless. Sign-out destroys the session.
- ✓ A session whose school is paused is signed out (`Tenant::guardSession`). Demo visits end with their link.
- Note: `SESSION_LIFETIME` in `.env` is not used. How long an idle session lasts is PHP's `session.gc_maxlifetime` on the server (cPanel → MultiPHP INI Editor). Leave it unless schools ask for shorter.

### OAuth 2.0
- Tusome does not use OAuth. People sign in with a school username and password.
- Tusome → Tusome AI uses a **signed one-time pass**: HMAC-SHA256, valid 2 minutes, usable once, checked in constant time on the AI side. That's the same idea as OAuth's authorization code, without needing an identity provider.
- "Sign in with Google/Microsoft" would be OAuth 2.0 / OpenID Connect. Only worth it if schools give staff Google or Microsoft accounts. It would be for staff only, not learners.

### Roles and permissions
- ✓ Every module's routes require a signed-in user with the right role: `role:student`, `role:teacher` (plus `must_change_password`), `role:hod`, `role:admin,super_admin` (routes/api.php). The developer portal checks its own separate sign-in on every action.
- ✓ **Checked 28 Dec:** all 222 data pages refuse signed-out visitors (401). All 362 tries with the wrong role are refused (403), e.g. a learner opening teacher or admin pages.
- Finer permissions are checked inside each feature: a teacher's own classes, an HOD's department, a learner's own work. Those can't be tested by a sweep. See "Full pass of 30-31 Dec 2026" below for what was tried. **When adding a feature that takes an id**, check the record belongs to the person asking, and add a test for "someone else's id → 403/404".

### Password reset
- ✓ No emailed reset links. A school admin (or the HOD for their department's learners) resets a password: `/admin/teachers/{id}/reset-password`, `/students/{id}/reset-password`. Teachers must then choose a new password.
- **New:** the old, unreachable email-reset and self-register code was deleted from `AuthController` and `AuthService`. It kept tokens in the session and compared them unsafely. Nothing routed to it, but dead code like that tends to get switched back on by accident.

### Login limits
- ✓ Failed sign-ins are counted in the database, so clearing cookies doesn't reset them:
  - 5 per account from one address;
  - 20 per account from anywhere;
  - 500 per address (high, because a whole school shares one address).

  The lockout is 15 minutes. A password reset by an admin lifts it at once. The devportal has its own limits (`LoginThrottle`).
- "Can't sign in?" messages: 3 an hour per person (same contact or username) and 60 an hour per address.
- **New:** the visitor's address is now only `REMOTE_ADDR` (`Support\ClientIp`). Before, the `X-Forwarded-For` header was believed, and any caller can write that, so they could dodge the per-address limit or put a stranger's address in the logs. Live's access logs show real visitor addresses, so the server already takes them from Cloudflare correctly.
- **To do (optional):** a free Cloudflare rate-limiting rule on `/api/auth/login` (e.g. 30 requests a minute per IP) stops floods before they reach the server.

---

## 3. Secrets

### Environment variables
Every secret lives in `backend/.env` on the server (`~/public_html/eSpace/backend/.env`, permissions 600), never in the code. `backend/.env.example` lists them with empty values:

| Key | What it is |
|---|---|
| `DB_USER`, `DB_PASS` | MySQL login |
| `APP_KEY` | app secret |
| `TUSOME_AI_SSO_SECRET` | signs the pass to Tusome AI (same value on the AI server) |
| `STUDENT_VOICE_API_KEY` | lets Student Voice read who teaches whom (same value in Student Voice) |
| `ELEVENLABS_API_KEY` | narration |
| `BBB_SECRET` | BigBlueButton live classes |
| `MAIL_PASSWORD` | outgoing mail |
| `BIODIGITAL_DEVELOPER_KEY` | anatomy viewer |

### Never commit `.env`
- ✓ `.gitignore` ignores every `.env*` except `.env.example`.
- ✓ **Checked:** no `.env` file was ever committed, in any branch or any past commit. The whole history was also searched for API keys, private keys and passwords: nothing found.
- ✓ The web server refuses dot-files: `https://tusome.ug/.git/config` and `/backend/.env` both return 403 (checked live).

### Call APIs from the server, not the browser
- ✓ **Checked:** the browser bundle holds no keys. Its only build settings are `VITE_TUSOME_AI_ENABLED` and `VITE_TUSOME_AI_ORIGIN`, which are not secrets. ElevenLabs, BigBlueButton and Tusome AI passes are all made in PHP. Keep it that way: **anything starting `VITE_` is published to every visitor.**

### Changing a key (rotation)
Change a key when someone who knew it leaves, when it may have leaked, or once a year.

- **ElevenLabs / BioDigital:** make a new key in the provider's console → put it in the live `.env` → check the feature → delete the old key in the console.
- **`TUSOME_AI_SSO_SECRET`** (the pass for people and the signature on AI work):
  1. On the AI server, set `TUSOME_SSO_SECRET_PREVIOUS` to the old value and `TUSOME_SSO_SECRET` to the new one, then restart.
  2. Put the new value in Tusome's `.env`.
  3. Once both sides have the new value, empty `TUSOME_SSO_SECRET_PREVIOUS`.

  Nobody is signed out at any point. **New**: the AI side accepts both keys while you switch.
- **`STUDENT_VOICE_API_KEY`:**
  1. In Tusome's `.env`, set `STUDENT_VOICE_API_KEY_PREVIOUS` to the old value and `STUDENT_VOICE_API_KEY` to the new one.
  2. Update Student Voice's `TUSOME_API_KEY`.
  3. Empty the `_PREVIOUS` key.

  **New**: Tusome accepts both keys while you switch.
- **`DB_PASS`:** cPanel → MySQL Databases → change the user's password → put it in `.env` straight away. The site is down for the seconds in between, so do it out of school hours.
- **`BBB_SECRET`:** run `bbb-conf --setsecret` on the BBB server, then update `.env`.
- **The deploy SSH key** (`espace_deploy`): generate a new key, add it in cPanel → SSH Access, test `deploy-live.ps1`, then remove the old one.

Make a new key with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.

### Least privilege
- ✓ The Student Voice feed sends only names, employee numbers, subjects and admission numbers: no marks, contacts or logins.
- ✓ The read-replica connection (docs/database-scaling.md) is meant for a **read-only** MySQL user.
- **To do:**
  - check cPanel → **Remote MySQL** has no hosts listed, unless one is really needed;
  - keep the devportal team list to the four of us and remove anyone who leaves;
  - give GitHub access to the two repos only to the people who need it;
  - the AI server's SSH should only accept keys, not passwords.

### Leaks in git history
If a secret is ever committed:
1. **Change the key first.** Once pushed, assume it is copied: the backup repos have it too.
2. Then remove it from the code.
3. Rewriting history (`git filter-repo --replace-text`) and force-pushing `origin` and `backup` cleans the repo, but does not make the key safe again. Only step 1 does.

### Secret scanning
- **New:** CI runs **gitleaks** over the full history on every push (`.github/workflows/ci.yml`, job `secrets`). Settings are in `.gitleaks.toml`. A red "secrets" check means a key was found: follow "Leaks in git history" above.

### Webhook signatures
- Tusome receives no webhooks today. BigBlueButton sends people back through a normal page that checks their session (`/live-class/return`). Student Voice and Tusome AI calls are checked with a key or a signature, in constant time.
- The calls Tusome makes to BigBlueButton are signed with SHA-1 checksums, the BBB default. Newer BBB accepts SHA-256; switch when the BBB server is next updated.
- **Rule for any future webhook** (payments, SMS, …):
  - check an HMAC-SHA256 of the **raw body** with `hash_equals`;
  - refuse anything older than 5 minutes (use a signed timestamp);
  - store each event id, so a replayed event is ignored.

---

## 4. Application security

### SQL injection and parameterized queries
- ✓ All database access is PDO with `?` / `:name` placeholders for values.
- ✓ **Checked:** a search of the whole backend for request values placed into SQL found none:
  - every `LIMIT`/`OFFSET` and interpolated id is a PHP `int`;
  - sort columns are fixed in the code;
  - the few interpolated dates come from `date()`.
- **Rule:** a value from a request goes in a placeholder. A table or column name chosen by the request must be checked against a fixed list first. Never build SQL from `$this->input(...)` text.

### Input validation
- ✓ `Controller::validate*` helpers check required fields, formats and lengths. Route ids are cast to `int`.
- ✓ **Uploads:** files are checked by their content, not just their name. They are saved under random names and never run (`uploads/.htaccess` blocks php/cgi/sh).

### Dependency audits
- **New:** CI runs `composer audit` (PHP) and `npm audit --omit=dev` (the site's packages) on every push. It fails on critical issues and prints the rest.
- **New:** `frontend/package-lock.json` is now committed. It was ignored before, so installs weren't pinned to exact, checksummed versions.
- **New (28 Dec):** updated DOMPurify 3.5.2 (it had a sanitizer bypass, and it's our XSS defence), CKEditor 48.5.3, and es-toolkit 1.54 inside CKEditor (an `overrides` entry in package.json; it had a code-injection bug). Also axios 1.23.0, ws, follow-redirects, markdown-it and others. Known problems in the packages the site ships went from **81 to 14**.
- **New (30 Dec):** `xlsx` (SheetJS) moved from the abandoned npm copy, 0.18.5, to the fixed 0.20.3 from SheetJS's own site (prototype pollution and ReDoS). `unzipper`, `uuid` and `image-size` were raised with `overrides`, and the offline-page builder (workbox) was updated. Known problems in the packages the site ships went from **15 to 9**.
- The 9 left, and why they can wait:
  - `jsdom`/`parse5` (inside fabric) only run under Node.js on a server; in the browser those parts never run.
  - `htmlparser2`/`domutils`/`css-select`/`html-minifier-terser` (inside the Word export) can be slowed down by a crafted document, but they only ever read the teacher's own page. The export pins these versions, so the fix has to come from its makers.
- The build tools (`vite`, `vitest`) also have warnings. They never reach the live site, and the development server only listens on the developer's own computer. **Never run it with `--host`** until Vite is updated to 6.4.6 or later.
- Tusome AI's frontend: 0 known problems (checked 28 Dec).

### XSS
- ✓ Every piece of teacher-written or AI HTML goes through **DOMPurify** (`utils/safeHtml.ts`) before `v-html`. Only YouTube, Vimeo and Dailymotion players may be embedded. Chat and the assistants escape text before formatting it. **Checked:** all 38 `v-html` uses.
- ✓ Opened directly, an uploaded HTML or SVG file is sandboxed (`Content-Security-Policy: sandbox`) and can't run as the site.
- **Next step:** a Content-Security-Policy that limits **scripts** (`script-src 'self'` plus the few outside hosts we use: YouTube, BioDigital). Try it first as `Content-Security-Policy-Report-Only` in `frontend/public/.htaccess`, then open every module with the browser console open and add what's missing. Only switch it to enforcing once the console is clean.

### CSRF
- ✓ `SameSite=Strict` cookie on live.
- **New:** **Origin check** (`Support\RequestOrigin`, run in `public/index.php`). A POST/PUT/PATCH/DELETE from a page on another website is refused with 403. SameSite alone counts every `*.tusome.ug` address as "the same site", including `ai.tusome.ug` on a separate server, so this closes that gap. Requests with no Origin (curl, Student Voice's server) go on to the normal checks. Tests: `tests/RequestOriginTest.php`.

### CORS
- ✓ The API allows exactly one origin, `FRONTEND_URL` (`https://tusome.ug` on live), with credentials. No wildcard. Tusome AI's API allows only its configured origins and uses bearer tokens, not cookies.

### Security headers (live, checked)
| Header | Value |
|---|---|
| Strict-Transport-Security | `max-age=31536000` |
| Content-Security-Policy | `frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'; upgrade-insecure-requests` (**New**: last two) |
| X-Frame-Options | `SAMEORIGIN` |
| X-Content-Type-Options | `nosniff` |
| Referrer-Policy | `strict-origin-when-cross-origin` |
| Permissions-Policy | camera, microphone, geolocation: Tusome only; payment, usb: off |
| X-XSS-Protection | **New**: `0`. The old browser filter it switched on was removed from browsers, and could be misused. |

### Files left behind by deploys
- **New.** A deploy copies with `cp` and never deletes, so a file removed from git stayed on the server and could still be loaded, like the stale `config.php` behind the December sign-in outage.
- Each deploy now writes the list of files git has. The health check (`/api/health`, `scripts/health.php`) names any PHP file on the server that is not in it.
- On 28 Dec 2026, 21 such files were moved to `~/stray-files-2026-12-28/`, and the check now passes. See `docs/checks-and-monitoring.md`.

### Penetration testing
Done on 28 Dec 2026, from outside and on a local copy:
- the role and sign-in sweep above;
- headers and cookies on the live site;
- dot-files and `.env` refused;
- open ports (below);
- going round Cloudflare (below);
- the Origin guard (another site → 403);
- uploads;
- the code searches above.

**Full pass of 30-31 Dec 2026** (local copy, made-up school). Found and fixed:
- **Tusome AI, schools kept apart.** A school's administrator could list every school's AI accounts and reset their passwords, the Tusome team's included. Now each school sees only its own people, feedback, documents and taught answers, and only the Tusome team manages accounts (`tusome-ai/backend/app/security.py`, `tests/test_schools_apart.py`). This works whatever is in `.env`. `TUSOME_SCHOOL` (the home school's code) only decides who gets that school's own website and staff facts; until it is set, everyone does.
- **Virtual Lab marking** checks that the attempt belongs to the teacher marking it.
- **Suspended accounts** of every role are signed out on their next request.
- **CSV downloads** can't carry a spreadsheet formula (`Controller::csvCell`).
- **Error messages** never show table names, file paths or SQL (`Controller::namesInternals`).
- **Learner search** follows the same rules as the learner's own lists: nothing unopened, removed, from another class, or from a subject they were taken off.
- **Forgot password** used to say a reset link was sent when none ever was. It now writes to the super admin.
- The old, unused Notes module was removed.

Tried and refused: 113 teacher and HOD, and 22 learner, write addresses called by the wrong person.

**To do:**
- a report-only `Content-Security-Policy` for the pages (needs a week of reports before it can be switched on);
- run **OWASP ZAP**'s free "baseline scan" against the demo school once a term;
- before a large roll-out, pay for an outside test of one school's copy (not live data).

---

## 5. Networking

### DNS
- `tusome.ug` and `ai.tusome.ug` → Cloudflare (104.21.10.246, 172.67.164.213), proxied.
- The origin server is `server1.stmark.sc.ug` → 209.74.93.132. The SPF record names this address for mail, so the origin IP is public anyway.
- **To do (mail):** DMARC is `p=none`, which only watches and doesn't stop anyone sending mail as `@tusome.ug`. After a few weeks of clean reports, move to `p=quarantine`.
- **Later:** CAA records limiting which authorities may issue certificates for tusome.ug. Include Cloudflare's and cPanel AutoSSL's authorities, or renewals fail.

### IP addresses
- Visitors' real addresses reach PHP as `REMOTE_ADDR`. Login limits and sign-in logs use only that (**New**, see Login limits).

### Ports (origin 209.74.93.132, checked from outside)
| Port | What | Note |
|---|---|---|
| 22 | SSH | key sign-in (deploy key) |
| 80, 443 | web | |
| 2082/2083, 2086/2087, 2095/2096 | cPanel, WHM, webmail | use the https ones (2083, 2087, 2096) only |
| 3306 | MySQL | open, but **refuses unknown addresses** ("Host … is not allowed"). Keep Remote MySQL empty. |

The shared host runs the firewall; we can't close ports ourselves. The AI server's own ports (8090 API, 8091 model) must not be reachable from the internet. Bind them to `127.0.0.1`, behind the reverse proxy.

### Reverse proxy
- Cloudflare sits in front of both sites (caching, DDoS protection, TLS).
- **Gap:** the origin also answers `tusome.ug` directly (checked: 200 OK when asked at 209.74.93.132). Someone who knows the IP can go round Cloudflare's protection. Fixes, in order of effort:
  1. turn on Cloudflare's free WAF managed rules and Bot Fight Mode (helps only traffic that goes through Cloudflare);
  2. in `frontend/public/.htaccess`, refuse requests for `tusome.ug` that don't come from Cloudflare's published IP ranges (cloudflare.com/ips). Keep `/.well-known/` open for certificate renewals. Test on a quiet evening, because a mistake takes the site offline;
  3. move to a VPS and allow ports 80/443 only from Cloudflare, or use a Cloudflare Tunnel.

### WebSockets
- Tusome itself uses none. Chat and notifications check for news on a timer.
- Live classes use BigBlueButton's own secure WebSockets on its server.
- If we add WebSockets (live chat, live quizzes): use `wss://` only, check the `Origin` on the handshake, sign the user in from the session, and limit messages per connection. Cloudflare passes WebSockets through.

### Voice calls (30 Dec 2026)
- ✓ Sound goes from browser to browser, encrypted. The server passes on audio connection details only, between the two people of that call, and deletes them when it ends.
- ✓ Off until the school turns it on. Hours, blocking, "own students only" and the student-to-student switch are all checked on the server, and each was tested by calling the API directly.
- ✓ **What people use** (`module_use`, added 2 January 2027): one line a day per person and menu page, counts only, no addresses of records, no text. The server accepts only menu pages of the person's own role. The report shows totals, never names. "Log in as" and demo visits are not counted. Lines older than 400 days are deleted.
- ✓ Recordings, where a school turns them on: both people are told first, files are encrypted (AES-256-GCM, key from `APP_KEY`), only administrators can listen, every listen is logged, and files are deleted after 30 days.
- ✓ `GET /api/ring` needs no sign-in, but its key is a secret 40-character code per person, and it only answers yes or no.
- Note: two people in a direct call can see each other's internet address, as in any browser call.
- **To do:** set up the relay with the settings in `docs/voice-calls.md`. They stop it being used to reach machines inside our network.

### Firewalls
- Cloudflare (edge):
  - WAF managed rules;
  - one rate-limit rule on `/api/auth/login`;
  - optionally, challenge visitors from countries with no schools of ours on `/devportal`.
- Shared host (origin): run by the host. Our part is the `.htaccess` rules (dot-files, backend folder, uploads).
- Tusome AI server: allow 22 (keys only, ideally from known addresses) and 80/443 (only from Cloudflare). Deny everything else (`ufw default deny incoming`).
