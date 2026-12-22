-- Who did it, as the sender says; null when it names nobody (and for events from before this).
ALTER TABLE events ADD COLUMN actor text;
CREATE INDEX events_actor ON events (actor, seq) WHERE actor IS NOT NULL;
