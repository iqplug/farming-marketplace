-- 021: Farm World v4 driving. Presence carries the vehicle a visitor is driving (car, danfo, keke, okada, lorry) and
-- its speed in m/s, so other visitors see it. NULL = walking.
ALTER TABLE world_presence
  ADD COLUMN veh VARCHAR(8) NULL,
  ADD COLUMN spd DECIMAL(5,2) NOT NULL DEFAULT 0;
