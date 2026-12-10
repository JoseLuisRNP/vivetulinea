---
name: deploy-backup
description: Back up the vivetulinea.es production database and deploy main to production. Use when the user asks to deploy, release, ship to production, or take/restore a production backup.
---

# Back up and deploy

Deploying, migrating and restoring write to production: each one needs the user's explicit go-ahead in this conversation. Taking a backup only reads, so it can run without asking. Server details are in `docs/agents/production.md`.

## Back up

1. From the repo root on the user's machine: `./backup-production.sh`.
2. Done when the script prints the local path of the `.sql.gz` and its integrity check passed. Give the user the path.

## Deploy

1. **Check what ships.** `git fetch origin && git log --oneline origin/main` and compare with what is live: `ssh ploi@159.65.193.194 'cd /home/ploi/vivetulinea.es && git log --oneline -1 && git status --short'`. List the commits that will go out and any new files in `database/migrations/`. If the server's working tree has local changes, stop and show them to the user: `git pull` will fail or carry them along.
2. **Back up** (section above). Always before a deploy with migrations.
3. **Ask for the go-ahead**, naming the commits and migrations from step 1.
4. **Pull, then run the script.** Pull first so that changes to `ploi-deploy.sh` in this release take effect now; otherwise the old version runs and its own `git pull` is the one that fetches them:
   ```bash
   ssh ploi@159.65.193.194 'cd /home/ploi/vivetulinea.es && git pull origin main && bash ploi-deploy.sh'
   ```
   The build needs several minutes; use a long timeout.
5. **Verify.** The script ends with `Application deployed!`. Then `curl -sS -o /dev/null -w '%{http_code}\n' https://vivetulinea.es/login` returns `200`, and `tail -n 50 storage/logs/laravel.log` on the server shows no new errors.

Done when all three checks in step 5 pass. Report the deployed commit to the user.

## Restore

Only on the user's explicit instruction naming the backup file. Follow "Backups" in `docs/agents/production.md`, and take a fresh backup first.
