#!/usr/bin/env bash
# Back up the OurWorks database and app folder, keeping the newest 7 backups.
# Run daily by ourworks-backup.timer; see ops/README.md for setup and restoring.
#
# Each backup is a folder named after its date and time, holding:
#   database.dump  pg_dump custom format (restore with pg_restore)
#   app.tar.gz     the whole app folder, including .env and uploads, minus
#                  what can be reinstalled or rebuilt (vendor, node_modules, caches)
#   SHA256SUMS     checksums of both
#
# Settings (environment variables):
#   APP_DIR      the repo folder; defaults to the one this script lives in
#   BACKUP_DIR   where backups go; defaults to /var/backups/ourworks
#   KEEP         how many backups to keep; defaults to 7
#   BACKUP_GROUP a group allowed to read the backups, for downloading them
#                elsewhere (see pull-backups.sh); unset, only root can read them

set -euo pipefail
umask 077

APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/.." && pwd)}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/ourworks}"
KEEP="${KEEP:-7}"
ENV_FILE="$APP_DIR/ourworks-backend/.env"

log() { echo "[$(date '+%F %T')] $*"; }

# Read one value from the backend's .env, without quotes.
env_value() {
  sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

[[ -r "$ENV_FILE" ]] || { log "Cannot read $ENV_FILE"; exit 1; }

name="$(date +%F_%H%M%S)"
partial="$BACKUP_DIR/.$name.partial"
# Parents like /var/backups get normal permissions; only the backups themselves are private.
(umask 022 && mkdir -p "$(dirname "$BACKUP_DIR")")
mkdir -p "$BACKUP_DIR"
if [[ -n "${BACKUP_GROUP:-}" ]]; then
  chgrp "$BACKUP_GROUP" "$BACKUP_DIR"
  chmod 750 "$BACKUP_DIR"
fi
mkdir "$partial"
# A failed run leaves nothing behind, so it never pushes a good backup out of the newest $KEEP.
trap 'rm -rf "$partial"' EXIT

log "Dumping database $(env_value DB_DATABASE)"
PGPASSWORD="$(env_value DB_PASSWORD)" pg_dump \
  --format=custom \
  --host="$(env_value DB_HOST)" \
  --port="$(env_value DB_PORT)" \
  --username="$(env_value DB_USERNAME)" \
  --dbname="$(env_value DB_DATABASE)" \
  --file="$partial/database.dump"
pg_restore --list "$partial/database.dump" > /dev/null

log "Archiving $APP_DIR"
app_name="$(basename "$APP_DIR")"
tar --create --gzip \
  --file="$partial/app.tar.gz" \
  --directory="$(dirname "$APP_DIR")" \
  --exclude="$app_name/ourworks-backend/vendor" \
  --exclude="$app_name/*/node_modules" \
  --exclude="$app_name/ourworks-backend/bootstrap/cache/*.php" \
  --exclude="$app_name/ourworks-backend/storage/framework/cache/data/*" \
  --exclude="$app_name/ourworks-backend/storage/framework/sessions/*" \
  --exclude="$app_name/ourworks-backend/storage/framework/views/*" \
  "$app_name"
tar --list --gzip --file="$partial/app.tar.gz" > /dev/null

(cd "$partial" && sha256sum database.dump app.tar.gz > SHA256SUMS)
if [[ -n "${BACKUP_GROUP:-}" ]]; then
  chgrp -R "$BACKUP_GROUP" "$partial"
  chmod -R g+rX "$partial"
fi
mv "$partial" "$BACKUP_DIR/$name"
trap - EXIT
log "Saved $BACKUP_DIR/$name ($(du -sh "$BACKUP_DIR/$name" | cut -f1))"

# Keep the newest $KEEP backups. Counting rather than going by age means old
# backups are only removed once newer ones have actually succeeded.
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | head -n "-$KEEP" | while read -r old; do
  log "Removing $old"
  rm -rf "$old"
done
