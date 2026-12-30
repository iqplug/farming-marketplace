-- v15.18: sellers can open a stall in their city's Grand Market (about 1,000 stalls a city), on the same terms as the
-- market squares. Stall numbers go past 127, so the slot columns grow; each city's Grand Market row is created by the
-- world itself the first time the city is opened (WorldService::grandMarket).
ALTER TABLE world_stalls MODIFY slot SMALLINT NOT NULL;
ALTER TABLE world_markets MODIFY slots SMALLINT NOT NULL DEFAULT 12;
