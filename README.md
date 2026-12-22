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
- **Who received an event** comes from the platform's catalog of running services
  (`CATALOG_FILE`, `/catalog/services.json`): the services whose bindings match the type today,
  without those that listen to every event (the journal, automations).
- **After 30 days** an event is removed (the worker, once a day). **Routine events** go after one
  day: a rule that ran (`automations.run.finished`) and the search's (`*.searchDocument.*`,
  `*.searchReindex.*`, `search.reindex.requested`), most of what arrives. A failed one stays for the
  30 days (`src/Domain/RoutineEvents.php`).
- `GET /health` (the database), `GET /metrics` (`journal_last_position`,
  `journal_last_recorded_timestamp_seconds`), JSON logs, OpenTelemetry traces of the requests,
  migrations in `journal-migrate`.

The journal announces no events of its own.

## Running it

A platform service: personal-hub's core `compose.yaml` runs it from the pinned image
`tkotosz/personal-hub-journal:<version>`, its settings (`DATABASE_URL`, `MESSAGE_BROKER_URL`) from
personal-hub's `bin/platform-services`.

```sh
make test      # Behat and PHPUnit on their own, with a PostgreSQL of their own (compose.test.yaml)
make lint      # PHPStan (level max, the layers) and PHPCS
make image     # the release image, tkotosz/personal-hub-journal:<VERSION>, built locally
make dev       # this checkout's build in personal-hub's running platform; make dev-stop goes back
```

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or a scheduled job) is kept as a file in `var/traces/`, on the volume `journal-traces`
(personal-hub's `compose.yaml`, on all three containers; it lasts across deploys). Only the failed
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
the `Journal` and `Catalog` interfaces), `src/Application/<UseCase>/` (`RecordEvent`,
`PurgeEvents`, and the read-only `ListEvents`, `CountEvents` and `ShowActivity`),
`src/Infrastructure/` (PostgreSQL, the platform's catalog file, in memory), and the ways in:
`src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat), `tests/Unit/`,
`tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL; in memory and file),
`tests/EndToEnd/`; the layers and the conventions in `tests/Architecture/`.
