
CREATE TABLE IF NOT EXISTS photo (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  caption VARCHAR(255) NULL,
  taken_on DATE NULL,
  location VARCHAR(255) NULL,
  file_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(150) NULL,
  file_size BIGINT NULL,
  created_by INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (project_id), INDEX (taken_on)
);
