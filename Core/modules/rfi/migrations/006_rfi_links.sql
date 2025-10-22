
CREATE TABLE IF NOT EXISTS rfi_link (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  rfi_id BIGINT NOT NULL,
  related_rfi_id BIGINT NOT NULL,
  relation ENUM('duplicate','depends_on','caused_by','relates_to') DEFAULT 'relates_to',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pair (rfi_id, related_rfi_id)
);
