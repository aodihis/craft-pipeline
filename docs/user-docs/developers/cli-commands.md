# CLI Commands

Craft Pipeline registers Artisan CLI commands (`php craft ...`) for inspecting, running, retrying, pruning, exporting, and importing pipelines from terminals, cron jobs, and deployment scripts.

## `pipeline:list`

Lists all configured pipelines with their status, trigger types, step counts, and latest run status.

```bash
php craft pipeline:list
php craft pipeline:list --enabled
php craft pipeline:list --disabled
php craft pipeline:list --paused
php craft pipeline:list --json
```

## `pipeline:run`

Queues a live run for a pipeline's manual trigger, or executes an immediate dry run when `--dry-run` is passed. Accepts a numeric pipeline ID or UUID.

```bash
php craft pipeline:run 42
php craft pipeline:run 42 --entry=128 --site=1 --trigger=manual
php craft pipeline:run 42 --dry-run --skip-ai --json
```

## `pipeline:retry`

Queues a retry for a finished live run by run ID or UUID. Pass `--from-failed` to resume from the failed step instead of re-running every step.

```bash
php craft pipeline:retry 105
php craft pipeline:retry 105 --from-failed --json
```

## `pipeline:prune`

Deletes run and step history older than the configured `pruneDays` retention window, or overrides it with `--days`.

```bash
php craft pipeline:prune
php craft pipeline:prune --days=14
```

## `pipeline:export`

Exports a pipeline definition as portable JSON (referencing Craft sections, entry types, sites, and volumes by handle/UID) to stdout or a file.

```bash
php craft pipeline:export 42
php craft pipeline:export 42 --output=storage/welcome-email.json
```

## `pipeline:import`

Imports a portable JSON file (or `-` to read from stdin). Imported pipelines default to **disabled** for safety unless `--enable` is passed.

```bash
php craft pipeline:import storage/welcome-email.json
php craft pipeline:import storage/welcome-email.json --enable --json
cat storage/welcome-email.json | php craft pipeline:import -
```
