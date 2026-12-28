# Database scaling

Tusome runs on cPanel shared hosting, so we have no root access, no ProxySQL and no replica we can set up ourselves. This page covers what the code does now, and how to turn on each extra once we have the server for it. Nothing here changes how the site behaves until you set the `.env` keys below.

## What happens on every request

| | Before | Now |
|---|---|---|
| Queries on the student dashboard | 31 | 27 (about 20 with APCu) |
| `SELECT 1` "is the connection alive" pings | 3 | 0 |
| `SHOW COLUMNS` / `SHOW TABLES` checks | 8 | 7, each asked once |

- **Pings.** `Database::getInstance()` used to send `SELECT 1` every time it was called. Now it only checks a connection that has been idle for 30 seconds or more (`CHECK_AFTER_SECONDS`). Long CLI scripts still recover from "MySQL server has gone away".
- **Schema checks.** Code that asks "does this column exist yet?" (so it works before and after a migration) now calls `Schema::hasColumn($db, 'table', 'column')` or `Schema::hasTable($db, 'table')`. Only **yes** answers are remembered: for the request, and for a day in APCu when the server has it. A **no** answer is asked again each time, so a migration that adds the column takes effect at once. `SchemaUpdater` and `Tenant::connect()` clear the cache for a database when it changes.
- **School lookup.** `Tenant::find()` keeps each school's row in APCu for 30 seconds. The devportal clears that copy whenever it adds or changes a school.

## Connection pooling (`DB_PERSISTENT`)

```
DB_PERSISTENT=true
```

PHP then keeps each MySQL login open between requests, so a request skips the login handshake. That's as close to a pool as cPanel allows.

Before you turn it on:
- Each PHP worker keeps one open connection **per school database it has used**. Open connections ≈ workers × school databases. Check the host's `max_connections` and per-user limit (often 15–30 on shared hosting). If you see "Too many connections", turn it off again.
- Every request still runs `SET NAMES` and `sql_mode`, so a reused connection never carries settings over from someone else's request.
- Turn it on first while traffic is low, and watch `backend/logs/error.log` for a day.

A real pool (ProxySQL, or a managed MySQL with a proxy) needs a VPS or a managed database. If we get one, point `DB_HOST` at the proxy and nothing else needs to change.

## Read replicas (`DB_READ_*`)

```
DB_READ_HOST=10.0.0.5
DB_READ_PORT=3306        # defaults to DB_PORT
DB_READ_USER=tusome_ro   # defaults to DB_USER
DB_READ_PASS=...         # defaults to DB_PASS
```

`Database::read()` returns a connection to the read copy. With no `DB_READ_HOST` set, it returns the normal connection, so code can use it now.

- **Only read-only report pages use it:** the admin impact report, the admin teacher-activity report and HOD analytics. A replica runs a few seconds behind, so a page that writes something and then reads it back must keep using `getInstance()`.
- **If the replica is down,** the error is logged and the page uses the main server. The replica is then skipped for 30 seconds (`REPLICA_REST`), so only the first request waits for the 2-second connect timeout.
- Replicas need MySQL replication, which cPanel shared hosting doesn't offer. It needs a VPS or a managed database with a read copy.

## Spreading schools across servers ("sharding")

Every school already has its own database (see the multi-school plan). Sharding here means putting some of those databases on a second MySQL server. Tables are never split.

1. Name the server in `.env` (use letters, numbers and `-`; `east-1` becomes `EAST_1`):
   ```
   DB_SERVER_EAST_1_HOST=db2.example.com
   DB_SERVER_EAST_1_PORT=3306
   DB_SERVER_EAST_1_USER=tusome
   DB_SERVER_EAST_1_PASS=...
   DB_SERVER_EAST_1_READ_HOST=      # optional: that server's own read copy
   ```
   Any key you leave out uses the default `DB_*` value.
2. Copy the school's database to that server (mysqldump, then import), with the same database name.
3. Point the school at that server:
   ```sql
   UPDATE tusome_platform.schools SET db_server = 'east-1' WHERE code = 'kings';
   ```
   Change it through the devportal (or clear APCu) so the 30-second copy of the school row is dropped.
4. Check the school logs in, then drop the old copy once you're sure.

A school with `db_server` NULL, or with a name that isn't in `.env`, uses the default server. The platform database (`tusome_platform`) and St Mark's (`espace`) stay on the default server.

### The `db_server` column on live

The column comes from `database/platform/006_school_db_server.sql`. Platform migrations don't run on deploy, so run it once in phpMyAdmin on `tusome_platform`:

```sql
ALTER TABLE schools ADD COLUMN db_server VARCHAR(40) DEFAULT NULL AFTER db_name;
```

Until you do, every school stays on the default server. Nothing breaks: `Tenant::find()` selects `*` and treats a missing column as NULL.

## APCu

If the host lets us enable APCu (cPanel → Select PHP Version → Extensions → `apcu`), the schema answers and school rows are shared across requests. Without it, they're shared within one request only. Turning it on needs no code change.

## Tests

`backend/tests/DatabaseServersTest.php` covers how the server and replica settings are read from `.env`: defaults, named servers, empty values and unknown names.
