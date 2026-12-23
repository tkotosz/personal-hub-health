-- The nights, one a day: the day of waking up, where the owner was, whose clock bedtime and wake time are.
CREATE TABLE nights (
    day DATE PRIMARY KEY,
    started_at TIMESTAMPTZ NOT NULL,
    ended_at TIMESTAMPTZ NOT NULL,
    bedtime TEXT NOT NULL,
    wake_time TEXT NOT NULL,
    asleep_seconds INTEGER NOT NULL CHECK (asleep_seconds > 0),
    nap_seconds INTEGER NOT NULL,
    deep_seconds INTEGER,
    light_seconds INTEGER,
    rem_seconds INTEGER,
    awake_seconds INTEGER,
    score INTEGER,
    average_heart_rate INTEGER
);

-- The heart rate of each day, in beats a minute.
CREATE TABLE heart_days (
    day DATE PRIMARY KEY,
    resting INTEGER,
    lowest INTEGER NOT NULL,
    highest INTEGER NOT NULL
);

-- The heart rate variability of each night, in milliseconds, on the day of waking up.
CREATE TABLE hrv_nights (
    day DATE PRIMARY KEY,
    last_night INTEGER NOT NULL CHECK (last_night > 0),
    weekly INTEGER,
    usual_from INTEGER,
    usual_to INTEGER,
    status TEXT
);

-- Each kind's history comes in on its own; `history_read` stays the weight's.
ALTER TABLE sync_state
    ADD COLUMN sleep_history_read BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN heart_rate_history_read BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN hrv_history_read BOOLEAN NOT NULL DEFAULT FALSE;
