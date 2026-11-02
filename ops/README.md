# Server operations

## Daily backups

`backup.sh` dumps the database and archives the app folder (including `.env` and
uploaded images) into `/var/backups/ourworks/<date>_<time>/`, keeping the newest 7.
`ourworks-backup.timer` runs it every night around 03:30.

### Setup

The server's `pg_dump` must be the same major version as the database server or newer.

```bash
sudo cp ops/ourworks-backup.service ops/ourworks-backup.timer /etc/systemd/system/
sudo systemctl edit --full ourworks-backup.service   # only if the app isn't in /var/www/ourworks
sudo systemctl daemon-reload
sudo systemctl enable --now ourworks-backup.timer

sudo systemctl start ourworks-backup.service          # run one now to check it works
journalctl -u ourworks-backup.service -n 20
ls -l /var/backups/ourworks/
systemctl list-timers ourworks-backup.timer           # when it runs next
```

Backups on the same disk don't survive losing the server, so also download them to
another machine (next section).

## Downloading backups to your own computer

`pull-backups.sh` runs as a systemd user timer: about two minutes after you log in
(and at midnight if you're still logged in), once a day, it downloads any new
backups and keeps the newest 7 locally. Local copies are never removed just because
they're gone from the server.

On the server, let one login read the backups, ideally with a key that can do nothing else:

```bash
sudo groupadd --system ourworks-backup
sudo usermod -aG ourworks-backup nikolai
sudo systemctl start ourworks-backup.service      # re-run so the backups get the group
```

On your computer, make a key just for this (no passphrase, since it runs unattended):

```bash
ssh-keygen -t ed25519 -f ~/.ssh/ourworks_backup -N "" -C "ourworks-backup-pull"
cat ~/.ssh/ourworks_backup.pub
```

Add it to `~/.ssh/authorized_keys` on the server, limited to read-only rsync of the backups
(`rrsync` ships with rsync; find it with `which rrsync` or under `/usr/share/doc/rsync*/support/`):

```
command="/usr/bin/rrsync -ro /var/backups/ourworks",restrict ssh-ed25519 AAAA... ourworks-backup-pull
```

Then configure and start it on your computer:

```bash
mkdir -p ~/.config/ourworks
cat > ~/.config/ourworks/backup-pull.conf <<'CONF'
# With the rrsync key, paths are relative to /var/backups/ourworks, so just "host:".
REMOTE=nikolai@your-server:
LOCAL_DIR=$HOME/Backups/ourworks
KEEP=7
CONF

mkdir -p ~/.config/systemd/user
cp ops/ourworks-backup-pull.service ops/ourworks-backup-pull.timer ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now ourworks-backup-pull.timer

ops/pull-backups.sh --force                              # try it now
journalctl --user -u ourworks-backup-pull.service -n 20  # later runs
```

Without the rrsync restriction, use the full path instead: `REMOTE=nikolai@your-server:/var/backups/ourworks`.

### Restoring

Check the backup first:

```bash
cd /var/backups/ourworks/<date>_<time>
sha256sum -c SHA256SUMS
```

App folder (unpacks to `./ourworks`; move the current folder aside first):

```bash
sudo tar -xzf app.tar.gz -C /var/www
cd /var/www/ourworks/ourworks-backend
composer install --no-dev --optimize-autoloader
php artisan config:cache && php artisan route:cache
cd ../ourworks-frontend && npm ci && npm run build
```

Database (replaces what's there; uses the connection settings from `.env`):

```bash
pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -p <DB_PORT> -U ourworks -d ourworks database.dump
```
