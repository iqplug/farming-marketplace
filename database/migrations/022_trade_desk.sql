-- 022: Farm World Trade Desk (stage 3). Requests posted in the world remember their town, so each town's board shows
-- its own requests first. Dispatch details (waybill or photo) are kept on the order's events.
ALTER TABLE rfqs ADD COLUMN city_id INT NULL, ADD KEY idx_rfqs_city (city_id, status);
