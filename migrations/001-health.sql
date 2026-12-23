-- The weigh-ins, as Garmin has them: a time tells one from another (Garmin gives no id), the day is the
-- one where the owner was, masses are whole grams.
CREATE TABLE weigh_ins (
    id uuid PRIMARY KEY,
    measured_at TIMESTAMPTZ NOT NULL UNIQUE,
    day DATE NOT NULL,
    weight_grams INTEGER NOT NULL CHECK (weight_grams > 0),
    bmi NUMERIC(6, 2),
    body_fat_percent NUMERIC(6, 2),
    body_water_percent NUMERIC(6, 2),
    muscle_mass_grams INTEGER,
    bone_mass_grams INTEGER
);

CREATE INDEX weigh_ins_day ON weigh_ins (day);

-- How following Garmin goes: one row.
CREATE TABLE sync_state (
    one BOOLEAN PRIMARY KEY DEFAULT TRUE CHECK (one),
    last_sync_at TIMESTAMPTZ,
    last_success_at TIMESTAMPTZ,
    failing_since TIMESTAMPTZ,
    problem TEXT,
    what_to_do TEXT,
    owner_must_act BOOLEAN NOT NULL DEFAULT FALSE,
    history_read BOOLEAN NOT NULL DEFAULT FALSE,
    asked_at TIMESTAMPTZ,
    history_asked BOOLEAN NOT NULL DEFAULT FALSE
);

INSERT INTO sync_state DEFAULT VALUES;

-- The event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent.
CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);
