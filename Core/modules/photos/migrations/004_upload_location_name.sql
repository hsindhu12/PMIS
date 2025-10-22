
ALTER TABLE photo
  ADD COLUMN IF NOT EXISTS upload_location_name VARCHAR(255) NULL;
CREATE INDEX IF NOT EXISTS idx_photo_upload_loc_name ON photo(upload_location_name);
