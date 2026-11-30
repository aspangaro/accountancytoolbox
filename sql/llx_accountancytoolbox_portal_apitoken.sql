CREATE TABLE llx_accountancytoolbox_portal_apitoken (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  entity integer NOT NULL DEFAULT 1,
  fk_account integer NOT NULL,
  label varchar(128) NOT NULL,
  token_hash char(64) NOT NULL,
  token_prefix varchar(16) NOT NULL,
  scopes varchar(255) NOT NULL DEFAULT 'documents:read,documents:download',
  status smallint NOT NULL DEFAULT 1,
  datec datetime NOT NULL,
  expires_at datetime DEFAULT NULL,
  last_used datetime DEFAULT NULL,
  last_ip_hash char(64) DEFAULT NULL
) ENGINE=innodb;
