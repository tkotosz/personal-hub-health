-- A weigh-in from somewhere else than Garmin, put in by hand: following Garmin leaves it alone. One of Garmin
-- may have the same time.
ALTER TABLE weigh_ins ADD COLUMN imported BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE weigh_ins DROP CONSTRAINT weigh_ins_measured_at_key;
ALTER TABLE weigh_ins ADD CONSTRAINT weigh_ins_measured_at_key UNIQUE (measured_at, imported);
