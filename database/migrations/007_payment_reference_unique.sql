-- Prevent one gateway payment reference from settling more than one order (replay protection).
-- NULL references are allowed multiple times. Run once; fails harmlessly if the index already exists.
ALTER TABLE payment_transactions ADD UNIQUE KEY uniq_gateway_reference (gateway, reference);
