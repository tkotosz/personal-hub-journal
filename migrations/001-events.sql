-- The journal: every event of the hub, without its data (which can hold a notification's text or a
-- whole document). `seq` is the order of arrival, what pages and followers go on from. An event is
-- kept once: the broker delivers at least once, and a sender's id is unique for that sender.
CREATE TABLE events (
    seq bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id varchar(255) NOT NULL,
    source varchar(255) NOT NULL,
    type varchar(255) NOT NULL,
    subject text,
    time timestamptz NOT NULL,
    outcome text NOT NULL CHECK (outcome IN ('OK', 'FAILED')),
    correlation_id text,
    trace_id text,
    recorded_at timestamptz NOT NULL,
    UNIQUE (source, id)
);

-- the last minutes' activity, and the daily removal
CREATE INDEX events_recorded_at ON events (recorded_at);
-- one service's events, one thing's, one chain's, the failures: newest first
CREATE INDEX events_source ON events (source, seq);
CREATE INDEX events_subject ON events (subject, seq) WHERE subject IS NOT NULL;
CREATE INDEX events_trace ON events (trace_id, seq) WHERE trace_id IS NOT NULL;
CREATE INDEX events_failed ON events (seq) WHERE outcome = 'FAILED';
