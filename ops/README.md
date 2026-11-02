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

Backups on the same disk don't survive losing the server. Copy `/var/backups/ourworks`
somewhere else too (another machine, or object storage with rclone or restic).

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
