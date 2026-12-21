-- v15.11 CEO-only tools, two-person approvals, staff roles, and more ID types for sellers and riders.

-- What a staff admin works on: support, operations, content or finance. Empty = all staff work (as before).
-- Superadmin (the CEO) always sees everything.
ALTER TABLE users ADD COLUMN IF NOT EXISTS staff_role VARCHAR(16) NULL;

-- Money and risk actions a staff admin asks for; the CEO approves or declines them.
CREATE TABLE IF NOT EXISTS admin_approvals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  page VARCHAR(24) NOT NULL,                 -- index or riders: where the action runs
  act VARCHAR(40) NOT NULL,
  summary VARCHAR(255) NOT NULL,
  payload TEXT NOT NULL,                     -- the form the staff member sent (JSON, without the CSRF token)
  requested_by INT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',  -- pending, approved, declined, cancelled
  decided_by INT NULL,
  decided_at DATETIME NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admin_approvals_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Riders may now show a NIN, an international passport, a driver's licence, a voter's card, or another country's
-- national ID. The number is still kept encrypted in nin_enc (the column name stays for older copies).
ALTER TABLE riders ADD COLUMN IF NOT EXISTS id_type VARCHAR(16) NOT NULL DEFAULT 'nin';

-- Seller ID checks: NIN, BVN, passport, driver's licence, voter's card.
ALTER TABLE identity_checks MODIFY id_type VARCHAR(16) NOT NULL;
