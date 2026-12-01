-- Phase 5: CRM, finance, and business OS indexes

CREATE INDEX idx_crm_contacts_stage_updated ON crm_contacts (pipeline_stage, updated_at);
CREATE INDEX idx_crm_contacts_type ON crm_contacts (type);
CREATE INDEX idx_crm_followups_contact_due ON crm_followups (contact_id, completed, due_at);
CREATE INDEX idx_crm_notes_contact ON crm_notes (contact_id);
CREATE INDEX idx_crm_logs_contact_logged ON crm_logs (contact_id, logged_at);

CREATE INDEX idx_finance_tx_created ON finance_transactions (created_at);
CREATE INDEX idx_kpi_metrics_created ON kpi_metrics (created_at);
CREATE INDEX idx_ops_shipments_order ON ops_shipments (order_id);
CREATE INDEX idx_order_events_order_created ON order_events (order_id, created_at);

CREATE INDEX idx_rfqs_status_created ON rfqs (status, created_at);
CREATE INDEX idx_offers_status_created ON offers (status, created_at);
CREATE INDEX idx_disputes_status_created ON disputes (status, created_at);
CREATE INDEX idx_escrow_wallets_status ON escrow_wallets (status, created_at);
CREATE INDEX idx_escrow_milestones_wallet ON escrow_milestones (escrow_wallet_id);
CREATE INDEX idx_price_alerts_active ON price_alerts (active, created_at);
CREATE INDEX idx_seller_payouts_status ON seller_payouts (status, created_at);
