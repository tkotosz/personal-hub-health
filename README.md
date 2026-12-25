# health

A [personal-hub](https://github.com/tkotosz/personal-hub) service: the owner's weight and body
composition, sleep, heart rate, heart rate variability and calories burned, as Garmin Connect has them.
It keeps every record, follows Garmin's corrections, and answers with the records themselves or with
their course by day, week or month.

It is built with the [Turnout](https://turnout.readthedocs.io/) framework and meets the platform's
service contract (personal-hub `docs/architecture.md`, section 7).

- **Admin GraphQL** at `/graphql/admin`: a Federation v2 subgraph (`schema/admin.graphql`): the
  weigh-ins, the nights, the heart rates of the days, the trend of each, the calories burned, how the sync
  stands, and asking for a sync.
- **Tools** at `/mcp-tools/admin.graphql`: `health_weigh_ins`, `health_weight_trend`,
  `health_nights`, `health_sleep_trend`, `health_heart_days`, `health_heart_trend`,
  `health_burned_days`, `health_status`, `health_sync`.
- **Events** as CloudEvents: `health.weight.recorded`, `health.weight.changed` and
  `health.weight.removed`, and `health.night.recorded` for a new night, each with only the record's
  `id` (a night's is its day); `health.notification.requested`
  when the owner has to do something for the sync to go on. The service consumes none.
- `GET /health`, `GET /metrics` (Prometheus text, `health_…`), `GET /connections.yaml` (which
  outside account it uses).
- **Logs** as JSON lines, **traces** through OpenTelemetry, **failed runs** kept to replay (below).
  A log line has counts, never a measurement.

## The sync

The worker reads Garmin's Personal API with the owner's key, which the hub's connections service
keeps and gives out (the connection `garmin`, granted to `health`).

- The first sync reads the whole history, once. It announces no events for it.
- After that it reads the last 30 days every hour. What Garmin has new is added, what it corrected is
  changed, and what the owner deleted there is removed here.
- Nothing is removed when Garmin's answer is empty, or has something in it this service does not
  understand: a changed format must not look like a deleted history.
- A weigh-in from before Garmin had them can be imported straight into the table `weigh_ins`, with `imported`
  true. It is listed and summed up like the others, and the sync never changes or removes it.
- `syncHealth` (the tool `health_sync`) asks for one at once, of the whole history when wanted: a
  change older than 30 days is only found that way.
- Weight, sleep, heart rate, heart rate variability and calories are asked for one after another, each with a
  history of its own: one that Garmin has trouble with leaves the others alone, and the problem names it.
- After a problem it tries again every 15 minutes. `healthStatus` says what is wrong and what to do.
  The owner gets one notification for each time it starts failing, and only when it is something
  they have to do, such as a missing grant or a refused key.

A measurement is known by its time: Garmin gives it no id. Weights are kept in grams and answered in
kilograms. A scale may give only the weight; the other values are empty then.

Of nights, heart rates and calories there is one a day. A night belongs to the day of waking up where the owner
was, and so does its heart rate variability. Garmin gives them again with better values later: the last
answer is kept. One that is gone from Garmin is removed only within the last 30 days, because Garmin may
drop what is old. Today's heart rate is as far as it has come, and stays out of the trend until
tomorrow. The heart rate through the day is not kept: Garmin has it for some months only.

The calories burned are Garmin's own total of the day: at rest and by moving, activities included, so an
activity's calories are never added to them. They grow through the day, each time the watch is read. Old
days that have only the activities' calories are left out: their total is not the day's. `burnedDays` also
says what is `usual`: the average of a day in the four full weeks before the day's week, which makes it
the same from Monday to Sunday. It needs seven known days.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=health` there;
its `make contract-verify` checks the service with the others.

This repository is public: tests and examples use invented measurements.

## The image

`tkotosz/personal-hub-health:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080:
`/graphql/admin`, `/mcp-tools/admin.graphql`, `/connections.yaml`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` (the worker) |
| `CONNECTIONS_URL` | The hub's connections service (default `http://connections:8080`), which gives the Garmin key (the worker) |
| `SERVICE_TOKEN` | The service's token there (the worker) |
| `LOG_LEVEL` | The lowest level written: `debug`, `info` (default), `notice`, `warning`, `error` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running, once: sends the events and reads Garmin |

It writes to `/tmp` and to `/app/var/traces` (the failed runs, below; a volume).

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver) is kept as a file in `var/traces/`, on the volume `health-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch health <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Layout and tests

See `AGENTS.md`. `src/Domain/`, `src/Application/<UseCase>/`, `src/Infrastructure/` (Garmin,
PostgreSQL, in memory), and the ways in: `src/Presentation/Http/` and `src/Presentation/Cli/`.
Tests: `features/` (Behat), `tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and
PostgreSQL), `tests/EndToEnd/`; the layers and the conventions in `tests/Architecture/`.

## Dependency updates on GitHub

After the first push to `main`, let CI run. Check the job names in `.github/ci-ruleset.json`
against the results. From the new repository, run `bash .github/setup-dependabot.sh` with
`jq` and the GitHub CLI signed in as a repository administrator. This creates the default
branch ruleset if needed and verifies required checks, Dependabot alerts, automatic security
updates and auto-merge. If existing rules are missing checks, update them and run it again.

Dependabot checks Composer daily and GitHub Actions monthly. Security fixes are grouped
separately. The daily Composer audit can flag advisories before GitHub offers a fix.
Dependabot pull requests merge when required checks pass. A failed CI run mentions the
repository owner on the pull request.
