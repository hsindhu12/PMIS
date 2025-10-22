
ALTER TABLE rfi_attachment 
  ADD COLUMN IF NOT EXISTS mime_type VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS file_size BIGINT NULL,
  ADD COLUMN IF NOT EXISTS category ENUM('question','answer','drawing','reference','govt_note') NULL,
  ADD COLUMN IF NOT EXISTS version INT NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS replaces_attachment_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS uploaded_by INT NULL,
  ADD COLUMN IF NOT EXISTS thumbnail_path VARCHAR(500) NULL;

CREATE INDEX IF NOT EXISTS idx_rfiattach_rfi ON rfi_attachment(rfi_id);
CREATE INDEX IF NOT EXISTS idx_rfiattach_cat ON rfi_attachment(category);
