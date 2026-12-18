-- v15.4 IQP's revenue: a 1% commission paid by the seller, taken when escrow releases their money (COMMISSION ledger
-- entries). Buyers no longer pay a 1% fee on top. Tell existing sellers once.
INSERT INTO app_settings (setting_key, setting_value) VALUES ('commission_percent', '1') ON DUPLICATE KEY UPDATE setting_key = setting_key;
INSERT INTO notifications (user_id, type, title, message, link)
SELECT u.id, 'system', 'IQP commission: 1% of each sale',
       'Buyers now pay your listed price with no fee added. IQP takes a 1% commission from your share when escrow releases it; nothing is taken on refunds. Your payouts page shows it.',
       '/dashboard'
FROM users u
WHERE u.role IN ('farmer', 'wholesaler') AND u.status = 'active'
  AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = u.id AND n.title = 'IQP commission: 1% of each sale');
