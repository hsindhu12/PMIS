
-- Optional: extend ENUM to include new statuses (idempotent approach varies by MySQL; adjust if needed)
-- ALTER TABLE rfi MODIFY COLUMN status ENUM('open','submitted','answered','approved','rejected','closed','void') DEFAULT 'open';
