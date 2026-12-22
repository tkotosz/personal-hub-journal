-- What is wrong with the services, as the platform's alerts say: one row for each time an alert fired
-- for a service, going on while `ended_at` is null.
CREATE TABLE problems (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    service text NOT NULL,
    title text NOT NULL,
    level text NOT NULL CHECK (level IN ('FAILING', 'ATTENTION')),
    detail text NOT NULL,
    alerts integer NOT NULL,
    blinds boolean NOT NULL,
    since timestamptz NOT NULL,
    ended_at timestamptz
);

CREATE UNIQUE INDEX problems_going_on ON problems (service, title) WHERE ended_at IS NULL;
CREATE INDEX problems_ended_at ON problems (ended_at) WHERE ended_at IS NOT NULL;

-- When the alerts last answered: one row, none before the first answer.
CREATE TABLE alert_checks (
    only_one boolean PRIMARY KEY DEFAULT true CHECK (only_one),
    checked_at timestamptz NOT NULL
);
