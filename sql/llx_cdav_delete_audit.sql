-- Deletion evidence survives the appointment and its user assignments.
CREATE TABLE IF NOT EXISTS llx_cdav_delete_audit (
  rowid bigint unsigned NOT NULL AUTO_INCREMENT,
  datec datetime NOT NULL,
  entity integer NOT NULL,
  action_id integer NOT NULL,
  actor_id integer NOT NULL,
  calendar_id integer DEFAULT NULL,
  source varchar(12) NOT NULL,
  reason varchar(24) NOT NULL,
  outcome varchar(8) NOT NULL,
  http_method varchar(16) NOT NULL,
  client_agent varchar(128) NOT NULL,
  entrypoint varchar(128) NOT NULL,
  PRIMARY KEY (rowid),
  KEY idx_cdav_delete_audit_expiry (entity, datec),
  KEY idx_cdav_delete_audit_event (entity, action_id, datec)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
