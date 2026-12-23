# journal

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that remembers what
happened: every event any service announces, most kept for 30 days, so the owner can see what the hub
did, what failed and what led to what. Built with the
[Turnout](https://turnout.readthedocs.io/) framework.

- **Every event is recorded once** (the queue `journal`, bound to `#`): its type, who announced
  it, who did it, when, the thing it was about, whether it tells of a failure, and its trace. What the
  event says beyond that is not kept.
- **Who did it** is the event's `actor`: `owner`, `system`, `automations`, or an agent such as
  `claude`. Not every event names someone; the journal guesses nobody.
- **A failure** is an event whose type ends in `.failed`, or one whose data has the status
  `FAILED` or `TIMED_OUT`.
- **Admin GraphQL** at `/graphql/admin` (never public, `schema/admin.graphql`):
  - `journalEvents(first, after, order, filter)`: the events in the order they arrived, newest or
    oldest first, filtered by service, type (patterns as in RabbitMQ: `*` is one word, `#` any
    number), subject, chain (`traceId`), outcome and who did it (`actors`); each with the services that received it.
  - `journalActivity(minutes)`: per service, how many events it sent and received in the last
    minutes, and how many told of a failure.
  - `serviceStates`: how every service is now (`OK`, `ATTENTION`, `FAILING`, `UNKNOWN`), since when and
    why. `pastServiceProblems(days)`: what was wrong in the last days and is over.
  - `brokerQueues`: every queue of the message broker, right now: how many messages wait, are in
    progress and were handled since it started (RabbitMQ's own numbers, no message), and whether a
    running service reads it.
- **How the services are** comes from the platform's alerts: the worker asks Grafana once a minute
  which of them fire, and keeps each problem from its start to its end. An alert says in its labels
  which `service` it is about, how bad it is (`severity`: `page` or `attention`), and whether
  nothing can be known about the others while it fires (`blinds`: `all`); personal-hub's
  `infra/grafana/` holds the rules.
- **Nothing is all right because nobody looked.** A service is `UNKNOWN` once the alerts have not
  answered for 10 minutes, and while nothing is measured. An answer without rules, with a rule in
  error, or with rules that stand still counts as none.
- **Grafana's address and a read-only token** are a connection of the owner's, granted to the journal
  (`public/connections.yaml`; personal-hub's `contract/connections.md`). Without it every service is
  `UNKNOWN`, and the rest works.
- **Who received an event** comes from the platform's catalog of running services
  (`CATALOG_FILE`, `/catalog/services.json`): the services whose bindings match the type today,
  without those that listen to every event (the journal, automations).
- **After 30 days** an event is removed (the worker, once a day), and so is a problem that is over. **Routine events** go after one
  day: a rule that ran (`automations.run.finished`) and the search's (`*.searchDocument.*`,
  `*.searchReindex.*`, `search.reindex.requested`), most of what arrives. A failed one stays for the
  30 days (`src/Domain/RoutineEvents.php`).
- `GET /health` (the database), `GET /metrics` (`journal_last_position`,
  `journal_last_recorded_timestamp_seconds`, `journal_alerts_checked_timestamp_seconds`, and
  `journal_expected_service` for each service that should be running, which the alert "Service gone"
  reads), JSON logs, OpenTelemetry traces of the requests,
  migrations in `journal-migrate`.

The journal announces no events of its own.

## Checking it

```sh
make test      # Behat and PHPUnit on their own, with a PostgreSQL of their own (compose.test.yaml)
make lint      # PHPStan (level max, the layers) and PHPCS
```

## The image

`tkotosz/personal-hub-journal:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `MESSAGE_BROKER_METRICS_URL` | Where that RabbitMQ gives its numbers (the plugin rabbitmq_prometheus), default `http://message-broker:15692` |
| `SERVICE_TOKEN` | Its identity towards the hub's connections service |
| `CONNECTIONS_URL` | That service, default `http://connections:8080` |
| `CATALOG_FILE` | The hub's catalog of services and their events, mounted read-only; default `/catalog/services.json` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: takes every event, runs the scheduled jobs |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `journal-traces` on the hub.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or a scheduled job) is kept as a file in `var/traces/`, on the volume `journal-traces`
(personal-hub's `services/journal.yaml`, on all three containers; it lasts across deploys). Only the failed
runs, without values (requests and data may be personal): what ran, on which rail, how long, and
what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`). The run's file is `var/traces/<pipeline>/<runId>.json`, its
pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch journal <run id>` copies them into its `var/runs/journal/`), then, here, on the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/journal   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/journal   # as text
```

Locally the runs stay in the local platform's volume: in personal-hub, `docker compose exec journal
vendor/bin/turnout runs --failed`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/` (`Event`, `EventType`, `BindingPattern`,
`Problem`, the `Journal`, `Problems`, `Alerts` and `Catalog` interfaces), `src/Application/<UseCase>/`
(`RecordEvent`, `PurgeEvents`, `CheckServices`, and the read-only `ListEvents`, `CountEvents`,
`ShowActivity`, `ShowServices`, `ListPastProblems` and `ShowQueues`), `src/Infrastructure/` (PostgreSQL, Grafana, RabbitMQ's numbers, the
platform's catalog file, in memory), and the ways in:
`src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat), `tests/Unit/`,
`tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL; in memory and file),
`tests/EndToEnd/`; the layers and the conventions in `tests/Architecture/`.
