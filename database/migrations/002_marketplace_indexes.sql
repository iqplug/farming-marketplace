-- Phase 5: Marketplace and order indexes

CREATE INDEX idx_products_status_created ON products (status, created_at);
CREATE INDEX idx_products_status_stock ON products (status, stock);
CREATE INDEX idx_products_seller_status ON products (seller_id, status);

CREATE INDEX idx_orders_buyer_created ON orders (buyer_id, created_at);
CREATE INDEX idx_orders_status_payment ON orders (status, payment_status);
CREATE INDEX idx_orders_created_at ON orders (created_at);
CREATE INDEX idx_orders_payment_status ON orders (payment_status);

CREATE INDEX idx_order_items_order_seller ON order_items (order_id, seller_id);
CREATE INDEX idx_order_items_seller_order ON order_items (seller_id, order_id);
CREATE INDEX idx_order_items_product ON order_items (product_id);

CREATE INDEX idx_product_views_product_viewed ON product_views (product_id, viewed_at);
CREATE INDEX idx_activity_log_created ON activity_log (created_at);
CREATE INDEX idx_enquiries_status_created ON enquiries (status, created_at);

CREATE INDEX idx_users_role_status ON users (role, status);
