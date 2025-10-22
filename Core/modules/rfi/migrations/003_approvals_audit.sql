
CREATE TABLE IF NOT EXISTS rfi_approver (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  user_id INT NOT NULL,
  sequence INT NOT NULL DEFAULT 1,
  required TINYINT(1) NOT NULL DEFAULT 1,
  approved TINYINT(1) NOT NULL DEFAULT 0,
  decision ENUM('pending','approved','rejected') DEFAULT 'pending',
  decided_at DATETIME NULL,
  comment TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rfi_audit (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  user_id INT NULL,
  event VARCHAR(100) NOT NULL,
  meta JSON NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rfi_watcher (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  user_id INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_watch (rfi_id,user_id)
);

CREATE INDEX IF NOT EXISTS idx_rfiapprover_rfi ON rfi_approver(rfi_id);
CREATE INDEX IF NOT EXISTS idx_rfiaudit_rfi ON rfi_audit(rfi_id);
CREATE INDEX IF NOT EXISTS idx_rfiwatch_rfi ON rfi_watcher(rfi_id);
