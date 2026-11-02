#!/usr/bin/env bash
# Download new OurWorks backups from the server to this computer, keeping the newest 7 here.
# Run once a day after login by ourworks-backup-pull.timer (a systemd user timer); see ops/README.md.
#
# Backups already here are never deleted because they are gone from the server, so a
# wiped or broken server can't take the local copies with it. Each download is checked
# against its SHA256SUMS; a bad one is removed so the next run fetches it again.
#
# Settings, in ~/.config/ourworks/backup-pull.conf (shell syntax):
#   REMOTE     where to download from, as rsync takes it, e.g. nikolai@ourworks.example:/var/backups/ourworks
#   LOCAL_DIR  where backups go; defaults to ~/Backups/ourworks
#   KEEP       how many to keep; defaults to 7
#   SSH_KEY    the key to log in with; defaults to ~/.ssh/ourworks_backup
#
# Pass --force to download again even if it already ran today.

set -euo pipefail

CONFIG="${XDG_CONFIG_HOME:-$HOME/.config}/ourworks/backup-pull.conf"
STATE_DIR="${XDG_STATE_HOME:-$HOME/.local/state}/ourworks"
if [[ -r "$CONFIG" ]]; then
  # shellcheck source=/dev/null
  source "$CONFIG"
fi
: "${REMOTE:?Set REMOTE in $CONFIG}"
LOCAL_DIR="${LOCAL_DIR:-$HOME/Backups/ourworks}"
KEEP="${KEEP:-7}"
SSH_KEY="${SSH_KEY:-$HOME/.ssh/ourworks_backup}"

stamp="$STATE_DIR/last-pull"
today="$(date +%F)"
if [[ "${1:-}" != --force && "$(cat "$stamp" 2>/dev/null)" == "$today" ]]; then
  echo "Already downloaded today"
  exit 0
fi

mkdir -p "$LOCAL_DIR" "$STATE_DIR"
chmod 700 "$LOCAL_DIR"

echo "Downloading from $REMOTE"
# Copy the folder's contents: "host:/path/", or "host:" as is (the restricted key's own folder).
source_dir="$REMOTE"
[[ "$source_dir" == *: ]] || source_dir="${source_dir%/}/"
# Hidden entries are backups still being written on the server.
failed=0
rsync --recursive --times --perms --no-owner --no-group --info=stats1 --exclude='.*' \
  -e "ssh -i $SSH_KEY -o BatchMode=yes -o ConnectTimeout=20" \
  "$source_dir" "$LOCAL_DIR/" || status=$?
# 23/24: some files couldn't be read or vanished. Keep what did arrive, but fail so it retries.
case "${status:-0}" in
  0) ;;
  23 | 24) failed=1 ;;
  *) exit "$status" ;;
esac

for dir in "$LOCAL_DIR"/20*/; do
  [[ -d "$dir" && ! -e "$dir/.verified" ]] || continue
  if (cd "$dir" && sha256sum --quiet --check SHA256SUMS); then
    touch "$dir/.verified"
    echo "Got $(basename "$dir")"
  else
    echo "Checksum failed for $(basename "$dir"); removing it so the next run downloads it again"
    rm -rf "$dir"
    failed=1
  fi
done

find "$LOCAL_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | head -n "-$KEEP" | while read -r old; do
  echo "Removing $(basename "$old")"
  rm -rf "$old"
done

if ((failed)); then
  exit 1
fi
echo "$today" > "$stamp"
echo "Done: $(find "$LOCAL_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' | wc -l) backups in $LOCAL_DIR"
