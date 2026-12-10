# Production

vivetulinea.es runs on one DigitalOcean droplet managed by Ploi. No staging environment. Read-only work needs no confirmation; anything that writes needs the user's explicit go-ahead (see `AGENTS.md`).

## Access

- `ssh ploi@159.65.193.194` (Ubuntu 22.04). Key-based; the user's machine already has it.
- App path: `/home/ploi/vivetulinea.es`.
- `ploi` has no passwordless sudo, except `service php8.4-fpm reload`. Package upgrades, FPM pool edits and root-only logs go through the Ploi panel or the user.
- The `mysql` CLI does not work as `ploi`. Query the database with `php artisan tinker --execute='...'` from the app path.

## Stack

- Droplet: 2 vCPU, 2 GB RAM, 2 GB swap, 60 GB disk. CPU sits ~98% idle; RAM is the only pressure point.
- PHP 8.4 FPM (`/run/php/php8.4-fpm.sock`). Other PHP versions are installed but unused by this site.
- FPM pool `/etc/php/8.4/fpm/pool.d/www.conf`: `pm = dynamic`, `max_children = 14` (each worker ~55 MB), `max_requests = 500`, `request_terminate_timeout = 60`.
- MySQL (local). Slow query log off by default; enable temporarily when chasing slow queries.
- Redis on 127.0.0.1:6379, used as cache.
- Nginx vhost `/etc/nginx/sites-enabled/vivetulinea.es`, Ploi includes in `/etc/nginx/ploi/vivetulinea.es/{before,server,after}/`. `before/ssl-redirect.conf` only redirects http→https and www→apex.
- The scheduler (`schedule:run`) is configured in Ploi, not in the repo.
- No AAAA record: all client traffic is IPv4. fail2ban has only the `sshd` jail; it never blocks web users.

## Logs

- `/var/log/nginx/vivetulinea.es-error.log`: site errors. `upstream timed out` here means a request passed the 60 s FPM limit.
- `/var/log/nginx/vivetulinea.es-access.log`: site requests (combined format). `grep` a user's public IP to see what reached the server.
- `/var/log/nginx/access.log` and `error.log` belong to the catch-all vhost: bot noise, not this site.
- `storage/logs/laravel.log`: application errors (also in Sentry).
- `/var/log/php8.4-fpm.log`: FPM master, root only.
- `sar -r` (memory), `-u` (CPU), `-W` (swap), `-q` (load): sysstat history every 10 min.

## Deploy

`ploi-deploy.sh` (tracked in the repo) is run by the user on the server from the app path. It pulls `main`, runs `composer install --no-dev`, reloads FPM, builds assets with `npm ci && npm run build`, runs `php artisan migrate --force`, rebuilds the config/event/route/view caches and relinks storage. There is no automatic deploy on merge. The `deploy-backup` skill holds the step-by-step procedure.

## Backups

`./backup-production.sh`, run locally, dumps the database on the server with `mysqldump` (credentials read from the server `.env`), gzips it into `storage/backups/` (gitignored, last 5 kept), downloads it to `~/Desktop/backups-vivetulinea/` and checks it with `gzip -t`.

Restore locally: `gunzip` the file, then `vendor/bin/sail mysql < file.sql`. Restoring on production overwrites live data: only with the user's explicit instruction.

## Open infrastructure debt

**Sessions on the file driver.** About 1M session files sit in `storage/framework/sessions/`. Laravel's session GC lottery scanned them all on random requests and caused 504s, so `config/session.php` has `lottery => [0, 100]`. Production `.env` sets `SESSION_LIFETIME` to five years, so files never expire on their own. Do not re-enable the lottery while the file driver is in use. Pending, in this order:

1. Switch `SESSION_DRIVER` to `redis`. Nearly all users carry a `remember_token`, so they are re-authenticated transparently.
2. Lower `SESSION_LIFETIME` to 30-90 days; the remember cookie carries persistence.
3. Off-peak, delete old session files: `find storage/framework/sessions -type f -mtime +30 -delete`. Listing the directory alone takes ~8 s.

## Triage: "the server stopped responding" / slowness

Isolated reports from one user at a time (often Safari's "server stopped responding") have always been the user's network, not the server: responses take ~40 ms and the heaviest dashboard ~15 ms.

1. Ask for the user's public IP and the exact time, then `grep` it in the site access log. A `200` with a low time means the server was fine; no entry means the request never arrived.
2. Check the site error log for `upstream timed out` around that time.
3. Ask the user to switch Wi-Fi/mobile data, disable Low Power Mode and try another site at the same moment.

If several users on the same ISP report it at once, putting the site behind Cloudflare is the fallback. That requires `TrustProxies` to trust Cloudflare, SSL mode Full (strict), nameservers moved to Cloudflare and the droplet firewall restricted to Cloudflare IPs.
