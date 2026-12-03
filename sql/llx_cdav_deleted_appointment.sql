-- A recoverable native Agenda snapshot. The original ID must survive deletion.
CREATE TABLE IF NOT EXISTS llx_cdav_deleted_appointment (
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL,
  fk_actioncomm integer NOT NULL,
  fk_user_delete integer NOT NULL,
  fk_calendar integer DEFAULT NULL,
  reason varchar(32) NOT NULL,
  http_method varchar(16) NOT NULL,
  client_agent varchar(128) NOT NULL,
  date_deleted datetime NOT NULL,
  expires_at datetime NOT NULL,
  restored_at datetime DEFAULT NULL,
  restored_by integer DEFAULT NULL,
  label varchar(255) NOT NULL,
  datep datetime DEFAULT NULL,
  datep2 datetime DEFAULT NULL,
  managed_files_excluded integer NOT NULL DEFAULT 0,
  payload longblob DEFAULT NULL,
  KEY idx_cdav_deleted_agenda_list (entity, restored_at, rowid),
  KEY idx_cdav_deleted_agenda_expiry (entity, expires_at),
  KEY idx_cdav_deleted_agenda_event (entity, fk_actioncomm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
