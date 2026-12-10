---
name: prod-debug
description: Investigate a vivetulinea.es production incident read-only — errors, 500s/504s, slowness, a user who can't load the app, data questions. Use when the user reports a problem in production or asks what is happening on the live server or database.
---

# Debug production (read-only)

Everything here only reads. Before any write on the server (editing files or config, deleting, restarting, migrating, changing data, enabling a slow log), stop and get the user's explicit go-ahead. Server topology, log paths and known debt are in `docs/agents/production.md`; read it first.

Run each server command as `ssh ploi@159.65.193.194 '<command>'`, from `/home/ploi/vivetulinea.es` for app commands.

## 1. Pin down the report

Get from the user: what failed, the URL or screen, the exact time (Madrid time; logs are in server time, UTC), the user's id or phone, and their public IP if it is a connectivity report. Ask once for whatever is missing.

## 2. Pick the branch

- **Error or broken screen** → step 3.
- **Slowness or "server stopped responding"** → step 4.
- **Wrong numbers or missing data** → step 5.

## 3. Errors

1. `tail -n 200 storage/logs/laravel.log` and look for entries around the reported time. Sentry holds the same errors with request context.
2. `grep` the time window in `/var/log/nginx/vivetulinea.es-error.log`.
3. Reproduce locally under Sail with the same input before proposing a fix. Fixes go through a normal PR.

Done when the stack trace or log line is tied to a code path and the cause is explained.

## 4. Slowness and timeouts

1. `grep '<ip>' /var/log/nginx/vivetulinea.es-access.log` around the time. A `200` means the server answered; no line means the request never reached it.
2. `grep 'upstream timed out' /var/log/nginx/vivetulinea.es-error.log | tail`. Timeouts mean a request ran past the 60 s FPM limit.
3. Resource history: `sar -r`, `sar -u`, `sar -q`, `sar -W` for the day (`-f /var/log/sysstat/saDD` for older days).
4. If only one user is affected and the server answered, it is their network: follow the triage in `docs/agents/production.md`.

Done when you can say whether the request reached the server, how long it took, and whether server resources were under pressure.

## 5. Data questions

Query through tinker, never by editing rows:

```bash
ssh ploi@159.65.193.194 "cd /home/ploi/vivetulinea.es && php artisan tinker --execute='dump(App\Models\User::find(123)?->only([\"id\",\"role\",\"is_actived\",\"dietician_id\"]));'"
```

Use only reads (`find`, `where()->get()`, `count()`). Remember that `users.email` is the phone and meals older than 3 months are deleted daily.

Done when the answer is backed by a query result you can show the user.

## 6. Report

Tell the user the cause, the evidence (log lines, query output) and the proposed fix. If you learned something durable about production, update `docs/agents/production.md` in the fix PR.
