#!/usr/bin/env bash
# Nightly backup of every Tusome database on the live server: the home school's (DB_NAME), the
# platform database (PLATFORM_DB_NAME) and each enrolled school's own (platform schools.db_name).
#
# Each night goes into ~/db_backups/nightly/YYYY-MM-DD/<database>.sql.gz; nights older than
# KEEP_DAYS (14) are removed. The hand-made backups directly in ~/db_backups are never touched.
#
# Runs from cron on the server (installed once, see the command at the bottom), from the server's
# copy of the repo - not from public_html, so the website can't serve it. The database login is
# read from the live site's backend/.env and never printed or put on a command line.
#
# Settings (environment variables, all optional):
#   ENV_FILE    the .env with DB_HOST/DB_PORT/DB_USER/DB_PASS/DB_NAME/PLATFORM_DB_NAME
#   BACKUP_DIR  where the nightly folders go
#   KEEP_DAYS   how many nights to keep
set -euo pipefail

ENV_FILE="${ENV_FILE:-$HOME/public_html/eSpace/backend/.env}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/db_backups/nightly}"
KEEP_DAYS="${KEEP_DAYS:-14}"

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*"; }

# One value from the .env, without running it as shell code (quotes around the value removed)
env_value() {
    local line
    line="$(grep -E "^$1=" "$ENV_FILE" | tail -n 1 || true)"
    line="${line#*=}"
    line="${line%$'\r'}"
    line="${line%\"}"; line="${line#\"}"
    line="${line%\'}"; line="${line#\'}"
    printf '%s' "$line"
}

[ -r "$ENV_FILE" ] || { log "ERROR: cannot read $ENV_FILE"; exit 1; }
DB_HOST="$(env_value DB_HOST)"; DB_HOST="${DB_HOST:-localhost}"
DB_PORT="$(env_value DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_USER="$(env_value DB_USER)"
DB_PASS="$(env_value DB_PASS)"
HOME_DB="$(env_value DB_NAME)"
PLATFORM_DB="$(env_value PLATFORM_DB_NAME)"; PLATFORM_DB="${PLATFORM_DB:-tusome_platform}"

# The login in a private option file (mode 600), removed when the script ends
CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
chmod 600 "$CNF"
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "$DB_HOST" "$DB_PORT" "$DB_USER" "${DB_PASS//\"/\\\"}" > "$CNF"

# Every database to back up, each once
DBS="$HOME_DB
$PLATFORM_DB"
if SCHOOL_DBS="$(mysql --defaults-extra-file="$CNF" -N -B -e "SELECT DISTINCT db_name FROM schools WHERE db_name IS NOT NULL AND db_name <> ''" "$PLATFORM_DB" 2>/dev/null)"; then
    DBS="$DBS
$SCHOOL_DBS"
else
    log "WARNING: could not list the schools in $PLATFORM_DB - backing up the home and platform databases only"
fi
DBS="$(printf '%s\n' "$DBS" | grep -v '^$' | sort -u)"

NIGHT="$BACKUP_DIR/$(date +%F)"
mkdir -p "$NIGHT"
chmod 700 "$BACKUP_DIR" "$NIGHT"

failed=0
while IFS= read -r db; do
    [ -n "$db" ] || continue
    out="$NIGHT/$db.sql.gz"
    # --single-transaction: a consistent copy without locking the site
    if mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers --no-tablespaces "$db" | gzip -6 > "$out.part"; then
        mv "$out.part" "$out"
        chmod 600 "$out"
        log "ok   $db ($(du -h "$out" | cut -f1))"
    else
        rm -f "$out.part"
        log "FAIL $db"
        failed=$((failed + 1))
    fi
done <<< "$DBS"

# Nights older than KEEP_DAYS go (only the dated folders under nightly/)
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20??-??-??' -mtime +"$KEEP_DAYS" -exec rm -rf {} +

log "done: $(printf '%s\n' "$DBS" | wc -l | tr -d ' ') databases, $failed failed, kept the last $KEEP_DAYS nights in $BACKUP_DIR"
[ "$failed" -eq 0 ]

# Install once on the server (runs every night at 01:30, server time):
#   (crontab -l 2>/dev/null | grep -v 'ops/backup-databases.sh'; echo '30 1 * * * bash $HOME/repositories/eSpace/ops/backup-databases.sh >> $HOME/logs/db-backup.log 2>&1') | crontab -
