
CREATE TABLE IF NOT EXISTS rfi (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  number VARCHAR(50) NOT NULL,
  title VARCHAR(255) NOT NULL,
  spec_section VARCHAR(100) NULL,
  status ENUM('open','submitted','answered','approved','rejected','closed','void') DEFAULT 'open',
  priority ENUM('low','medium','high','urgent') DEFAULT 'medium',
  asked_by INT NOT NULL,
  assigned_to INT NULL,
  cc_json JSON NULL,
  due_date DATE NULL,
  question TEXT NOT NULL,
  answer TEXT NULL,
  closed_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_rfi_proj_number (project_id, number)
);

CREATE TABLE IF NOT EXISTS rfi_message (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  user_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rfi_attachment (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  file_id BIGINT NULL,
  file_name VARCHAR(255) NULL,
  file_path VARCHAR(500) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rfi_project ON rfi(project_id);
CREATE INDEX IF NOT EXISTS idx_rfi_status ON rfi(status);
CREATE INDEX IF NOT EXISTS idx_rfi_assigned ON rfi(assigned_to);
