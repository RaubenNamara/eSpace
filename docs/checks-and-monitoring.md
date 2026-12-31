# Checks and monitoring

How Tusome notices problems: with the server, with a school's data, and with exams. Written for the
Tusome team, who run the live server.

## Live status (28 Dec 2026)

| | State |
|---|---|
| Deployed | `d22578691`: health, deploy checks, data checks, exam fairness, promotion. Database updates 189 and 190 applied to St Mark's. |
| Health | **OK** on every check (`/api/health` says `ok`) |
| Deploy smoke check | passed: home page 200, health 200, wrong password 401 |
| Files left behind | 21 removed-from-git PHP files moved out of the site to `~/stray-files-2026-12-28/`, with their folders and a `LIST.txt`. Delete that folder after a quiet month. |
| Backups | one nightly file, `smacon_espace.sql.gz`, is complete: on live the platform tables are inside the home database (`PLATFORM_DB_NAME` = `DB_NAME`) |
| **To do** | add `ALERT_EMAIL` and `HEALTH_TOKEN` to the live `.env`; add the watchdog and backup-check cron jobs; set up UptimeRobot with an SSL alert. Steps are below. |

The 21 files moved out were:
- old controllers and services removed from git between August and November: Evidence, Category report, School-based assessment, Exam plan, School identity, Stream, Content approval, and the Admin and HOD Library, Video and Item Bank controllers;
- `Support/Totp.php` and `scripts/reset_dev_two_step.php`, from the removed two-step sign-in;
- the lowercase `config/config.php` from the December sign-in outage.

No route pointed at any of them. The error log stayed clean after the move.

## 1. Server checks (operational)

### Health: `GET /api/health`
`Support\Health` checks six things and gives an overall status:

| Check | Fails or warns when |
|---|---|
| database | the home school's database does not answer (the status is then **down**, HTTP 503) |
| platform | the platform database does not answer |
| disk | under 2 GB free (warn), under 300 MB (fail) |
| updates | a school has database updates waiting, or one stopped with an error |
| files | a PHP file on the server is not in git, or two names differ only in capitals |
| jobs | a scheduled job is late or its last run failed |

- With no token, the answer is only `{"status":"ok"|"degraded"|"down"}`.
- Send the header `X-Health-Token: <HEALTH_TOKEN from .env>` to see every check.
- On the server, `php ~/public_html/eSpace/backend/scripts/health.php` prints every check. It exits 0 (ok), 1 (degraded) or 2 (down).
- Health answers even while the developer portal has Tusome suspended.

**Why the files check matters.** A deploy copies files with `cp`, which never deletes anything. A file
renamed or removed in git stays on the server. That is how the old lowercase `config.php` broke
sign-in in December 2026. Each deploy, from cPanel or `deploy-live.ps1`, writes `backend/storage/deploy-manifest.txt` (what git has).
The check names any PHP file on the server that is not in it. Delete such files by hand, after
checking nothing uses them.

### After every deploy
`deploy-live.ps1` now ends with two checks:
1. On the server: the health report (above).
2. From your computer, as a visitor: the home page loads, `/api/health` answers, and a wrong password gets 401 (not a 500).

If a step fails, the script says so in red and exits with an error.

### Cron jobs to add in cPanel (Cron Jobs)

```
# every 15 minutes: error spikes and health changes, emailed to ALERT_EMAIL
0,15,30,45 * * * *  /usr/local/bin/php $HOME/public_html/eSpace/backend/scripts/watchdog.php $HOME/logs/tusome_ug.php.error.log >> $HOME/logs/watchdog.log 2>&1

# every night after the 01:30 backup: are the backups whole?
15 2 * * *  /usr/local/bin/php $HOME/public_html/eSpace/backend/scripts/verify_backups.php >> $HOME/logs/backup-check.log 2>&1
```

Add to `backend/.env` on the server:

```
ALERT_EMAIL=<the team's address>
ALERT_ERROR_SPIKE=10
HEALTH_TOKEN=<a long random string, e.g. from: openssl rand -hex 24>
```

- **Watchdog.** It counts serious lines (fatal errors, uncaught exceptions, parse errors, out of memory, timeouts) added to the PHP error log since its last run. At `ALERT_ERROR_SPIKE` or more, it emails the commonest messages. It also emails when the health status changes, once per change.
- **Backup check.** It checks that the newest folder in `~/db_backups/nightly` is under 30 hours old, that every database has a file, and that each file reads to the end as gzip and ends with `-- Dump completed`.
- **Restore test** (recommended monthly). Make an empty scratch database in cPanel, for example `smacon_restoretest`, with the same user. Then run `verify_backups.php --restore-into=smacon_restoretest`. It loads the home school's backup into the scratch database and counts the tables. It refuses a live database name.

### Heartbeats
Scheduled jobs record when they last ran (`Support\Heartbeat`, in `backend/storage/heartbeats/`):

| Job | Late after |
|---|---|
| watchdog | 1 hour |
| backup_check | 30 hours |
| parent_digests | 8 days |
| demo_reset | 8 days |

A job that has never run on a server is not counted, so a server without the demo school is not
reported late.

### Outside monitoring (set up by hand)
The server cannot watch itself when it is down. Use a free outside monitor:

1. **UptimeRobot** (uptimerobot.com, free plan). Add a *Keyword* monitor:
   - URL `https://tusome.ug/api/health`, keyword `"status":"ok"`, every 5 minutes.
   - Alert contacts: the team's email and phones.
   - Add a second, plain HTTP monitor for `https://tusome.ug/`.
2. **SSL certificate.** The live certificate ends on **21 Mar 2027** (checked 30 Dec 2026). UptimeRobot's SSL expiry alert (on the HTTP monitor) warns 30, 14 and 7 days before. Cloudflare also renews its edge certificate itself. The origin certificate is the one to watch.
3. Optional: a UptimeRobot status page, to share with schools.

## 2. School data checks (admin: Reports, Data checks)
`Services\DataChecks`, shown on `/admin/checks`. Every check only reads data.

- **Before releasing reports:**
  - marks above the most possible (script or question);
  - this term's report-card assessments (LOA/AOI) with learners who have no mark;
  - learners with no class or no subjects;
  - report-card subjects with no marks.
- **Term setup:**
  - classes with no class teacher;
  - subjects (departments) with learners but no active teacher;
  - assessments a week past the deadline and not marked.
- **Accounts:**
  - possible duplicate learners (same name in a class, or the same LIN);
  - learners who left over a year ago and can still sign in;
  - teachers still on their first password.
- **Exam fairness:** marks changed after release, over the last 60 days.

## 3. Exam fairness (teacher: an assessment's submissions)
These signs sit with the own-work checks (pasting, similar answers, the same wrong options). They
are for the teacher who set the assessment (`Utils\ExamFairness`). Each is a sign, not proof:

- **Very quick.** Handed in in under 30% of the class's usual time (at least 2 minutes), with 70% or more. Needs at least 5 timed scripts and a usual time of 5 minutes or more.
- **Same device.** One browser handed in scripts for different learners. `Support\DeviceId` is a random cookie set at sign-in and at hand-in. A whole school often shares one address, so addresses cannot tell devices apart. A shared lab computer is the usual innocent reason.
- **Signed in elsewhere.** The learner's account signed in on another device during their attempt. For older sign-ins with no device id, a different address counts instead.
- **Mark changed after release.** `Support\MarkChangeLog` records each change made after the learner had the script back: who changed it, when, and from what to what.
