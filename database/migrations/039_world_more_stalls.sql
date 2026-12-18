-- v15.2: more stalls in every Farm World market (4 rows of 6 instead of 2). Existing stalls keep their slot numbers;
-- the new slots are added behind them (the market grows north, its gate and forecourt stay where they were).
UPDATE world_markets SET slots = 24 WHERE slots < 24;
