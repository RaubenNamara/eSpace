# Promotion, grayed learners and the SMIS sync

How learners move on at the end of the year, and what they keep. Written for the Tusome team.
Built 28 Dec 2026 (migration `189_student_standing.sql`). Admin steps are in the manual
(`backend/resources/manual/admin.md`). Learner steps are in `student.md`.

## The rules (agreed with the school)

| Class | At the end of the year | Can sign in? | Can hand in? |
|---|---|---|---|
| S.1, S.2, S.3, S.5 | move up to the next class, same stream | yes | yes |
| S.4 | finish O Level: **grayed** until bulk-assigned to S.5 | yes | no, until assigned |
| S.6 | finish A Level: **grayed** | yes | no |
| changed school | **grayed** (left) | yes | no |

Everyone keeps their past work: eNotes, books, videos, item bank papers, assessments and marks from
every class they were in.

## How it is stored

**`students.standing`**
- One of: `active`, `completed_o` (finished S.4), `completed_a` (finished S.6) or `left`.
- `standing_changed_at` records when it changed.
- This is separate from `is_active`. `is_active = 0` still means the account cannot sign in at all.

**Enrolments are never deleted.** When a learner moves on, their active rows in
`student_department_enrollments` are closed with an `end_date`. The status they get depends on why:

| Why | Status |
|---|---|
| moved up a class | `promoted` (the new row links back with `promoted_from_enrollment_id`) |
| finished S.4 or S.6 | `completed` |
| left the school | `transferred` |
| taken off a subject, or suspended | `withdrawn` (not kept: they lose that subject's content) |

**What a learner still sees.** Learner content queries use `StudentAccess::keptEnrollmentSql()`,
meaning status `active`, `promoted`, `completed` or `transferred`. They also keep their existing rule:

```sql
published_at <= COALESCE(sde.end_date, NOW())
```

So a learner keeps everything given to an old class while they were in it, and nothing the class
gets after they leave. A learner who joins a class also gets the work the class already has.

This applies to the learner's eNotes, eLibrary, videos, item bank, page notes and highlights,
assessments, dashboard library and search. Chat, study groups, live classes, mastery and growth
still use only the current class (`status = 'active'`).

**Read-only.**
- `Middleware\StandingGuard` runs before routing (`public/index.php`).
- A grayed learner's POST/PUT/PATCH/DELETE gets 403 with a plain reason. Only `/api/auth/*` (sign in and out, own password) is let through.
- Standing is read fresh on every write, so putting a learner back in a class takes effect at once.
- `/auth/me` and sign-in return `standing` and `read_only_reason`. The app shows a "Read-only account" note on every page.

## The pieces

**`Services\PromotionService`** holds all the rules:
- `moveTo()` closes the active rows as `promoted` and opens new ones, carrying the same departments or using the ones given. It also makes the learner active again and writes a `student_promotions` row.
- `gray()` closes the rows as `completed` or `transferred` and sets the standing.
- `previewSchool()` and `promoteSchool()` drive the year-end button. A missing destination class (same stream, next number) is created. Learners already moved are no longer in the old year's classes, so running it twice changes nothing.
- `assignToClass()` handles finished S.4s going to S.5 with the chosen departments. It only takes `completed_o` learners.

**`Admin\PromotionController`** (People, then Promotion):

| Endpoint | What it does |
|---|---|
| `GET /admin/promotion/school` | preview |
| `POST /admin/promotion/school` | the button: one transaction under a lock, logged in `promotion_runs` |
| `GET /admin/promotion/grayed?standing=` | grayed learners with their last class |
| `POST /admin/promotion/assign` | S.4 to S.5 with subjects |
| `POST /admin/promotion/left` | mark learners as left |
| `/admin/promotion/students`, `/preview`, `/promote` | the older one-class tool (still there, for repeaters and stream changes) |

**Frontend:**
- `components/admin/YearEndPromotion.vue` (the button and the S.4 to S.5 assign), on `pages/admin/Promotion.vue`.
- On `pages/admin/Students.vue`: "Finished S.4", "Finished S.6" and "Left school" badges, plus a "Finished or left" box.

## SMIS sync: "if SMIS promotes, we just sync"

`Services\SmisStudentSync`, run from Admin, Students (St Mark's only):

| SMIS shows | Tusome does |
|---|---|
| a higher class, or the same class in a new year | follows it with `moveTo()`, keeping old work. Going from O to A Level gives the A Level compulsory departments (GP) only. The other subjects come by the S.5 assign or bulk enrolment. |
| another stream of the same class, same year | moves the class and this year's enrolments in place (as before) |
| a **lower** class than Tusome | nothing: SMIS has not promoted yet. The run lists them. **The sync never moves a learner down.** |
| a finished S.4 (grayed) now in S.5 or S.6 | puts them in that class with GP |
| a grayed learner still in their old class | nothing (SMIS is behind) |
| no longer on the roster | **grays** them, by their last class: S.6 becomes `completed_a`, S.4 becomes `completed_o`, anything else becomes `left`. Before 28 Dec 2026 they were deactivated. |
| a learner the sync grayed, back on the roster | restores exactly the enrolments it closed (`student_sync_suspensions`) |

The sync still refuses a roster under 60% of the school's active learners, so an SMIS outage
cannot gray the whole school.

## Checked

- On a copy of the local database:
  - the button moved 2,293 learners and grayed 620 S.4 and 436 S.6;
  - an S.1 learner kept their S.1 eNotes in S.2;
  - the S.4 to S.5 assign used exactly the chosen subjects;
  - a second run changed nothing.
- The SMIS flow on the same copy:
  - promotions were followed;
  - a kept-back learner was carried into the new year;
  - leavers were grayed and could still sign in;
  - a lower SMIS class was left alone;
  - a returning learner was restored.
- Over HTTP: a grayed learner's write got 403 with the reason, and the same write went through once they were active again.
- Unit tests: `backend/tests/PromotionRulesTest.php`.

## End-of-year steps for a school

1. Add next year under School setup, Academic Years.
2. At St Mark's: run the SMIS sync first if SMIS has already promoted.
3. Promotion, then **Check what will happen**, then **Promote the whole school**.
4. Put finished S.4s staying on into S.5 with their subjects.
5. Make next year current and add its terms.
6. Reports, then Data checks: look for learners with no class or no subjects.
