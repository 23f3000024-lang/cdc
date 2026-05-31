ALTER TABLE snapshots
  ADD COLUMN IF NOT EXISTS source ENUM('camera','screen') NOT NULL DEFAULT 'camera' AFTER attempt_id,
  ADD COLUMN IF NOT EXISTS event_type VARCHAR(80) NULL AFTER source,
  ADD COLUMN IF NOT EXISTS details TEXT NULL AFTER event_type,
  ADD INDEX IF NOT EXISTS idx_attempt_event (attempt_id, event_type, ts);
