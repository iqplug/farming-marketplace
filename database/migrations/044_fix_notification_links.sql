-- v15.4: old "payment confirmed" / "order placed" notifications linked to /?tab=order-detail, which opened "Page not found".
-- Point them at the order itself (the reference is in the message).
UPDATE notifications SET link = CONCAT('/orders/', REGEXP_SUBSTR(message, 'IQP-[A-Za-z0-9-]+'))
WHERE link = '/?tab=order-detail' AND message REGEXP 'IQP-[A-Za-z0-9-]+';
UPDATE notifications SET link = '/orders' WHERE link = '/?tab=order-detail';
