-- 018: unpaid order expiry, stock return, escrow auto-release (stage 1). Settings first, ALTERs last (re-runnable).
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
  ('order_expiry_hours', '24'),
  ('escrow_auto_release_days', '7'),
  ('platform_fee_percent', '0');
ALTER TABLE orders
  ADD COLUMN stock_returned_at DATETIME NULL,
  ADD COLUMN expired_at DATETIME NULL;
ALTER TABLE escrow_milestones ADD COLUMN auto_release_at DATETIME NULL;
