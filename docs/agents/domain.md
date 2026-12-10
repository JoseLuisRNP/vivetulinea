# Domain

How the points diet works and how it maps to the code. UI copy and some stored values are Spanish; the Spanish term is given where it appears in code or UI.

## People and roles

`users.role` is a string: `member`, `dietician` or `admin` (`App\Models\User`).

- **Member** (cliente): logs meals in the Inertia app. Belongs to a dietitian through `users.dietician_id`. Can be deactivated (`is_actived = false`); `HandleActiveUsersMiddleware` then sends them to `no-active`.
- **Dietician** (dietista): manages their members, foods and invitations in Filament. Sees a member's diary only if `User::canSeeDiary` allows it: own members, plus the partner rule for users `4` and `14`.
- **Admin**: Filament access. User `1` is the super-admin (`isSuperAdmin()`) and the default dietitian for campaign signups.

`users.email` stores the phone number. The column name is legacy; treat it as "phone" everywhere.

## Signing up

- **Invitation**: a dietitian creates an `Invitation` keyed by phone, carrying the member's name, point budgets and macros. Registering with that phone creates the user with those values and deletes the invitation.
- **Campaign** (campaña): a public link `/campaign?referer=<slug>`. Creates a member under user `1` with `campaign_id` set. Signup stays open through `end_date` (inclusive, Madrid clock). `campaigns.free_days` bounds the trial; `app:check-expired-campaigns-users` deactivates expired campaign users daily. The migration file is misspelled `campaing`.

## Points

Each member has a `daily_points` budget and a `weekly_points` reserve, plus macro targets (`proteins`, `sugars`, `fats`).

- **Food** (alimento): the global catalogue, managed in Filament and bulk-imported from Excel with `app:food-import`. Each food has `points` per `quantity` + `unit`, and a `color`.
- **UserFood** (mis alimentos, table `user_foods`): foods a member creates for themselves. Cannot be added on a no-count day.
- **Colours** group points by macro: `blue` proteins, `green` sugars, `red` fats, `yellow` empty points. `black` (negro) counts toward the daily total but has no bucket in the dashboard breakdown. `DashboardService::calculatePointsByColor` sums the buckets per day; recipe meals split their points by the recipe's macro breakdown.
- **Meal** (comida): a diary entry with `points`, `quantity`, `color`, `time_of_day` and `consumed_at` (a calendar day, see UserTime in `AGENTS.md`). `time_of_day` is one of `Desayuno`, `Media mañana`, `Almuerzo`, `Merienda`, `Cena`.
- **Recipe** (receta): a member's recipe made of `RecipeFood` lines, each pointing at a `food_id` or a `user_food_id`. Line points round to 0.5. Recipe-level `proteins`/`sugars`/`fats`/`empty_points` drive the colour split. Unit is `ración`.

## Weeks and overspend

- The member's week starts on the weekday after their registration day (`DashboardService`: `startOfWeek($user->created_at->addDay()->dayOfWeek)`).
- Daily overspend (points above `daily_points`) is taken from the weekly reserve. `weekRemainingPoints = weekly_points - overspend this week`.

## No-count days

A **no-count day** (día de no contar, `NoCountDay`) is a day where the daily budget does not apply. Everything eaten that day comes out of the weekly reserve instead. Foods flagged `no_count` are free on those days; `special_no_count` (max 3 a day, pink) and `oil_no_count` (max 2 a day, green) are limited extras.

## Guidelines and weight

- **Guideline** (pautas): daily counters for `water`, `fruit`, `vegetable` and `sport`, one row per member per day, created on first dashboard view.
- **Weight** (peso): weigh-ins over time; `users.target_weight` is the goal.

## Data retention

`app:delete-meals-data` hard-deletes meals older than 3 months every day at 14:00 Madrid time. History beyond that does not exist.
