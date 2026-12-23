-- The calories (kcal) burned on each day: all of them, and those by moving.
CREATE TABLE burned_days (
    day DATE PRIMARY KEY,
    total INTEGER NOT NULL CHECK (total > 0),
    active INTEGER NOT NULL
);

ALTER TABLE sync_state ADD COLUMN calories_history_read BOOLEAN NOT NULL DEFAULT FALSE;
