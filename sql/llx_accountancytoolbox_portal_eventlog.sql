CREATE TABLE llx_accountancytoolbox_portal_eventlog (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  fk_account integer DEFAULT NULL,
  event_type varchar(64) NOT NULL,
  result varchar(16) NOT NULL DEFAULT 'success',
  details text,
  ip_hash char(64) DEFAULT NULL,
  user_agent_hash char(64) DEFAULT NULL,
  datec datetime NOT NULL
) ENGINE=innodb;
