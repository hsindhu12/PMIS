
CREATE TABLE IF NOT EXISTS backup_job (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  scope ENUM('db','files','db_files') NOT NULL DEFAULT 'db',
  include_paths TEXT NULL,
  exclude_paths TEXT NULL,
  schedule_cron VARCHAR(100) NULL,
  status ENUM('active','paused') NOT NULL DEFAULT 'active',
  last_run DATETIME NULL,
  storage_path VARCHAR(300) NULL,
  keep_days INT NULL,
  notify_email VARCHAR(200) NULL,
  full_site TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS backup_run (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  job_id BIGINT NOT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  status ENUM('running','success','failed') NOT NULL DEFAULT 'running',
  bytes BIGINT NULL,
  notes TEXT NULL,
  archive_path VARCHAR(500) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (job_id), INDEX (started_at)
);
