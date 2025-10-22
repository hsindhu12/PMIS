
CREATE TABLE IF NOT EXISTS backup_otp (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  run_id BIGINT NOT NULL,
  purpose ENUM('download','restore') NOT NULL,
  email VARCHAR(200) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  verified_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_run_purpose (run_id, purpose)
);
