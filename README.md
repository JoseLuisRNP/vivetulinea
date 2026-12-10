# Vive tu línea

Points-based diet app for a dietitian practice, live at [vivetulinea.es](https://vivetulinea.es). Members log meals against daily and weekly point budgets; dietitians manage them from a Filament admin.

Laravel 12, Inertia v2 + Vue 3 (TypeScript), Filament v4, Tailwind 4 + daisyUI 5, MySQL. Local development runs on Sail.

## Run locally

```bash
cp .env.example .env
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
  laravelsail/php84-composer composer install
vendor/bin/sail up -d
vendor/bin/sail artisan key:generate
vendor/bin/sail artisan migrate
vendor/bin/sail npm ci
vendor/bin/sail npm run dev
```

## Checks

```bash
vendor/bin/sail composer test     # PHPUnit on MySQL
vendor/bin/sail composer lint     # Pint
vendor/bin/sail npm run lint:check
vendor/bin/sail npm run format:check
vendor/bin/sail npm run typecheck
```

## Docs

- `AGENTS.md`: conventions and gotchas for anyone (human or agent) changing the code.
- `docs/agents/domain.md`: how the points diet works.
- `docs/agents/production.md`: server, logs, deploy and backups.
