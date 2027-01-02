# Voice calls in Chats

People can talk in Tusome from the phone button at the top of a one-to-one chat. Added 30 Dec 2026.

## The rules

- **Voice only.** The server refuses anything that is not audio.
- **Off until the school turns it on:** Admin → Settings → **Voice calls in Chats**, with the hours calls may start (Uganda time).
- **Staff** (teachers, HODs, the super admin) can then call each other.
- **The super admin** can call any student. A student can't call the super admin, but can send a call request, once an hour.
- **Teachers and their own students** can call each other: learners now enrolled in one of the teacher's departments. A teacher can turn off **Students can call me** in the Chats menu. The student can then send a call request, once an hour.
- **Student to student** only if the school ticks **Students can call each other**, and only between students in the same class. Off by default.
- Blocking someone in a chat blocks calls too.
- **Every call is listed** under Admin → Voice calls: who, when and how long.
- **Recording** only if the school ticks **Record calls**. Off by default. See below.
- The hours apply to everyone, the super admin too. Plain admins have no messages of their own, so they don't call.
- No calls while an administrator is logged in as someone else, in the demo school, or from a grayed (read-only) account.
- Someone calling a learner who has an assessment open does not interrupt them. It becomes a missed call.

## How it works

1. The caller's browser asks `POST /api/chat/calls`. `Services\CallService` checks the rules, then raises a small flag file (`Support\RingFlag`, in `backend/storage/rings`) and sends a web push.
2. An open Tusome looks at that flag every 5 seconds (`GET /api/ring`, answered at the top of `public/index.php` without a session or the database). If it is up, the ringing screen shows. A closed Tusome gets the notification, if the person allowed notifications.
3. The two browsers exchange connection details through `chat_call_signals`. The rows are deleted when the call ends.
4. The sound then goes straight from browser to browser, encrypted (WebRTC). If the networks don't allow that, it goes through the relay below, still encrypted.

A call rings for 45 seconds. If one side goes silent for 60 seconds (flat battery, no network), the call ends by itself.

| Part | Where |
| --- | --- |
| Rules and hours | `backend/app/Support/CallRules.php`, tests in `backend/tests/CallRulesTest.php` |
| Calls | `backend/app/Services/CallService.php`, `Controllers/CallController.php` |
| Tables | `database/migrations/193_chat_voice_calls.sql`, `194_chat_deletions.sql` |
| The call in the browser | `frontend/src/composables/useCalls.ts` |
| Call screen and button | `frontend/src/components/chat/CallOverlay.vue`, `CallButton.vue` |
| Recordings | `backend/app/Support/CallRecording.php`, `frontend/src/utils/callRecorder.ts` |
| The list for administrators | `frontend/src/pages/admin/VoiceCalls.vue` |

## Recordings

- Both people see a lock and "Protected call · recorded for safety" while it rings and all through the call; the full explanation is open on a person's first recorded call, and a tap opens it again. Whether a call is recorded is fixed when it starts, so nobody is recorded without having been told.
- One of the two browsers mixes both voices and sends them every 5 seconds: the staff member's in a call with a student, otherwise the caller's. If that browser closes suddenly, the last few seconds are lost. A muted microphone is recorded as silence.
- Files are in `backend/storage/call-recordings/<school database>/<call id>.rec`, outside the public folder. Every part is encrypted (AES-256-GCM) with a key made from `APP_KEY`. **If `APP_KEY` changes, older recordings can't be played.**
- Only administrators can listen (Admin → Voice calls → **Listen**). Each time is kept in `chat_call_listens`.
- **Deleted 30 days after the call,** by `CallRecording::purge()`. It runs at most once an hour, whenever a teacher or student opens Tusome, and from the watchdog. A recording past 30 days can't be played even if its file is still there.
- **The super admin can delete one earlier** (Admin → Voice calls → **Delete**). The file goes at once, for good. The call stays in the list, and `chat_calls.recording_deleted_at` / `recording_deleted_by` keep when and who.
- Size: about 11 MB for each hour of talking.
- The nightly database backups don't contain recordings. A full cPanel account backup does, so delete old full backups, or a recording outlives its 30 days there.
- The recording depends on the caller's or teacher's own browser. Someone who tampers with theirs could stop it from being sent. The list then shows **None** beside an answered call.
- Recordings of children's voices are personal data under Uganda's Data Protection and Privacy Act, 2019. Each school should tell parents and staff before turning recording on. The public Privacy page mentions it.

## The relay (needed before schools use calls)

**Without a relay, most calls between a home and a school, or on mobile data, will not connect.** Two devices on the same Wi-Fi usually work without one. Settings shows a warning until the relay is set.

The relay is **coturn**, a free program. It runs on the main server (209.74.93.132, AlmaLinux 9, root through WHM → Terminal), installed 30 Dec 2026. One relayed call uses about 0.1 Mbit/s in and the same out, so 20 calls at once need about 2 Mbit/s each way and very little processor.

- **Settings:** `/etc/coturn/turnserver.conf`, readable only by root and coturn. The original is beside it as `turnserver.conf.original`. Service: `systemctl status coturn`.
- **Ports:** 3478 (UDP and TCP), and 49160-49360 (UDP) for the sound. The server's firewall allows these now. If it is ever tightened, keep them open.
- **Sign-in:** `use-auth-secret`. The secret is in that file and in the live `backend/.env` only. Tusome makes a separate sign-in for each call that stops working after 4 hours. The secret itself never reaches a browser.
- **Limits:** no TCP relaying, and private addresses are refused (`denied-peer-ip`), so nobody can use it to reach machines inside our network.
- **Name:** an A record `turn.tusome.ug` in Cloudflare with the proxy **off** (grey cloud), because Cloudflare's proxy does not carry calls. This makes the server's address public.
- **No certificate yet.** Calls are encrypted without one. Adding one (port 5349, `turns:`) helps only on networks that block port 3478.

The live `backend/.env` needs:
```
STUN_URLS=stun:turn.tusome.ug:3478
TURN_URLS=turn:turn.tusome.ug:3478?transport=udp,turn:turn.tusome.ug:3478?transport=tcp
TURN_SECRET=the static-auth-secret
```

**Check:** call from a phone on mobile data to a computer on the school's Wi-Fi. The warning in Settings should be gone, and both people should hear each other.

## What to tell people

- Tusome does not ring like WhatsApp when it is closed. The person gets a notification, if they allowed notifications.
- On an iPhone, notifications work only when Tusome was added to the Home Screen.
- On a phone, a call can stop when the screen is locked or another app is opened. Tusome keeps the screen on during a call where the browser allows it.
- Phone browsers choose between earpiece and loudspeaker themselves. A computer with more than one output gets a **Speaker** choice.
